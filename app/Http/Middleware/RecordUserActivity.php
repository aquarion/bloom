<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordUserActivity
{
    /**
     * Record that a signed-in user is using Bloom, so that long-lived sessions
     * keep an account from being archived as inactive.
     *
     * This runs before the request is handled, so that the visit counts even if
     * the request fails or signs the user out. A failed write is reported, not
     * thrown, because it shouldn't cost the user the page they asked for.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $request->user()?->recordActivity();
        } catch (QueryException $e) {
            report($e);
        }

        return $next($request);
    }
}
