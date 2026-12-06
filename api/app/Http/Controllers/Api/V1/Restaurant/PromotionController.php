<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\PromotionTemplate;
use App\Models\RestaurantPromotion;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Utils\CriticalLogger;

class PromotionController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $templates = PromotionTemplate::where('is_active', true)->get();
        $activePromotion = $restaurant->activePromotion()->with('template')->first();

        // Get ALL pending promotions (both pending_payment and pending/scheduled)
        $pendingPromotions = $restaurant->promotions()
            ->with(['template', 'invoice'])
            ->whereIn('status', ['pending_payment', 'pending'])
            ->where('end_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->get();

        // Check subscription for remaining days constraint
        $subscription = $restaurant->subscriptions()
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        return $this->success([
            'templates' => $templates,
            'active_promotion' => $activePromotion,
            'pending_promotions' => $pendingPromotions,
            'subscription_remaining_days' => $subscription ? now()->diffInDays($subscription->expires_at, false) : 0,
            'is_restaurant_active' => (bool) $restaurant->is_active
        ], 'Promotion data retrieved successfully');
    }

    public function subscribe(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        // Constraint 1: Restaurant must be active
        if (!$restaurant->is_active) {
            return $this->error('Your restaurant must be active to subscribe to promotions.', 422);
        }

        // Constraint 2: Must have active subscription
        $subscription = $restaurant->subscriptions()
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (!$subscription) {
            // save at activity log
            CriticalLogger::promotion('SUBSCRIPTION_NOT_FOUND', [
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'user_id' => auth()->id(),
            ]);
            return $this->error('You must have an active general subscription to purchase promotions.', 422);
        }

        // Validate input first to get dates for overlap check
        $validator = Validator::make($request->all(), [
            'promotion_template_id' => 'required|exists:promotion_templates,id',
            'days' => 'required|integer|min:1|max:365',
            'start_date' => 'required|date|after_or_equal:today',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Parse dates for overlap check
        $newStart = Carbon::parse($request->start_date);
        $newEnd = $newStart->copy()->addDays($request->days - 1);

        // Constraint 4: Check for overlapping promotions (allows multiple non-overlapping)
        $overlapping = $restaurant->promotions()
            ->whereIn('status', ['pending_payment', 'pending', 'active'])
            ->where(function ($q) use ($newStart, $newEnd) {
                // Overlap: new_start <= existing_end AND new_end >= existing_start
                $q->where('start_date', '<=', $newEnd->toDateString())
                    ->where('end_date', '>=', $newStart->toDateString());
            })
            ->first();

        if ($overlapping) {
            CriticalLogger::promotion('PROMOTION_DATE_OVERLAP', [
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'user_id' => auth()->id(),
                'requested_start' => $newStart->toDateString(),
                'requested_end' => $newEnd->toDateString(),
                'overlapping_id' => $overlapping->id,
            ]);
            return $this->error(
                "Date range overlaps with existing promotion ({$overlapping->start_date->format('M d')} - {$overlapping->end_date->format('M d')}). Please choose different dates.",
                422
            );
        }

        // Validation already done above for overlap check

        $template = PromotionTemplate::findOrFail($request->promotion_template_id);
        $days = (int) $request->days;
        $startDate = Carbon::parse($request->start_date);
        $endDate = $startDate->copy()->addDays($days - 1);

        // Constraint 3: Promotion days not exceed the remaining sub date
        $remainingSubDays = now()->diffInDays($subscription->expires_at, false);
        if ($startDate->copy()->addDays($days)->gt($subscription->expires_at)) {
            // save at activity log
            CriticalLogger::promotion('PROMOTION_DAYS_EXCEED_SUBSCRIPTION', [
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'user_id' => auth()->id(),
            ]);
            return $this->error("Promotion duration cannot exceed your current subscription expiration date ({$subscription->expires_at->format('Y-m-d')}). Please choose fewer days or renew your subscription first.", 422);
        }

        $totalPrice = $template->price_per_day * $days;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($restaurant, $template, $startDate, $endDate, $days, $totalPrice) {
            // Create the promotion
            $promotion = $restaurant->promotions()->create([
                'promotion_template_id' => $template->id,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'days' => $days,
                'total_price' => $totalPrice,
                'status' => 'pending_payment',
            ]);

            // Create associated invoice
            \App\Models\Invoice::create([
                'restaurant_id' => $restaurant->id,
                'restaurant_promotion_id' => $promotion->id,
                'amount' => $totalPrice,
                'status' => 'pending',
                'invoice_number' => 'PROM-' . strtoupper(\Illuminate\Support\Str::random(8)),
            ]);

            // save at activity log
            CriticalLogger::promotion('PROMOTION_SUBSCRIPTION_CREATED', [
                'promotion_id' => $promotion->id,
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'user_id' => auth()->id(),
            ]);

            Log::channel('billing')->info('PROMOTION_SUBSCRIPTION_CREATED', [
                'promotion_id' => $promotion->id,
                'restaurant_id' => $restaurant->id,
                'restaurant_name' => $restaurant->name_en,
                'template_id' => $template->id,
                'template_name' => $template->name_en,
                'amount' => $totalPrice,
                'days' => $days,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'user_id' => auth()->id(),
            ]);

            return $this->success($promotion->load('invoice'), 'Promotion subscription requested! Please proceed to payment approval.', 201);
        });
    }

    public function history(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $promotions = $restaurant->promotions()
            ->with('template', 'invoice')
            ->latest()
            ->paginate($request->get('limit', 15));

        return $this->paginate($promotions, 'Promotion history retrieved');
    }

    /**
     * Cancel a pending promotion.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $restaurant = $request->user()->restaurant;

        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $promotion = RestaurantPromotion::where('restaurant_id', $restaurant->id)
            ->where('id', $id)
            ->whereIn('status', ['pending_payment', 'pending'])
            ->first();

        if (!$promotion) {
            return $this->error('Promotion not found or cannot be canceled.', 404);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($promotion) {
            $promotion->update(['status' => 'canceled']);

            // Void associated invoice if pending
            if ($promotion->invoice && $promotion->invoice->status === 'pending') {
                $promotion->invoice->update(['status' => 'voided']);
            }
        });

        CriticalLogger::promotion('PROMOTION_CANCELED_BY_RESTAURANT', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $restaurant->id,
            'restaurant_name' => $restaurant->name_en,
            'user_id' => auth()->id(),
        ]);

        Log::channel('billing')->info('PROMOTION_CANCELED', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $restaurant->id,
        ]);

        return $this->success($promotion, 'Promotion canceled successfully');
    }
}
