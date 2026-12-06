<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;

/**
 * Release B (safety): the admin addresses answer only to a signed-in Venyo admin.
 * Before this, a signed-in diner or restaurant could call them with its own login.
 */
class OnlyAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (!($request->user() instanceof Admin)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        return $next($request);
    }
}
