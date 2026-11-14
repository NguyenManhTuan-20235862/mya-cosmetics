<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CorrelateApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $incoming = $request->headers->get('X-Request-ID', '');
        $id = preg_match('/\A[a-f0-9]{32}\z/', $incoming) ? $incoming : bin2hex(random_bytes(16));
        $request->attributes->set('request_id', $id);

        $response = $next($request);
        $response->headers->set('X-Request-ID', $id);

        if ($response->isClientError() || $response->isServerError()) {
            $status = $response->getStatusCode();
            Log::log($response->isServerError() ? 'error' : 'notice', 'api.response_failed', [
                'request_id' => $id,
                'status' => $status,
                'route' => self::routeLabel($request),
                'error_type' => $request->attributes->get('api_exception_type', 'HTTP_'.$status),
            ]);
        }

        return $response;
    }

    public static function routeLabel(Request $request): string
    {
        $route = $request->route();
        // Registered templates contain placeholders, never URL parameter values.
        return $route?->getName() ?? $route?->uri() ?? 'unmatched';
    }
}
