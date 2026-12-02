<?php

namespace App\Http\Middleware;

use App\Models\Inbox;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** API requests carry an inbox key: "Authorization: Bearer il_…". */
class AuthenticateInbox
{
    public function handle(Request $request, Closure $next): Response
    {
        // Wrong keys are counted per address, so nobody can sit and guess keys.
        $guard = 'inbox-key-fail:'.$request->ip();
        if (RateLimiter::tooManyAttempts($guard, 20)) {
            return response()->json(['message' => 'Too many wrong API keys. Try again in a minute.'], 429);
        }
        $inbox = Inbox::findByToken($request->bearerToken() ?? $request->header('X-Inbox-Key'));
        if (! $inbox) {
            RateLimiter::hit($guard, 60);

            return response()->json(['message' => 'Missing or wrong API key. Send it as "Authorization: Bearer il_…".'], 401);
        }
        $request->attributes->set('inbox', $inbox);

        return $next($request);
    }
}
