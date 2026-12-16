<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $user = null;
        }

        $browserLocale = $request->header('X-Portal-Locale');
        app()->setLocale($user && ! $user->isShared() ? $user->preferred_locale : (
            in_array($browserLocale, ['es', 'en'], true) ? $browserLocale : 'es'
        ));

        $response = $next($request);
        if ($request->is('api/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
