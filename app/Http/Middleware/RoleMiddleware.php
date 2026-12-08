<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Restrict route access strictly to users whose role matches one of the allowed roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! auth()->check()) {
            return redirect()->guest(route('login'));
        }

        if (! in_array(auth()->user()->role, $roles, true)) {
            abort(403, 'You do not have permission to access this portal.');
        }

        return $next($request);
    }
}
