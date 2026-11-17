<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response=$next($request);
        $response->headers->set('X-Content-Type-Options','nosniff');
        $response->headers->set('X-Frame-Options','DENY');
        $response->headers->set('Referrer-Policy','strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        // Filament/Livewire/Alpine need inline scripts and expression evaluation.
        // Restrict resource origins, framing and forms without breaking admin actions.
        $storage=parse_url((string)config('filesystems.disks.s3.url'));
        $origin=isset($storage['scheme'],$storage['host']) && in_array($storage['scheme'],['http','https'],true)
            ? $storage['scheme'].'://'.$storage['host'].(isset($storage['port']) ? ':'.$storage['port'] : '') : '';
        $response->headers->set('Content-Security-Policy',"default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: $origin; font-src 'self' data:; connect-src 'self' $origin; media-src 'self'; frame-src 'none'");
        if ($request->is('api/*','admin*','horizon*','livewire/*','sanctum/*')) {
            // Approved review photos opt out; every other API/admin response stays private.
            if (!$request->attributes->get('public_media')) $response->headers->set('Cache-Control','private, no-store');
        }
        return $response;
    }
}
