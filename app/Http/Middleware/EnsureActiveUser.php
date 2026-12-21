<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->status || ($user->member && $user->member->membership_status !== 'active')) {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }

        return $next($request);
    }
}
