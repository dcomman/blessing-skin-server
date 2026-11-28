<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\LocaleRegistry;
use Illuminate\Http\Request;

class SetAppLocale
{
    protected Request $request;

    protected LocaleRegistry $registry;

    public function __construct(Request $request, LocaleRegistry $registry)
    {
        $this->request = $request;
        $this->registry = $registry;
    }

    public function handle($event)
    {
        /** @var User */
        $user = $event->user;

        if ($this->request->has('lang')) {
            // Never persist an unchecked value: a locale that is not installed
            // or has been switched off by the administrator keeps every later
            // page render of this account failing in filemtime(). See #684.
            $locale = $this->registry->resolve($this->request->input('lang'));

            if ($locale !== null) {
                $user->locale = $locale;
                $user->save();
            }

            return;
        }

        $locale = $this->registry->resolve($user->locale);

        if ($locale !== null) {
            app()->setLocale($locale);
        }
    }
}
