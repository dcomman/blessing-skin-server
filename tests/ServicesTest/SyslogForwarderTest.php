<?php

namespace Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SyslogForwarder;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class SyslogForwarderTest extends TestCase
{
    use DatabaseTransactions;

    /** @var resource|null */
    protected $server;

    protected function tearDown(): void
    {
        SyslogForwarder::flush();

        if (is_resource($this->server)) {
            fclose($this->server);
        }

        $this->server = null;

        parent::tearDown();
    }

    /** Bind a throwaway UDP socket and return its port. */
    protected function listen(): int
    {
        $this->server = stream_socket_server('udp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);

        $this->assertIsResource($this->server, (string) $errstr);

        $name = stream_socket_get_name($this->server, false);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    protected function receive(): ?string
    {
        stream_set_blocking($this->server, false);

        for ($i = 0; $i < 40; $i++) {
            $packet = @stream_socket_recvfrom($this->server, 65535);

            if (is_string($packet) && $packet !== '') {
                return $packet;
            }

            usleep(25000);
        }

        return null;
    }

    protected function enable(int $port, string $facility = 'local0'): void
    {
        option([
            'audit_log_syslog_enabled' => 'true',
            'audit_log_syslog_target' => 'udp://127.0.0.1:'.$port,
            'audit_log_syslog_facility' => $facility,
            'audit_log_syslog_tag' => 'mcss-audit',
        ]);
    }

    protected function bodyOf(string $packet): array
    {
        $json = substr($packet, (int) strpos($packet, '{'));

        return json_decode($json, true) ?: [];
    }

    public function testNothingIsForwardedWhileDisabled()
    {
        $this->listen();

        audit('texture.upload');

        $this->assertNull($this->receive());
        $this->assertSame('udp://127.0.0.1:514', app(SyslogForwarder::class)->target());
    }

    public function testRowIsForwardedAsRfc5424Json()
    {
        $port = $this->listen();
        $this->enable($port);

        $user = User::factory()->create(['nickname' => 'sender']);
        $this->actingAs($user);

        audit('texture.upload', null, ['name' => 'cape.png']);

        $packet = $this->receive();

        $this->assertNotNull($packet);
        // local0 is facility 16; informational is 6, so PRI = 134.
        $this->assertStringStartsWith('<134>1 ', $packet);
        $this->assertStringContainsString(' mcss-audit ', $packet);
        $this->assertStringContainsString(' texture.upload ', $packet);

        $body = $this->bodyOf($packet);

        $this->assertSame('texture.upload', $body['action']);
        $this->assertSame('sender', $body['actor_name']);
        $this->assertSame($user->uid, $body['actor_id']);
        $this->assertSame(['name' => 'cape.png'], $body['detail']);
        $this->assertNotNull($body['id']);
    }

    public function testFailedLoginIsForwardedAsWarning()
    {
        $port = $this->listen();
        $this->enable($port);

        audit('auth.login.failed', null, ['reason' => 'bad_password']);

        $packet = $this->receive();

        $this->assertNotNull($packet);
        // warning is 4, so PRI = 16 * 8 + 4 = 132.
        $this->assertStringStartsWith('<132>1 ', $packet);
        $this->assertSame('auth.login.failed', $this->bodyOf($packet)['action']);
    }

    public function testFacilityIsHonoured()
    {
        $port = $this->listen();
        $this->enable($port, 'local3');

        audit('texture.upload');

        // local3 is 19; informational is 6, so PRI = 158.
        $this->assertStringStartsWith('<158>1 ', (string) $this->receive());
    }

    public function testUnreachableCollectorKeepsTheRowAndDoesNotThrow()
    {
        option([
            'audit_log_syslog_enabled' => 'true',
            'audit_log_syslog_target' => 'tcp://127.0.0.1:1',
        ]);

        $log = app(AuditLogger::class)->record('texture.upload');

        $this->assertNotNull($log);
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function testProbeReportsInvalidTarget()
    {
        option([
            'audit_log_syslog_enabled' => 'true',
            'audit_log_syslog_target' => 'file:///etc/passwd',
        ]);

        $result = app(SyslogForwarder::class)->test();

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid-target', $result['code']);
    }

    public function testProbeSendsAMarkedMessage()
    {
        $port = $this->listen();
        $this->enable($port);

        $result = app(SyslogForwarder::class)->test();

        $this->assertTrue($result['ok']);
        $this->assertSame('sent-unconfirmed', $result['code']);

        $packet = $this->receive();

        $this->assertNotNull($packet);
        $this->assertStringContainsString('audit.syslog.test', $packet);
    }

    public function testMissingSchemeAndPortAreFilledInBeforeSending()
    {
        option([
            'audit_log_syslog_enabled' => 'true',
            'audit_log_syslog_target' => 'tcp://127.0.0.1',
        ]);

        // 127.0.0.1:514 is either refused or open, but the reported target is
        // always the expanded one, which is what the probe is meant to show.
        $this->assertSame('tcp://127.0.0.1:514', app(SyslogForwarder::class)->test()['target']);
    }
}
