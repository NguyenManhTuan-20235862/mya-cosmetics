<?php
namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Symfony\Component\HttpFoundation\Cookie;

class StorefrontCsrfToken extends PreventRequestForgery
{
    protected function newCookie($request, $config)
    {
        if (!$request->is('api/*', 'sanctum/csrf-cookie')) return parent::newCookie($request, $config);
        return new Cookie('MYA-XSRF-TOKEN', $request->session()->token(),
            $this->availableAt(60 * $config['lifetime']), $config['path'], $config['domain'],
            $config['secure'], false, false, $config['same_site'] ?? null, $config['partitioned'] ?? false);
    }
}
