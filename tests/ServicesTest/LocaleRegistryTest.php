<?php

namespace Tests;

use App\Services\LocaleRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

class LocaleRegistryTest extends TestCase
{
    use DatabaseTransactions;

    protected LocaleRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        // Start every case from a blank list so bootstrap() is exercised.
        option(['locales_added' => null, 'locales_disabled' => null, 'locales_meta' => null]);
        app()->forgetInstance(\App\Models\Option::class);
        Cache::forget('locale-entry-counts');

        $this->registry = app(LocaleRegistry::class);
    }

    public function testInstalledListsShippedPacks()
    {
        $installed = $this->registry->installed();

        $this->assertArrayHasKey('en', $installed);
        $this->assertArrayHasKey('zh_CN', $installed);
        $this->assertArrayHasKey('zh_TW', $installed);
        $this->assertGreaterThan(0, $installed['en']['entries']);
    }

    public function testBootstrapKeepsLegacyDefault()
    {
        $this->assertEqualsCanonicalizing(
            ['en', 'zh_CN', 'zh_TW', 'es_ES', 'ru_RU'],
            $this->registry->added()
        );
        $this->assertEqualsCanonicalizing(
            ['en', 'zh_CN', 'zh_TW', 'es_ES', 'ru_RU'],
            $this->registry->enabled()
        );
    }

    public function testAvailableExcludesAdded()
    {
        $available = array_keys($this->registry->available());

        $this->assertNotContains('en', $available);
        $this->assertContains('ja_JP', $available);
        $this->assertContains('de_DE', $available);
    }

    public function testDisableAndEnable()
    {
        $this->registry->disable('zh_TW');
        $this->assertContains('zh_TW', $this->registry->disabled());
        $this->assertNotContains('zh_TW', $this->registry->enabled());
        $this->assertFalse($this->registry->isEnabled('zh_TW'));

        $this->registry->enable('zh_TW');
        $this->assertNotContains('zh_TW', $this->registry->disabled());
        $this->assertTrue($this->registry->isEnabled('zh_TW'));
    }

    public function testAddPutsLocaleOnListAndEnablesIt()
    {
        $this->assertNotContains('ja_JP', $this->registry->added());

        $this->registry->add('ja_JP');

        $this->assertContains('ja_JP', $this->registry->added());
        $this->assertTrue($this->registry->isEnabled('ja_JP'));
    }

    public function testRemoveKeepsPackOnDisk()
    {
        $this->registry->remove('ru_RU');

        $this->assertNotContains('ru_RU', $this->registry->added());
        // The pack directory is untouched; a re-add must be possible.
        $this->assertTrue($this->registry->isInstalled('ru_RU'));

        $this->registry->add('ru_RU');
        $this->assertContains('ru_RU', $this->registry->added());
    }

    public function testCannotDisableFallbackOrCurrentLocale()
    {
        // The fallback locale is never disableable.
        $this->assertFalse($this->registry->canDisable(config('app.fallback_locale')));

        // Neither is the locale the request is rendered in.
        app()->setLocale('zh_CN');
        $this->assertFalse($this->registry->canDisable('zh_CN'));

        // A plain enabled locale can be switched off.
        $this->assertTrue($this->registry->canDisable('zh_TW'));
        $this->registry->disable('zh_TW');
        $this->assertContains('zh_TW', $this->registry->disabled());
    }

    public function testRemovedLocaleCannotBeDisabledAgain()
    {
        $this->registry->remove('es_ES');
        $this->assertFalse($this->registry->canDisable('es_ES'));
    }

    public function testResolveFollowsAliasesAndRefusesDisabled()
    {
        $this->registry->disable('zh_TW');

        $this->assertEquals('zh_CN', $this->registry->resolve('zh-HANS-CN'));
        $this->assertNull($this->registry->resolve('zh_HK'));
        $this->assertNull($this->registry->resolve('zh_TW'));
        $this->assertNull($this->registry->resolve('not_a_locale'));
        $this->assertNull($this->registry->resolve(''));
        $this->assertNull($this->registry->resolve(null));
    }

    public function testNameUsesCatalogueAndMetaOverrides()
    {
        $this->assertEquals('中文（繁体）', $this->registry->name('zh_TW'));
        $this->assertEquals('English', $this->registry->name('en'));

        // An uploaded pack is not in config/locales.php: metadata from its
        // info.yml must be used.
        $this->registry->rememberMeta('xx_XX', ['name' => 'Test Lang', 'short_name' => 'xx']);
        $this->assertEquals('Test Lang', $this->registry->name('xx_XX'));
        $this->assertEquals('xx', $this->registry->shortName('xx_XX'));
    }

    public function testUnknownLocaleFallsBackToItsId()
    {
        $this->assertEquals('xx_XX', $this->registry->name('xx_XX'));
    }

    public function testCoverageIsRelativeToEnglish()
    {
        $coverage = $this->registry->coverage('zh_CN');

        $this->assertGreaterThan(90.0, $coverage);
        $this->assertLessThanOrEqual(100.0, $coverage);
        $this->assertEquals(0.0, $this->registry->coverage('xx_XX'));
    }

    public function testFallbackPrefersConfiguredFallback()
    {
        $fallback = $this->registry->fallback();

        $this->assertTrue($this->registry->isEnabled($fallback));
    }
}
