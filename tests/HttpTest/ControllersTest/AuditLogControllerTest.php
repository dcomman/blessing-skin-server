<?php

namespace Tests;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class AuditLogControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeLog(array $attributes = []): AuditLog
    {
        return AuditLog::create(array_merge([
            'actor_id' => 1,
            'actor_name' => 'alice',
            'action' => 'auth.login.success',
            'ip' => '10.0.0.1',
            'detail' => ['k' => 'v'],
            'created_at' => now(),
        ], $attributes));
    }

    public function testRequiresAdmin()
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/logs')
            ->assertStatus(403);
    }

    public function testListsRecords()
    {
        $this->makeLog();

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/logs')
            ->assertOk()
            ->assertSee('alice')
            ->assertSee('10.0.0.1')
            ->assertSee(trans('audit.actions.auth.login.success'));
    }

    public function testFiltersByAction()
    {
        $this->makeLog();
        $this->makeLog(['action' => 'user.ban', 'actor_name' => 'bob']);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/logs?action=user.ban')
            ->assertOk();

        $response->assertSee('bob');
        $response->assertDontSee('alice');
    }

    public function testExportCsv()
    {
        $this->makeLog();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/logs/export');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
    }

    public function testSyslogProbeRequiresAdmin()
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/admin/logs/syslog-test')
            ->assertStatus(403);
    }

    public function testSyslogProbeReportsDisabledForwarding()
    {
        option(['audit_log_syslog_enabled' => 'false']);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/admin/logs/syslog-test')
            ->assertJson([
                'code' => 1,
                'data' => ['ok' => false, 'code' => 'disabled'],
            ]);
    }

    public function testPageShowsSyslogState()
    {
        option(['audit_log_syslog_enabled' => 'false']);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/logs')
            ->assertOk()
            ->assertSee(trans('audit.syslog.disabled'));
    }
}
