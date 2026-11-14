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

        if ($request->isMethod('POST') && $request->is('api/v1/checkout') && ($response->isClientError() || $response->isServerError())) {
            $context = [
                'request_id' => $id,
                'status' => $response->getStatusCode(),
            ];
            if ($response->isServerError()) {
                $context['exception_type'] = $request->attributes->get('checkout_exception_type');
                Log::error('storefront.checkout_failed', $context);
            } else {
                Log::notice('storefront.checkout_rejected', $context);
            }
        }

        return $response;
    }
}
