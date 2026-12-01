<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveStaff
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (! $user?->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        $user->loadMissing('role.permissions', 'branch');

        return $next($request);
    }
}
