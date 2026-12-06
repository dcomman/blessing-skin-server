<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Forwards audit rows to syslog (RFC 5424) when the admin turns it on.
 *
 * Targets (`audit_log_syslog_target`):
 *   local              the platform syslog via openlog()/syslog()
 *   udp://host:514     remote collector, UDP (fire and forget)
 *   tcp://host:514     remote collector, TCP (LF framed, RFC 6587)
 *   udg:///dev/log     local datagram socket (chrooted / container setups)
 *   host:514           scheme omitted, treated as udp://
 *
 * Rules:
 *  - Never throw. A dead collector must not break login, upload or admin
 *    actions; failures are logged once per request and the sender then stops
 *    retrying, so one bad target cannot add 1s of latency to every write.
 *  - The body is a single line of JSON, so rsyslog / Graylog / Loki / Splunk
 *    can index the fields without a custom parser.
 *  - No secrets are forwarded: the payload is the audit row itself, and the
 *    row already excludes passwords, tokens and option values.
 */
class SyslogForwarder
{
    /** Syslog facilities accepted in the admin panel (name => number). */
    public const FACILITIES = [
        'user' => 1,
        'local0' => 16,
        'local1' => 17,
        'local2' => 18,
        'local3' => 19,
        'local4' => 20,
        'local5' => 21,
        'local6' => 22,
        'local7' => 23,
    ];

    /** Severity name => syslog severity number. */
    protected const SEVERITIES = [
        'warning' => 4,
        'notice' => 5,
        'info' => 6,
    ];

    /** Actions worth elevating above plain informational. */
    protected const SEVERITY_BY_ACTION = [
        'auth.login.failed' => 'warning',
        'user.ban' => 'warning',
        'user.delete' => 'notice',
        'user.self_delete' => 'notice',
        'plugin.delete' => 'notice',
    ];

    /** Keep a single datagram comfortably below the usual 8 KB collector cap. */
    protected const MAX_MESSAGE_BYTES = 8192;

    /** Seconds to wait for a TCP connect before giving up. */
    protected const CONNECT_TIMEOUT = 1.0;

    /** Stop trying after this many failures within one request. */
    protected const MAX_FAILURES = 3;

    /** @var resource|null */
    protected static $socket;

    protected static ?string $socketTarget = null;

    protected static int $failures = 0;

    protected static bool $warned = false;

    protected static ?string $lastError = null;

    public function enabled(): bool
    {
        $value = option('audit_log_syslog_enabled', false);

        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
    }

    public function target(): string
    {
        $target = trim((string) option('audit_log_syslog_target', ''));

        return $target === '' ? 'local' : $target;
    }

    public function facility(): string
    {
        $facility = strtolower(trim((string) option('audit_log_syslog_facility', 'local0')));

        return array_key_exists($facility, self::FACILITIES) ? $facility : 'local0';
    }

    public function tag(): string
    {
        $tag = preg_replace('/[^A-Za-z0-9_.\-]/', '-', (string) option('audit_log_syslog_tag', 'mcss-audit'));
        $tag = trim((string) $tag, '-');

        return $tag === '' ? 'mcss-audit' : substr($tag, 0, 48);
    }

    /**
     * Forward one audit row. Returns false when forwarding is off, misconfigured
     * or the collector refused the message. Never throws.
     */
    public function send(array $payload): bool
    {
        try {
            if (!$this->enabled() || self::$failures >= self::MAX_FAILURES) {
                return false;
            }

            $target = $this->normalize($this->target());

            if ($target === null) {
                $this->warn('invalid target: '.$this->target());

                return false;
            }

            $action = (string) ($payload['action'] ?? '');
            $severity = self::SEVERITY_BY_ACTION[$action] ?? 'info';
            $message = $this->message($payload);

            if ($target === 'local') {
                return $this->writeLocal($severity, $message);
            }

            return $this->writeRemote($target, $this->header($action, $severity).$message);
        } catch (Throwable $e) {
            $this->warn($e->getMessage());

            return false;
        }
    }

