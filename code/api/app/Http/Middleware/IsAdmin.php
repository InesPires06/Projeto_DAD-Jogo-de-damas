<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->type !== 'A') {
            return response()->json(['error' => 'Acesso restrito a administradores.'], 403);
        }

        return $next($request);
    }
}