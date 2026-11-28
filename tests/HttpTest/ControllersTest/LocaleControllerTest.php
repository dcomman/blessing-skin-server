<?php

namespace Tests;

use App\Models\User;
use App\Services\LocaleRegistry;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

class LocaleControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superAdmin()->create());

        // A predictable list for every case.
        option(['locales_added' => null, 'locales_disabled' => null, 'locales_meta' => null]);
        app()->forgetInstance(\App\Models\Option::class);
        Cache::forget('locale-entry-counts');
    }

    public function tearDown(): void
    {
        // Upload tests may create a pack directory; never leak it into the repo.
        $dir = resource_path('lang/xx_XX');
        if (is_dir($dir)) {
            app(Filesystem::class)->deleteDirectory($dir);
        }

        parent::tearDown();
    }

    public function testIndexRendersLanguageList()
    {
        $this->get('/admin/i18n')
            ->assertOk()
            ->assertSee('Internationalization')
            ->assertSee('English')
            ->assertSee('中文（繁体）')
            ->assertSee('ja_JP'); // installed but not added: in the "available" card
    }

    public function testAddAndRemove()
    {
        $this->post('/admin/i18n/ja_JP')
            ->assertRedirect('/admin/i18n')
            ->assertSessionHas('success');

        $this->assertContains('ja_JP', app(LocaleRegistry::class)->added());
        $this->assertTrue(app(LocaleRegistry::class)->isEnabled('ja_JP'));

        $this->delete('/admin/i18n/ja_JP')
            ->assertRedirect('/admin/i18n')
            ->assertSessionHas('success');
        $this->assertNotContains('ja_JP', app(LocaleRegistry::class)->added());
        // Files stay on disk.
        $this->assertTrue(app(LocaleRegistry::class)->isInstalled('ja_JP'));
    }

    public function testDisableAndEnable()
    {
        $this->put('/admin/i18n/es_ES/disable')
            ->assertRedirect('/admin/i18n')
            ->assertSessionHas('success');
        $this->assertNotContains('es_ES', app(LocaleRegistry::class)->enabled());

        $this->put('/admin/i18n/es_ES/enable')
            ->assertRedirect('/admin/i18n')
            ->assertSessionHas('success');
        $this->assertContains('es_ES', app(LocaleRegistry::class)->enabled());
    }

    public function testDisableFallbackIsRefused()
    {
        $this->put('/admin/i18n/en/disable')
            ->assertRedirect('/admin/i18n')
            ->assertSessionHas('error');
        $this->assertContains('en', app(LocaleRegistry::class)->enabled());
    }

    public function testDisabledLocaleIsHiddenFromVisitors()
    {
        app(LocaleRegistry::class)->disable('es_ES');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Español');
        $this->get('/?lang=es_ES')->assertOk();
        $this->assertNotEquals('es_ES', app()->getLocale());
    }

    public function testUnknownLocaleAborts404()
    {
        $this->post('/admin/i18n/xx_FAKENAME')->assertNotFound();
        $this->put('/admin/i18n/xx_FAKENAME/disable')->assertNotFound();
        $this->delete('/admin/i18n/xx_FAKENAME')->assertNotFound();
    }

    public function testUploadInstallsPackFromZip()
    {
        $yml = "general:\n  submit: Submit X\n";
        $zipPath = storage_path('app/pack-test.zip');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xx_XX/general.yml', $yml);
        $zip->addFromString('xx_XX/info.yml', "name: Test Lang\nshort_name: xx\n");
        $zip->close();

        $this->post('/admin/i18n/upload', [
            'file' => new UploadedFile($zipPath, 'pack.zip', 'application/zip', null, true),
        ])->assertRedirect('/admin/i18n')->assertSessionHas('success');

        $this->assertFileExists(resource_path('lang/xx_XX/general.yml'));
        $registry = app(LocaleRegistry::class);
        $this->assertTrue($registry->isInstalled('xx_XX'));
        $this->assertContains('xx_XX', $registry->added());
        // Metadata from info.yml is remembered for a pack outside the catalogue.
        $this->assertEquals('Test Lang', $registry->name('xx_XX'));

        @unlink($zipPath);
    }

    public function testUploadRejectsUnrecognisedArchive()
    {
        $zipPath = storage_path('app/pack-bad.zip');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('notes/readme.txt', 'not a language pack');
        $zip->close();

        $this->post('/admin/i18n/upload', [
            'file' => new UploadedFile($zipPath, 'pack.zip', 'application/zip', null, true),
        ])->assertRedirect('/admin/i18n')->assertSessionHas('error');

        $this->assertFalse(is_dir(resource_path('lang/notes')));

        @unlink($zipPath);
    }
}
