<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\Auth;
use Closure;
use Illuminate\Http\Request;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string $role)
    {
        if (!Auth::check()) {
            return redirect('/login');
        }

        // Support multiple roles separated by comma
        // Contoh: role:legal-admin,employee
        $roles = explode(',', $role);

        if (!in_array(Auth::user()->role->nama, $roles)) {
            abort(403);
        }

        return $next($request);
    }
}