    /**
     * Connectivity probe for the admin panel. Reports an outcome code the
     * controller can translate, plus the raw detail when there is one.
     *
     * @return array{ok: bool, code: string, target?: string, detail?: string}
     */
    public function test(): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'code' => 'disabled'];
        }

        $raw = $this->target();
        $target = $this->normalize($raw);

        if ($target === null) {
            return ['ok' => false, 'code' => 'invalid-target', 'target' => $raw];
        }

        $payload = [
            'id' => null,
            'time' => now()->toIso8601String(),
            'action' => 'audit.syslog.test',
            'actor_id' => auth()->id(),
            'actor_name' => optional(auth()->user())->nickname,
            'target_type' => null,
            'target_id' => null,
            'ip' => request()->ip(),
            'user_agent' => 'admin-probe',
            'detail' => ['message' => 'connectivity probe'],
            'site' => option('site_name'),
        ];

        $message = $this->message($payload);

        if ($target === 'local') {
            $ok = $this->writeLocal('info', $message);

            return $ok
                ? ['ok' => true, 'code' => 'sent', 'target' => 'local']
                : ['ok' => false, 'code' => 'write-failed', 'target' => 'local'];
        }

        $socket = $this->socket($target);

        if (!$socket) {
            return [
                'ok' => false,
                'code' => 'connect-failed',
                'target' => $target,
                'detail' => (string) self::$lastError,
            ];
        }

        if (!$this->push($socket, $target, $this->header('audit.syslog.test', 'info').$message)) {
            return ['ok' => false, 'code' => 'write-failed', 'target' => $target];
        }

        return [
            'ok' => true,
            'code' => $this->isUnconfirmed($target) ? 'sent-unconfirmed' : 'sent',
            'target' => $target,
        ];
    }

    /** Drop the cached socket and reset the per-request circuit breaker. */
    public static function flush(): void
    {
        self::$socket = null;
        self::$socketTarget = null;
        self::$failures = 0;
        self::$warned = false;
        self::$lastError = null;
    }

    /**
     * Expand defaults and reject unknown schemes so a typo does not turn into
     * a stream_socket_client warning on every audit write.
     */
    protected function normalize(string $target): ?string
    {
        $target = trim($target);

        if ($target === '' || $target === 'local') {
            return 'local';
        }

        if (!str_contains($target, '://')) {
            $target = 'udp://'.$target;
        }

        $parts = @parse_url($target);

        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (!in_array($scheme, ['udp', 'tcp', 'udg'], true)) {
            return null;
        }

        if ($scheme === 'udg') {
            return empty($parts['path']) ? null : $target;
        }

        if (empty($parts['host'])) {
            return null;
        }

        if (!isset($parts['port'])) {
            $target .= ':514';
        }

        return $target;
    }

    protected function isUnconfirmed(string $target): bool
    {
        return str_starts_with($target, 'udp://') || str_starts_with($target, 'udg://');
    }

    protected function message(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        if (!is_string($json)) {
            $json = '{"action":"'.($payload['action'] ?? 'unknown').'","error":"encode-failed"}';
        }

        return $this->truncate($json, self::MAX_MESSAGE_BYTES - 128);
    }

    protected function header(string $action, string $severity): string
    {
        $facility = self::FACILITIES[$this->facility()];
        $priority = $facility * 8 + self::SEVERITIES[$severity];

        return '<'.$priority.'>1 '
            .now()->format('Y-m-d\TH:i:s.vP').' '
            .$this->hostname().' '
            .$this->tag().' '
            .((string) (getmypid() ?: 0)).' '
            .$this->msgId($action).' '
            .'- ';
    }

    protected function hostname(): string
    {
        $host = @gethostname();
        $host = $host ? preg_replace('/[^A-Za-z0-9_.\-]/', '-', (string) $host) : '';

        return $host === '' ? '-' : substr((string) $host, 0, 255);
    }

    protected function msgId(string $action): string
    {
        if ($action === '' || strlen($action) > 32 || !preg_match('/^[\x21-\x7E]+$/', $action)) {
            return '-';
        }

        return $action;
    }

    protected function truncate(string $text, int $limit): string
    {
        if (strlen($text) <= $limit) {
            return $text;
        }

        $marker = '...[truncated]';
        $budget = $limit - strlen($marker);

        $cut = function_exists('mb_strcut')
            ? mb_strcut($text, 0, $budget, 'UTF-8')
            : substr($text, 0, $budget);

        return $cut.$marker;
    }

    protected function writeLocal(string $severity, string $message): bool
    {
        // The syslog extension can be compiled out; do not fatal on it.
        if (!function_exists('syslog') || !function_exists('openlog')) {
            $this->warn('the syslog extension is not available');

            return false;
        }

        $facility = self::FACILITIES[$this->facility()];

        openlog($this->tag(), LOG_PID | LOG_NDELAY, $facility);
        $ok = syslog($this->localPriority($severity), $message);
        closelog();

        return (bool) $ok;
    }

    protected function localPriority(string $severity): int
    {
        $constant = match ($severity) {
            'warning' => 'LOG_WARNING',
            'notice' => 'LOG_NOTICE',
            default => 'LOG_INFO',
        };

        return defined($constant) ? constant($constant) : 6;
    }

    /** @return resource|null */
    protected function socket(string $target)
    {
        if (is_resource(self::$socket) && self::$socketTarget === $target) {
            return self::$socket;
        }

        $this->close();

        // A failed connect must not raise a warning into the response body.
        $socket = @stream_socket_client(
            $target,
            $errno,
            $errstr,
            self::CONNECT_TIMEOUT,
            STREAM_CLIENT_CONNECT
        );

        if (!$socket) {
            self::$lastError = trim($errstr === '' ? 'unreachable' : $errstr).($errno ? ' ('.$errno.')' : '');
            $this->warn('cannot connect to '.$target.': '.self::$lastError);

            return null;
        }

        self::$socket = $socket;
        self::$socketTarget = $target;
        self::$lastError = null;

        return $socket;
    }

    /** @param resource $socket */
    protected function push($socket, string $target, string $wire): bool
    {
        if (str_starts_with($target, 'tcp://')) {
            // RFC 6587 non-transparent framing; rsyslog and syslog-ng both accept it.
            $wire .= "\n";
        }

        $length = strlen($wire);
        $sent = 0;

        while ($sent < $length) {
            $written = @fwrite($socket, substr($wire, $sent));

            if ($written === false || $written === 0) {
                $this->close();
                $this->warn('write failed for '.$target);

                return false;
            }

            $sent += $written;
        }

        return true;
    }

    protected function writeRemote(string $target, string $wire): bool
    {
        $socket = $this->socket($target);

        if (!$socket) {
            return false;
        }

        return $this->push($socket, $target, $wire);
    }

    protected function close(): void
    {
        if (is_resource(self::$socket)) {
            @fclose(self::$socket);
        }

        self::$socket = null;
        self::$socketTarget = null;
    }

    /** Count a failure, but only put one line in laravel.log per request. */
    protected function warn(string $message): void
    {
        self::$failures++;

        if (self::$warned) {
            return;
        }

        self::$warned = true;
        Log::warning('Audit syslog forwarding failed: '.$message);
    }
}
