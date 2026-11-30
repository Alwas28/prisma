<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Keluarkan pengguna yang akunnya dinonaktifkan, walaupun sesinya masih berlaku.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, trans('auth.inactive'));
            }

            return redirect()->route('login')->withErrors(['form.email' => trans('auth.inactive')]);
        }

        return $next($request);
    }
}
