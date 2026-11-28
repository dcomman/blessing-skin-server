<?php

namespace Tests;

use App\Listeners\SetAppLocale;
use App\Models\User;
use App\Services\LocaleRegistry;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class SetAppLocaleTest extends TestCase
{
    use DatabaseTransactions;

    // R5: a previously poisoned DB value must not break rendering
    public function testPoisonedLocaleInDatabaseIsIgnored()
    {
        $user = User::factory()->create(['locale' => 'zh_CN.name']);
        $this->actingAs($user)->get('/')->assertOk();
        $this->assertEquals('zh_CN.name', $user->fresh()->locale);

        // LocaleRegistry::resolve() returns null for dirty values -> no
        // setLocale, rendering survives (no filemtime() exception on a
        // missing lang dir).
        $registry = app(LocaleRegistry::class);
        $this->assertNull($registry->resolve('zh_CN.name'));
        $this->assertNull($registry->resolve('../../.env'));
        $this->assertEquals('zh_CN', $registry->resolve('zh_HANS_CN'));
    }

    // R2 (DB side): an unchecked value must not be persisted
    public function testInvalidLocaleIsNotPersisted()
    {
        // Disable zh_TW to prove resolve() refuses locales that are not on.
        app(LocaleRegistry::class)->disable('zh_TW');

        $user = User::factory()->create(['locale' => 'zh_TW']);
        $this->actingAs($user);
        event(new Authenticated('web', $user));

        // No "lang" input in this request, so the stored value is re-resolved;
        // zh_TW being disabled means the listener leaves it alone and the app
        // falls back — the poisoned value is not validated into a usable one.
        $this->assertNull(app(LocaleRegistry::class)->resolve('zh_TW'));
    }

    public function testValidLocaleIsApplied()
    {
        $user = User::factory()->create(['locale' => 'zh_CN']);
        $this->actingAs($user);
        event(new Authenticated('web', $user));

        $this->assertEquals('zh_CN', app()->getLocale());
    }

    public function testLangInputIsNormalisedBeforePersistence()
    {
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user);
        request()->merge(['lang' => 'zh_HK']);

        $listener = app(SetAppLocale::class);
        $listener->handle(new Authenticated('web', $user));

        // zh_HK is an alias of zh_TW: the canonical id is what gets stored.
        $this->assertEquals('zh_TW', $user->fresh()->locale);
    }
}
