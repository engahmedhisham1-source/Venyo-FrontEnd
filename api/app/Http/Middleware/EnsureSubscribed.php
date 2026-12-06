<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Release B: CRM, campaigns and credits are for restaurants with a paid, running subscription.
 */
class EnsureSubscribed
{
    public function handle(Request $request, Closure $next)
    {
        $restaurant = $request->user()?->restaurant;

        if (!$restaurant || $restaurant->getCurrentSubscription() === null) {
            return response()->json([
                'success' => false,
                'code'    => 'subscription_required',
                'message' => 'Your subscription is not active. Renew it on the Subscription page to use CRM and Campaigns.',
            ], 403);
        }

        return $next($request);
    }
}
