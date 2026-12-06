<?php

namespace App\Providers;

use App\Events;
use App\Listeners;
use App\Models\Scope;
use App\Models\User;
use App\Observers\ScopeObserver;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        'App\Events\PluginWasEnabled' => [
            Listeners\CopyPluginAssets::class,
            Listeners\CleanUpFrontEndLocaleFiles::class,
        ],
        'plugin.versionChanged' => [
            Listeners\CopyPluginAssets::class,
            Listeners\CleanUpFrontEndLocaleFiles::class,
        ],
        'App\Events\PluginBootFailed' => [
            Listeners\NotifyFailedPlugin::class,
        ],
        'auth.registration.completed' => [
            Listeners\SendEmailVerification::class,
        ],
        'texture.privacy.updated' => [
            Listeners\ResetPlayers::class,
            Listeners\CleanUpCloset::class,
        ],
        'texture.deleted' => [
            Listeners\UpdateScoreForDeletedTexture::class,
            Listeners\ResetPlayers::class,
            Listeners\CleanUpCloset::class,
        ],
        'closet.removed' => [
            Listeners\ResetPlayerForRemovedClosetItem::class,
        ],
        'Illuminate\Auth\Events\Authenticated' => [
            Listeners\SetAppLocale::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        Scope::observe(ScopeObserver::class);

        $this->registerAuditListeners();
    }

    /**
     * Audit trail hooks.
     *
     * Everything here rides on events that controllers already dispatch, so no
     * business logic is duplicated. Payloads that may contain a password
     * (user.profile.updated's $addition, auth.reset.after's $password) are
     * deliberately not read.
     */
    protected function registerAuditListeners(): void
    {
        $events = $this->app['events'];

        // Authentication ------------------------------------------------------
        $events->listen('auth.login.succeeded', function ($user) {
            audit('auth.login.success', null, [], $user);
        });

        $events->listen('auth.login.failed', function ($user, $fails) {
            audit('auth.login.failed', null, ['fails' => $fails], $user);
        });

        $events->listen('auth.logout.after', function ($user) {
            audit('auth.logout', null, [], $user);
        });

        $events->listen('auth.registration.completed', function ($user) {
            audit('auth.register', $user, [], $user);
        });

        $events->listen('auth.reset.after', function ($user) {
            audit('auth.password.reset', $user);
        });

        // Account self-service ------------------------------------------------
        $events->listen('user.profile.updated', function ($user, $action) {
            $map = [
                'nickname' => 'user.nickname.change',
                'email' => 'user.email.change',
                'password' => 'user.password.change',
            ];

            if (isset($map[$action])) {
                audit($map[$action], $user, [], $user);
            }
        });

        $events->listen('user.avatar.updated', function ($user) {
            audit('user.avatar.change', $user, [], $user);
        });

        // Account management (admin) ------------------------------------------
        $events->listen('user.email.updated', function ($user, $old) {
            audit('user.email.change', $user, ['old' => $old->email, 'new' => $user->email]);
        });

        $events->listen('user.nickname.updated', function ($user, $old) {
            audit('user.nickname.change', $user, ['old' => $old->nickname, 'new' => $user->nickname]);
        });

        $events->listen('user.password.updated', function ($user) {
            audit('user.password.reset', $user);
        });

        $events->listen('user.score.updated', function ($user, $old) {
            audit('user.score.change', $user, ['old' => $old->score, 'new' => $user->score]);
        });

        $events->listen('user.permission.updated', function ($user, $old) {
            $action = (int) $user->permission === User::BANNED ? 'user.ban' : 'user.permission.change';

            audit($action, $user, ['old' => $old->permission, 'new' => $user->permission]);
        });

        $events->listen('user.verification.updated', function ($user) {
            audit('user.verification.change', $user, ['verified' => (bool) $user->verified]);
        });

        $events->listen('user.deleted', function ($user) {
            // Self-deletion logs the user out *before* deleting the row, so
            // Auth::user() is already null there — fall back to the route.
            $actor = Auth::user();
            $self = ($actor && (int) $actor->uid === (int) $user->uid)
                || request()->is('user/profile');

            audit(
                $self ? 'user.self_delete' : 'user.delete',
                $user,
                ['email' => $user->email],
                $self ? $user : null,
            );
        });

        // Textures ------------------------------------------------------------
        $events->listen('texture.uploaded', function ($texture) {
            audit('texture.upload', $texture, [
                'name' => $texture->name,
                'type' => $texture->type,
                'public' => (bool) $texture->public,
            ]);
        });

        $events->listen('texture.deleted', function ($texture) {
            audit('texture.delete', $texture, ['name' => $texture->name, 'type' => $texture->type]);
        });

        $events->listen('texture.privacy.updated', function ($texture) {
            audit('texture.privacy.change', $texture, ['public' => (bool) $texture->public]);
        });

        $events->listen('texture.name.updated', function ($texture, $old) {
            audit('texture.rename', $texture, ['old' => $old->name, 'new' => $texture->name]);
        });

        $events->listen('texture.type.updated', function ($texture, $old) {
            audit('texture.type.change', $texture, ['old' => $old->type, 'new' => $texture->type]);
        });

        // Players -------------------------------------------------------------
        $events->listen('player.added', function ($player) {
            audit('player.add', $player, ['name' => $player->name]);
        });

        $events->listen('player.deleted', function ($player) {
            audit('player.delete', $player, ['name' => $player->name]);
        });

        $events->listen('player.renamed', function ($player, $old) {
            audit('player.rename', $player, [
                'old' => $old instanceof \App\Models\Player ? $old->name : $old,
                'new' => $player->name,
            ]);
        });

        $events->listen('player.texture.updated', function ($player, $texture) {
            audit('player.texture.change', $player, ['tid' => $texture ? $texture->tid : null]);
        });

        $events->listen('player.texture.reset', function ($player, $type) {
            audit('player.texture.change', $player, ['tid' => null, 'type' => $type]);
        });

        $events->listen('player.owner.updated', function ($player, $user) {
            audit('player.owner.change', $player, ['new_uid' => $user->uid ?? null]);
        });

        // Reports -------------------------------------------------------------
        $events->listen('report.submitted', function ($report) {
            audit('report.submit', $report, ['tid' => $report->tid, 'reason' => $report->reason]);
        });

        $events->listen('report.resolved', function ($report, $action) {
            audit('report.resolve', $report, ['action' => $action]);
        });

        $events->listen('report.rejected', function ($report) {
            audit('report.reject', $report);
        });

        // Plugins -------------------------------------------------------------
        $events->listen(Events\PluginWasEnabled::class, function ($event) {
            audit('plugin.enable', null, ['plugin' => $event->plugin->name]);
        });

        $events->listen(Events\PluginWasDisabled::class, function ($event) {
            audit('plugin.disable', null, ['plugin' => $event->plugin->name]);
        });

        $events->listen(Events\PluginWasDeleted::class, function ($event) {
            audit('plugin.delete', null, ['plugin' => $event->plugin->name]);
        });
    }
}
