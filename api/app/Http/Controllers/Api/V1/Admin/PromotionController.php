<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\RestaurantPromotion;
use App\Models\Restaurant;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PromotionController extends BaseController
{
    /**
     * List all restaurant promotions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = RestaurantPromotion::with(['restaurant', 'template', 'invoice']);

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('restaurant_id')) {
            $query->where('restaurant_id', $request->restaurant_id);
        }

        $promotions = $query->latest()
            ->paginate($request->get('limit', 15));

        return $this->paginate($promotions, 'Restaurant promotions retrieved successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $promotion = RestaurantPromotion::findOrFail($id);
        $restaurant = $promotion->restaurant;

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending_payment,pending,active,expired,canceled,suspended,rejected',
            'start_date' => 'date',
            'end_date' => 'date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $promotion->update($request->all());

        \App\Utils\CriticalLogger::promotion('PROMOTION_UPDATED', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $promotion->restaurant_id,
            'new_status' => $request->status,
        ]);

        if ($request->has('status')) {
            $restaurant->syncPromotionStatus();
        }

        return $this->success($promotion, 'Promotion updated successfully');
    }

    /**
     * Reactivate a suspended or rejected promotion.
     */
    public function reactivate(int $id): JsonResponse
    {
        $promotion = RestaurantPromotion::findOrFail($id);
        $restaurant = $promotion->restaurant;

        // check that promotion invoice is paid or at least not voided or rejected
        if ($promotion->invoice && $promotion->invoice->status === 'voided' || $promotion->invoice->status === 'rejected') {
            return $this->error('This promotion cannot be reactivated because its invoice has been voided or rejected. The restaurant must create a new promotion.', 422);
        }

        $today = now()->format('Y-m-d');
        $status = ($promotion->start_date->format('Y-m-d') <= $today) ? 'active' : 'pending';


        $promotion->update(['status' => $status]);

        \App\Utils\CriticalLogger::promotion('PROMOTION_REACTIVATED', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $promotion->restaurant_id,
            'new_status' => $status,
        ]);

        return $this->success($promotion, "Promotion reactivated as {$status}");
    }

    /**
     * Create a promotion manually for a restaurant.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'restaurant_id' => 'required|exists:restaurants,id',
            'promotion_template_id' => 'required|exists:promotion_templates,id',
            'start_date' => 'required|date',
            'days' => 'required|integer|min:1',
            'status' => 'required|in:pending_payment,active',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $startDate = Carbon::parse($request->start_date);
        $endDate = $startDate->copy()->addDays($request->days - 1);

        $promotion = RestaurantPromotion::create([
            'restaurant_id' => $request->restaurant_id,
            'promotion_template_id' => $request->promotion_template_id,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'days' => $request->days,
            'total_price' => 0,
            'status' => $request->status,
        ]);

        \App\Utils\CriticalLogger::promotion('PROMOTION_CREATED_BY_ADMIN', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $request->restaurant_id,
            'template_id' => $request->promotion_template_id,
            'status' => $request->status,
        ]);

        return $this->success($promotion, 'Promotion created manually by Admin', 201);
    }

    /**
     * Remove/Cancel a promotion.
     */
    public function destroy(int $id): JsonResponse
    {
        $promotion = RestaurantPromotion::findOrFail($id);

        // Suspend instead of delete
        $promotion->update(['status' => 'suspended']);

        \App\Utils\CriticalLogger::promotion('PROMOTION_SUSPENDED', [
            'promotion_id' => $promotion->id,
            'restaurant_id' => $promotion->restaurant_id,
        ]);

        return $this->success($promotion, 'Promotion suspended successfully');
    }
}
