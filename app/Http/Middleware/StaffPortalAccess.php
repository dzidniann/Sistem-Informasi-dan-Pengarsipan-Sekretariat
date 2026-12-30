<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class StaffPortalAccess
{
    public function handle(Request $request, Closure $next)
    {
        $role = $request->user()?->role?->nama;
        if ($role === 'staf-bidang' && $request->routeIs('arsip.index', 'arsip.show', 'arsip.store')) {
            return $next($request);
        }

        if (in_array($role, ['staf-bidang', 'employee'], true)) {
            abort_unless($request->routeIs(
                'employee.consultations.*',
                'library.*',
                'uploads.show',
                'welcome',
                'login',
                'logout',
                'dashboard',
                'dashboard.staf',
                'profile.*',
                'password.*',
                'verification.*',
            ), 403);
        }

        return $next($request);
    }
}
