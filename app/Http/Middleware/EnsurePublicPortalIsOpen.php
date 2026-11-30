<?php

namespace App\Http\Middleware;

use App\Support\Research\PublicPortal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal Riset terbuka untuk publik kecuali ditutup di Pengaturan; bila ditutup, hanya pengguna login yang dapat membukanya.
 */
class EnsurePublicPortalIsOpen
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! PublicPortal::isOpenTo($request->user())) {
            if ($request->hasSession() && $request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return new RedirectResponse(route('login'));
        }

        return $next($request);
    }
}
