<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordUserActivity
{
    /**
     * Record that a signed-in user is using Bloom, so that long-lived sessions
     * keep an account from being archived as inactive.
     *
     * This runs before the request is handled: afterwards the user may have
     * been deleted, and saving the model then would insert it again.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->user()?->recordActivity();

        return $next($request);
    }
}
