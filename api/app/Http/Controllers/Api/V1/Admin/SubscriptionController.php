<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Subscription;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Restaurant;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class SubscriptionController extends BaseController
{
    /**
     * Grant a subscription to a restaurant manually (admin only, no payment/invoice).
     * Used to enable features (e.g. promotions) for a restaurant without charging.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'restaurant_id' => 'required',
            'plan_id'       => 'required|exists:plans,id',
            'days'          => 'nullable|integer|min:1|max:3650', // optional override of plan duration
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Accept hashed or numeric restaurant id
        $rawId = $request->input('restaurant_id');
        $realId = is_numeric($rawId) ? $rawId : Restaurant::decodeId($rawId);
        $restaurant = $realId ? Restaurant::find($realId) : null;

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $plan = Plan::findOrFail($request->input('plan_id'));
        $days = (int) ($request->input('days') ?: $plan->duration_days ?: 30);

        // Smart renewal: if the restaurant already has coverage in the future,
        // start the new subscription right after it (stacking) instead of overlapping.
        $existing = Subscription::where('restaurant_id', $restaurant->id)
            ->whereIn('status', ['active', 'hold'])
            ->latest('expires_at')
            ->first();

        $startDate = now();
        if ($existing && $existing->expires_at && $existing->expires_at->isFuture()) {
            $startDate = $existing->expires_at->copy();
        }
        $endDate = $startDate->copy()->addDays($days);

        // If the restaurant is manually suspended (has an admin_note), start on hold.
        $status = $restaurant->admin_note ? 'hold' : 'active';

        $subscription = Subscription::create([
            'restaurant_id' => $restaurant->id,
            'plan_id'       => $plan->id,
            'status'        => $status,
            'starts_at'     => $startDate,
            'expires_at'    => $endDate,
        ]);

        // Ensure the restaurant is visible if we just activated coverage.
        if ($status === 'active' && !$restaurant->admin_note) {
            $restaurant->update(['is_active' => true]);
        }

        \App\Utils\CriticalLogger::billing('SUBSCRIPTION_GRANTED_MANUAL', [
            'subscription_id' => $subscription->id,
            'restaurant_id'   => $restaurant->id,
            'plan_id'         => $plan->id,
            'days'            => $days,
            'starts_at'       => (string) $startDate,
            'expires_at'      => (string) $endDate,
            'status'          => $status,
            'granted_by'      => $request->user()?->id,
        ]);

        return $this->success(
            $subscription->load('plan'),
            'Subscription granted successfully'
        );
    }

    /**
     * List all subscriptions with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Subscription::with(['restaurant.owner', 'plan']);

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by restaurant
        if ($request->filled('restaurant_id')) {
            $query->where('restaurant_id', $request->restaurant_id);
        }

        // Filter by plan
        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->plan_id);
        }

        // Filter by date range
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('starts_at', [$request->start_date, $request->end_date]);
        }

        $subscriptions = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($subscriptions, 'Subscriptions retrieved successfully');
    }

    /**
     * Show subscription details.
     */
    public function show(int $id): JsonResponse
    {
        $subscription = Subscription::with(['restaurant.owner', 'plan', 'invoices'])->find($id);

        if (!$subscription) {
            return $this->error('Subscription not found', 404);
        }

        return $this->success($subscription, 'Subscription details retrieved successfully');
    }

    /**
     * Update subscription (extend, modify).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $subscription = Subscription::findOrFail($id);

        $data = $request->only(['status', 'expires_at', 'plan_id']);
        $subscription->update($data);

        return $this->success($subscription, 'Subscription updated successfully');
    }

    /**
     * Suspend subscription (on hold).
     */
    public function suspend(int $id): JsonResponse
    {
        $subscription = Subscription::findOrFail($id);

        if ($subscription->status !== 'active') {
            return $this->error('Only active subscriptions can be suspended', 422);
        }

        $subscription->update(['status' => 'hold']);

        \App\Utils\CriticalLogger::billing('SUBSCRIPTION_SUSPENDED', [
            'subscription_id' => $subscription->id,
            'restaurant_id' => $subscription->restaurant_id,
            'plan_id' => $subscription->plan_id,
        ]);

        if ($subscription->restaurant->subscriptions()->where('status', 'active')->count() === 0) {
            $restaurant = Restaurant::findOrFail($subscription->restaurant_id);
            $restaurant->update(['is_active' => false]);
        }

        return $this->success($subscription, 'Subscription placed on hold');
    }

    /**
     * Resume subscription.
     */
    public function resume(int $id): JsonResponse
    {
        $subscription = Subscription::findOrFail($id);

        if ($subscription->status !== 'hold') {
            return $this->error('Only suspended subscriptions can be resumed', 422);
        }

        $subscription->update(['status' => 'active']);

        \App\Utils\CriticalLogger::billing('SUBSCRIPTION_RESUMED', [
            'subscription_id' => $subscription->id,
            'restaurant_id' => $subscription->restaurant_id,
            'plan_id' => $subscription->plan_id,
        ]);

        $restaurant = Restaurant::findOrFail($subscription->restaurant_id);
        if (!$restaurant->admin_note) {
            $restaurant->update(['is_active' => true]);
        }

        return $this->success($subscription, 'Subscription resumed successfully');
    }
}
