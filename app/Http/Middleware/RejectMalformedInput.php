<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel treats a body it cannot parse as an empty one, so a broken PATCH
 * would succeed without changing anything. Invalid UTF-8 can be stored by
 * SQLite and then breaks every JSON response that contains it.
 */
final class RejectMalformedInput
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $body = $request->getContent();

        if ($request->isJson() && $body !== '' && ! is_array(json_decode($body, true))) {
            abort(400, 'The request body must be a JSON object.');
        }

        if (! mb_check_encoding($request->input(), 'UTF-8')) {
            abort(400, 'The request contains invalid UTF-8.');
        }

        return $next($request);
    }
}
