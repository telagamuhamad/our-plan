<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v1 selalu menjawab JSON, walaupun klien lupa mengirim header Accept.
 * Tanpa ini, request tanpa login akan di-redirect ke halaman login Blade.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
