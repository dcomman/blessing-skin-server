<?php

namespace Tests;

use App\Models\User;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class DetectLanguagePreferTest extends TestCase
{
    use DatabaseTransactions;

    // R1: dot-path injection must fall back, not 500
    public function testDotPathInjectionFallsBack()
    {
        $this->get('/?lang=zh_CN.name')->assertOk();
        $this->assertEquals(config('app.fallback_locale'), app()->getLocale());
    }

    // R2: path traversal must fall back and never be persisted
    public function testPathTraversalFallsBackAndIsNotPersisted()
    {
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user)->get('/?lang=../../.env')->assertOk();
        $this->assertEquals(config('app.fallback_locale'), app()->getLocale());
        // Fire Authenticated so SetAppLocale actually evaluates the guard.
        event(new Authenticated('web', $user));
        $this->assertEquals('en', $user->fresh()->locale);
    }

    // R3: array input must be rejected by is_string guard
    public function testArrayInputIsRejected()
    {
        $this->get('/?lang[]=zh_CN')->assertOk();
        $this->assertEquals(config('app.fallback_locale'), app()->getLocale());
    }

    // R4: alias resolves to the canonical locale key (middleware + persistence)
    public function testAliasResolvesToCanonicalLocale()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        // DetectLanguagePrefer resolves the alias in the middleware.
        $this->get('/?lang=zh_HANS_CN')->assertOk();
        $this->assertEquals('zh_CN', app()->getLocale());

        // SetAppLocale listens to Authenticated, which actingAs() does not fire.
        // Fire it explicitly to cover the DB normalization path.
        event(new Authenticated('web', $user));
        $this->assertEquals('zh_CN', $user->fresh()->locale);
    }
}
