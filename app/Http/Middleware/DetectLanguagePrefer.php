<?php

namespace App\Http\Middleware;

use App\Services\LocaleRegistry;
use Illuminate\Http\Request;

class DetectLanguagePrefer
{
    public function __construct(protected LocaleRegistry $registry)
    {
    }

    public function handle(Request $request, \Closure $next)
    {
        $preferred = $request->input('lang')
            ?? $request->cookie('locale')
            ?? $request->getPreferredLanguage();

        // "?lang[]=x" yields an array; resolve() takes a string only, so keep
        // the type safe instead of leaking a TypeError as a 500.
        if (!is_string($preferred)) {
            $preferred = null;
        }

        // resolve() follows aliases (zh-HK → zh_TW) and refuses anything the
        // administrator has not enabled, which is what keeps an uninstalled or
        // switched-off locale from being injected through ?lang= and breaking
        // every later filemtime() call. See #684.
        $locale = $this->registry->resolve($preferred) ?? $this->registry->fallback();

        app()->setLocale($locale);

        $response = $next($request);

        // Not every response is an Illuminate response: Passport 13 returns a
        // Responsable (rendered by the router after this middleware runs), and the
        // HTTP kernel may hand back a plain Symfony response. Only persist the
        // preference when the response actually supports queueing a cookie.
        if (
            method_exists($response, 'cookie')
            && !in_array('api', optional($request->route())->middleware() ?? [])
        ) {
            $response->cookie('locale', $locale, 120);
        }

        return $response;
    }
}
