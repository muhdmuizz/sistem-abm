<?php

namespace App\Http\Middleware;

use App\Services\UjiPeranan;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAbmSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user()?->fresh();
        $now = now()->timestamp;
        $authenticated = $request->session()->get('abm_authenticated_at');
        $active = $request->session()->get('abm_last_activity');
        if ($user === null || ! $user->is_active || $user->ptj_id === null || $user->google_subject === null ||
            ! $user->penugasanPeranan()->exists() || $request->session()->get('abm_access_revision') !== $user->access_revision || ! is_int($authenticated) || ! is_int($active) ||
            $authenticated > $active || $active > $now ||
            $now - $authenticated >= 28800 || $now - $active >= 1800) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->withErrors(['login' => 'Sesi telah tamat atau akses tidak lagi dibenarkan. Sila log masuk semula.']);
        }
        Auth::setUser($user);
        // Only top-level navigations/form submissions and explicit, CSRF-protected
        // renewal count. Background draft requests must never renew the idle clock,
        // even when a client requests HTML instead of JSON.
        $navigation = $request->header('Sec-Fetch-Mode');
        $background = $request->routeIs('gaji.draft-show', 'gaji.draft-update', 'gaji.preview-save', 'session.status')
            || ($navigation !== null && $navigation !== 'navigate')
            || $request->expectsJson() || $request->ajax();
        if ($request->routeIs('session.continue') || ! $background) {
            $request->session()->put('abm_last_activity', $now);
        }
        $mode = $request->session()->get(UjiPeranan::SESSION_KEY);
        $profile = null;
        if ($mode !== null && ! $request->routeIs('role-test.stop')) {
            $testing = app(UjiPeranan::class);
            $profile = $testing->available($user) ? $testing->profiles()->find($mode['id']) : null;
            if ($profile === null || $profile->access_revision !== $mode['revision']) {
                $request->session()->forget(UjiPeranan::SESSION_KEY);
                $request->session()->regenerateToken();
                return redirect()->route('home')->withErrors(['role_test' => 'Sesi ujian peranan telah tamat.']);
            }

            $request->attributes->set(UjiPeranan::ACTOR, $user);
            $request->attributes->set(UjiPeranan::PROFILE, $profile);
            Auth::setUser($profile);
            $request->session()->put('abm_access_revision', $profile->access_revision);
        }

        try {
            $response = $next($request);
        } finally {
            if ($profile !== null) {
                Auth::setUser($user);
                $request->session()->put('abm_access_revision', $user->access_revision);
            }
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }
}
