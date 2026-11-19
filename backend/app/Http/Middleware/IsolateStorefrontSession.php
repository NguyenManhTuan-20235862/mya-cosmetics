<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IsolateStorefrontSession
{
    public function handle(Request $request, Closure $next)
    {
        // Run before either Sanctum or web starts a session. Cookie ports do not isolate sessions.
        // This session setup targets PHP-FPM. Before adopting Octane, verify
        // cookie and CSRF isolation across admin and storefront requests on a reused worker.
        if (!$request->is('api/*', 'sanctum/csrf-cookie')) return $next($request);
        $cookie = config('session.cookie');
        $authenticate = config('sanctum.middleware.authenticate_session');
        $csrf = config('sanctum.middleware.validate_csrf_token');
        config(['session.cookie' => $cookie.'_storefront', 'sanctum.middleware.authenticate_session' => \App\Http\Middleware\RequireStorefrontSession::class, 'sanctum.middleware.validate_csrf_token' => StorefrontCsrfToken::class]);
        try {
            return $next($request);
        } finally {
            config(['session.cookie' => $cookie, 'sanctum.middleware.authenticate_session' => $authenticate, 'sanctum.middleware.validate_csrf_token' => $csrf]);
        }
    }
}
