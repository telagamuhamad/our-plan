<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fitur API v1 hanya untuk user yang pairing-nya sudah dikonfirmasi berdua.
 * Selama masih pending, yang bisa dipakai hanya /me dan /couple.
 */
class EnsureActiveCouple
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasActiveCouple()) {
            return response()->json([
                'message' => __('api.couple_required'),
            ], 403);
        }

        return $next($request);
    }
}
