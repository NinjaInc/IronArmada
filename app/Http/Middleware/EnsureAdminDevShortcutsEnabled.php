<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates developer shortcuts and player impersonation behind config('app.admin_dev_shortcuts')
 * (off by default in production, on by default in local/testing).
 */
class EnsureAdminDevShortcutsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('app.admin_dev_shortcuts')) {
            abort(403, 'Developer shortcuts and impersonation are disabled in this environment.');
        }

        return $next($request);
    }
}
