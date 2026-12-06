<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Records that a site configuration page was submitted.
 *
 * Option values may hold secrets (SMTP password, API keys, CDN credentials),
 * so only the page path and the submitted field names are stored — never the
 * values themselves.
 */
class RecordOptionChange
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->isMethod('post') && $response->getStatusCode() < 400) {
            $fields = array_values(array_diff(
                array_keys($request->all()),
                ['_token', '_method'],
            ));

            if ($fields !== []) {
                audit('option.update', null, [
                    'page' => $request->path(),
                    'fields' => $fields,
                ]);
            }
        }

        return $response;
    }
}
