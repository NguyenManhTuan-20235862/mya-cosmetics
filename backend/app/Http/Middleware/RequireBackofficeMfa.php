<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireBackofficeMfa
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(filled($request->user()?->getAppAuthenticationSecret()), 403);

        return $next($request);
    }
}
