<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureBackofficeUser
{
    public function handle(Request $request, Closure $next)
    {
        // Refresh on every page and Livewire action; a mounted form never preserves old permissions.
        $user = $request->user() ? User::find($request->user()->getAuthIdentifier()) : null;
        if (!$user?->isBackoffice()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            abort(403, 'Tài khoản không còn quyền truy cập quản trị.');
        }
        Auth::guard('web')->setUser($user);
        $request->setUserResolver(fn () => $user);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
