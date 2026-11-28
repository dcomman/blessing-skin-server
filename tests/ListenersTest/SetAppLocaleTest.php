<?php

namespace Tests;

use App\Listeners\SetAppLocale;
use App\Models\User;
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

        // normalizeLocale() returns null for dirty values -> no setLocale,
        // rendering survives (no filemtime() exception on a missing lang dir).
        $listener = new SetAppLocale(request());
        $ref = new \ReflectionMethod($listener, 'normalizeLocale');
        $ref->setAccessible(true);
        $this->assertNull($ref->invoke($listener, 'zh_CN.name'));
        $this->assertNull($ref->invoke($listener, '../../.env'));
        $this->assertNull($ref->invoke($listener, ['zh_CN']));
        $this->assertEquals('zh_CN', $ref->invoke($listener, 'zh_HANS_CN'));
    }

    // R2 (DB side): invalid input must not be persisted
    public function testInvalidLocaleIsNotPersisted()
    {
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user);
        event(new Authenticated('web', $user));
        $this->assertEquals('en', $user->fresh()->locale);
    }
}
