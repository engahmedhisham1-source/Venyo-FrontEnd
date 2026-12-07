<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Utils\CriticalLogger;

class SubscriptionController extends BaseController
{
    /**
     * List available plans.
     *
     * @return JsonResponse
     */
    public function plans(Request $request): JsonResponse
    {
        $restaurant = $request->user()?->restaurant;
        // Release C2 (B111, B112): "price" is what THIS restaurant pays, after the longer-plan discount
        // and its branch discount. The price before discounts is in "list_price".
        $plans = Plan::where('is_active', true)->orderBy('sort_order')->get()
            ->map(function (Plan $plan) use ($restaurant) {
                $p = $plan->priceFor($restaurant);
                $row = $plan->toArray();
                $row['price'] = $p['final_price'];
                return array_merge($row, $p);
            })
            ->values();
        return $this->success($plans, 'Plans retrieved successfully');
    }

    /**
     * Subscribe to a plan.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function subscribe(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $validator = Validator::make($request->all(), [
            'plan_id' => 'required|exists:plans,id',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // 1. Check for any existing active/pending state
        $activeSub = $restaurant->subscriptions()
            ->whereIn('status', ['active', 'hold', 'pending'])
            ->orderBy('expires_at', 'desc')
            ->first();

        $hasUnpaidInvoice = $restaurant->invoices()
            ->whereIn('status', ['pending', 'unpaid'])
            ->exists();

        if ($activeSub && $activeSub->status === 'hold') {
            return $this->error('Your subscription is currently suspended. Please contact support to resolve any issues before choosing a new plan.', 422);
        }

        if ($hasUnpaidInvoice) {
            return $this->error('You already have an unpaid invoice. Please complete the current payment or cancel the pending plan before choosing a new one.', 422);
        }

        // 2. Plan Change vs Renewal Logic
        if ($activeSub) {
            $requestedPlanId = $request->input('plan_id');

            // If they already have a pending/unpaid subscription, don't allow another
            if ($activeSub->status === 'pending' || $activeSub->status === 'unpaid') {
                return $this->error('You already have a pending subscription. Please complete payment for it first.', 422);
            }

            if ($activeSub->plan_id != $requestedPlanId) {
                // Different plan - must wait until ALL current/queued subs expire
                $latestExpiresAt = $restaurant->subscriptions()
                    ->whereIn('status', ['active', 'hold', 'pending'])
                    ->max('expires_at');

                $expiryDate = $latestExpiresAt ? \Carbon\Carbon::parse($latestExpiresAt)->format('M d, Y') : 'current subscription ends';

                CriticalLogger::subscription('PLAN_CHANGE_BLOCKED', [
                    'restaurant_id' => $restaurant->id,
                    'restaurant_name' => $restaurant->name_en,
                    'current_plan_id' => $activeSub->plan_id,
                    'requested_plan_id' => $requestedPlanId,
                    'user_id' => auth()->id(),
                ]);
                return $this->error("You can only renew your current plan while it's active. To change plans, please wait until your current subscription period ends on {$expiryDate}.", 422);
            }

            // Same plan - allow renewal UNLESS total coverage is too far in the future
            $latestExpiresAt = $restaurant->subscriptions()
                ->whereIn('status', ['active', 'hold', 'pending'])
                ->max('expires_at');

            if ($latestExpiresAt && \Carbon\Carbon::parse($latestExpiresAt)->diffInDays(now()) > 120) {
                return $this->error("Your subscription is already renewed for several months. You can renew again closer to your final expiry date.", 422);
            }

            // Same plan - allow renewal (will stack after current subscription via PaymobService)
            CriticalLogger::subscription('SUBSCRIPTION_RENEWAL_INITIATED', [
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'plan_id' => $requestedPlanId,
                'current_expires_at' => $activeSub->expires_at,
                'user_id' => auth()->id(),
            ]);
        }

        $plan = Plan::find($request->input('plan_id'));

        return DB::transaction(function () use ($restaurant, $plan) {

            $subscription = Subscription::create([
                'restaurant_id' => $restaurant->id,
                'plan_id' => $plan->id,
                'starts_at' => null, // Set when payment verified
                'expires_at' => null, // Set when payment verified
                'status' => 'pending',
            ]);

            // Release C2: the restaurant pays the price after the longer-plan and branch discounts.
            $pricing = $plan->priceFor($restaurant);
            $invoice = Invoice::create([
                'subscription_id' => $subscription->id,
                'restaurant_id' => $restaurant->id,
                'amount' => $pricing['final_price'],
                'status' => 'pending',
                'invoice_number' => 'INV-' . strtoupper(Str::random(8)),
            ]);

            \App\Utils\CriticalLogger::billing('SUBSCRIPTION_CREATED', [
                'subscription_id' => $subscription->id,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'amount' => $invoice->amount,
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name_en,
                'list_price' => $pricing['list_price'],
                'plan_discount_percent' => $pricing['plan_discount_percent'],
                'branch_discount_percent' => $pricing['branch_discount_percent'],
            ]);

            return $this->success([
                'subscription' => $subscription,
                'invoice' => $invoice,
            ], 'Subscribed successfully. Please proceed to payment.', 201);
        });
    }

    /**
     * Get subscription history.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        $subscriptions = $restaurant->subscriptions()
            // Release C2b: the invoice amount is what the restaurant really pays (after plan and branch discounts).
            ->with(['plan', 'invoices:id,subscription_id,amount,status'])
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($subscriptions, 'Subscription history retrieved successfully');
    }

    /**
     * Get invoices.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function invoices(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $invoices = $restaurant->invoices()
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($invoices, 'Invoices retrieved successfully');
    }

    /**
     * Cancel a pending subscription and void its invoice.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function cancelPending(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found', 404);
        }

        $subscription = $restaurant->subscriptions()
            ->where('status', 'pending')
            ->latest()
            ->first();

        if (!$subscription) {
            return $this->error('No pending subscription found to cancel.', 404);
        }

        return DB::transaction(function () use ($subscription) {
            // Mark subscription as canceled
            $subscription->update(['status' => 'canceled']);

            // Void associated unpaid/pending invoices
            $subscription->invoices()->whereIn('status', ['unpaid', 'pending'])->update(['status' => 'voided']);

            \App\Utils\CriticalLogger::billing('SUBSCRIPTION_CANCELED_BY_RESTAURANT', [
                'subscription_id' => $subscription->id,
                'restaurant_id' => $subscription->restaurant_id,
            ]);

            return $this->success(null, 'Subscription canceled successfully. You can now choose a new plan.');
        });
    }
}
