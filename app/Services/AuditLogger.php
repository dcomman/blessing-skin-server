<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Blessing\Filter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use Vectorface\Whip\Whip;

/**
 * Writes the audit trail (table `audit_logs`).
 *
 * Rules:
 *  - Never throw. A failed audit write is logged as a warning and swallowed so
 *    that login / upload / admin actions keep working.
 *  - Never store secrets: no passwords, tokens, texture pixels or option values.
 *  - actor_name is denormalised on purpose: rows must stay readable after the
 *    account is deleted or renamed.
 */
class AuditLogger
{
    /**
     * Actions written by this build. The admin panel uses this list for the
     * filter and for labels; anything unknown falls back to its raw name.
     */
    public const ACTIONS = [
        'auth.login.success',
        'auth.login.failed',
        'auth.logout',
        'auth.register',
        'auth.password.reset',
        'user.nickname.change',
        'user.email.change',
        'user.password.change',
        'user.password.reset',
        'user.avatar.change',
        'user.verification.change',
        'user.score.change',
        'user.permission.change',
        'user.ban',
        'user.delete',
        'user.self_delete',
        'texture.upload',
        'texture.delete',
        'texture.privacy.change',
        'texture.rename',
        'texture.type.change',
        'player.add',
        'player.delete',
        'player.rename',
        'player.texture.change',
        'player.owner.change',
        'report.submit',
        'report.resolve',
        'report.reject',
        'plugin.enable',
        'plugin.disable',
        'plugin.delete',
        'plugin.install',
        'option.update',
    ];

    /** Whether `audit_logs` exists (an un-migrated site must not break). */
    protected static ?bool $ready = null;

    public function record(string $action, $target = null, array $detail = [], ?User $actor = null): ?AuditLog
    {
        try {
            if (!$this->ready()) {
                return null;
            }

            $actor = $actor ?: Auth::user();

            $log = AuditLog::create([
                'actor_id' => $actor?->uid,
                'actor_name' => $actor?->nickname,
                'action' => $action,
                'target_type' => $target ? class_basename($target) : null,
                'target_id' => $target ? (string) $target->getKey() : null,
                'ip' => $this->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 255, ''),
                'detail' => $detail ?: null,
                'created_at' => now(),
            ]);

            $this->forward($log);

            return $log;
        } catch (Throwable $e) {
            Log::warning('Failed to write audit log: '.$e->getMessage(), ['action' => $action]);

            return null;
        }
    }

    protected function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = Schema::hasTable('audit_logs');
        }

        return self::$ready;
    }

    /**
     * Hand the row to syslog when the site has forwarding enabled. Kept apart
     * from the write above so a collector outage can never lose the row.
     */
    protected function forward(AuditLog $log): void
    {
        try {
            app(SyslogForwarder::class)->send([
                'id' => $log->id,
                'time' => optional($log->created_at)->toIso8601String(),
                'action' => $log->action,
                'actor_id' => $log->actor_id,
                'actor_name' => $log->actor_name,
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'ip' => $log->ip,
                'user_agent' => $log->user_agent,
                'detail' => $log->detail,
                'site' => option('site_name'),
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to forward audit log to syslog: '.$e->getMessage(), ['action' => $log->action]);
        }
    }

    protected function ip(): ?string
    {
        // The `client_ip` filter is the project's extension point, but it is not
        // always resolvable (unit tests boot a bare container). Fall back to the
        // request so an unavailable filter never costs us the whole row.
        try {
            $ip = (new Whip())->getValidIpAddress();
            $ip = app(Filter::class)->apply('client_ip', $ip);

            if (is_string($ip) && $ip !== '') {
                return $ip;
            }
        } catch (Throwable $e) {
            // handled by the fallback below
        }

        return request()->ip();
    }
}
