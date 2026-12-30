<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\Auth;
use Closure;
use Illuminate\Http\Request;

class CekAkunAktif
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check() && !Auth::user()->is_active) {
            Auth::logout();

            return redirect('login')->with('error', 'Akun anda dinonaktifkan, hubungi admin untuk minta akses ya bub');
        }

        return $next($request);
    }
}
