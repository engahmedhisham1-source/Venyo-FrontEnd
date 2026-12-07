<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PlanController extends BaseController
{
    /**
     * List all plans.
     */
    public function index(): JsonResponse
    {
        return $this->success(Plan::orderBy('sort_order')->get(), 'Plans retrieved successfully');
    }

    /**
     * Store a new plan.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_days' => 'required|integer|min:1',
            'is_promoted_included' => 'boolean',
            'discount_percent' => 'nullable|numeric|min:0|max:90', // Release C2 (B111)
        ]);

        if ($validator->fails())
            return $this->validationError($validator->errors());

        $plan = Plan::create(array_merge($request->all(), [
            'slug' => Str::slug($request->input('name_en')),
        ]));

        \App\Utils\CriticalLogger::billing('PLAN_CREATED', [
            'plan_id' => $plan->id,
            'name' => $plan->name_en,
            'price' => $plan->price,
        ]);

        return $this->success($plan, 'Plan created successfully', 201);
    }

    /**
     * Update plan.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $plan = Plan::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'price' => 'sometimes|numeric|min:0',
            'duration_days' => 'sometimes|integer|min:1',
            'discount_percent' => 'nullable|numeric|min:0|max:90', // Release C2 (B111)
        ]);
        if ($validator->fails())
            return $this->validationError($validator->errors());

        $oldPrice = $plan->price;
        $oldDiscount = (float) $plan->discount_percent;
        $plan->update($request->all());

        if ($request->has('discount_percent') && $oldDiscount !== (float) $plan->discount_percent) {
            \App\Utils\CriticalLogger::billing('PLAN_DISCOUNT_UPDATED', [
                'plan_id' => $plan->id,
                'old_discount_percent' => $oldDiscount,
                'new_discount_percent' => (float) $plan->discount_percent,
            ]);
        }

        if ($request->has('price') && (float) $oldPrice !== (float) $plan->price) {
            \App\Utils\CriticalLogger::billing('PLAN_PRICE_UPDATED', [
                'plan_id' => $plan->id,
                'old_price' => $oldPrice,
                'new_price' => $plan->price,
            ]);
        } else {
            \App\Utils\CriticalLogger::billing('PLAN_DETAILS_UPDATED', [
                'plan_id' => $plan->id,
                'updated_fields' => array_keys($request->all()),
            ]);
        }

        return $this->success($plan, 'Plan updated successfully');
    }

    // destroy

    public function destroy(int $id): JsonResponse
    {
        $plan = Plan::findOrFail($id);
        // check if there's any subscriptions on this plan (active or historical)
        if ($plan->subscriptions()->exists()) {
            return $this->error('Cannot delete plan: It has historical or active subscriptions. Deactivate it instead to preserve records.', 422);
        }
        $plan->delete();
        return $this->success($plan, 'Plan deleted successfully');
    }
}
