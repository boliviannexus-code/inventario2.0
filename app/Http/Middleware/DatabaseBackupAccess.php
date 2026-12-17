<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;

final class DatabaseBackupAccess
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(CompanyContext::canManageBackups($request->user()), 403);

        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $lock = fopen(storage_path('framework'), 'r');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return back()->with('error', 'Ya hay una operación de respaldo en curso. Inténtalo de nuevo cuando termine.');
            }

            return $next($request);
        } finally {
            fclose($lock);
        }
    }
}
