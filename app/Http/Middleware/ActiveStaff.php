<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveStaff
{
    public function handle(Request $request, Closure $next)
    {
        $fresh = Auth::user()?->fresh(['role.permissions', 'branch']);
        if (! $fresh?->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        Auth::setUser($fresh);

        return $next($request);
    }
}
