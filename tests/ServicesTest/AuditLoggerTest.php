<?php

namespace Tests;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class AuditLoggerTest extends TestCase
{
    use DatabaseTransactions;

    public function testRecordsActorTargetAndDetail()
    {
        $actor = User::factory()->create(['nickname' => 'auditor']);
        $target = User::factory()->create(['nickname' => 'target']);

        $this->actingAs($actor);

        audit('user.ban', $target, ['old' => 0, 'new' => -1]);

        $log = AuditLog::query()->first();

        $this->assertNotNull($log);
        $this->assertSame($actor->uid, $log->actor_id);
        $this->assertSame('auditor', $log->actor_name);
        $this->assertSame('user.ban', $log->action);
        $this->assertSame('User', $log->target_type);
        $this->assertSame((string) $target->uid, $log->target_id);
        $this->assertSame(['old' => 0, 'new' => -1], $log->detail);
        $this->assertNotNull($log->created_at);
    }

    public function testUnknownLoginWritesFailureWithIdentification()
    {
        $this->postJson('/auth/login', [
            'identification' => 'nobody@example.com',
            'password' => 'secret123',
        ]);

        $log = AuditLog::query()->where('action', 'auth.login.failed')->first();

        $this->assertNotNull($log);
        $this->assertSame('user_not_found', $log->detail['reason']);
        $this->assertSame('nobody@example.com', $log->detail['identification']);
    }

    public function testLoginSuccessIsRecorded()
    {
        $user = User::factory()->create(['email' => 'someone@example.com']);
        $user->changePassword('secret123');
        $user->save();

        $this->postJson('/auth/login', [
            'identification' => 'someone@example.com',
            'password' => 'secret123',
        ]);

        $log = AuditLog::query()->where('action', 'auth.login.success')->first();

        $this->assertNotNull($log);
        $this->assertSame($user->uid, $log->actor_id);
    }

    public function testAdminChangesAreRecorded()
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['permission' => User::NORMAL]);

        $this->actingAs($admin)
            ->putJson("/admin/users/{$user->uid}/permission", ['permission' => User::BANNED])
            ->assertSuccessful();

        $log = AuditLog::query()->where('action', 'user.ban')->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->uid, $log->actor_id);
        $this->assertSame((string) $user->uid, $log->target_id);
    }
}
