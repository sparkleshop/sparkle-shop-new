<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OwnerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth('owner')->check()) {
            return redirect()->route('owner.login');
        }

        return $next($request);
    }
}
