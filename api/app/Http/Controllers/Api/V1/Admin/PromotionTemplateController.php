<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\PromotionTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PromotionTemplateController extends BaseController
{
    public function index(): JsonResponse
    {
        $templates = PromotionTemplate::withCount([
            'subscriptions as total_subscriptions',
            'subscriptions as active_subscriptions' => function ($query) {
                $query->where('status', 'active');
            }
        ])->latest()->get();
        return $this->success($templates, 'Promotion templates retrieved successfully');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'description_en' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'price_per_day' => 'required|numeric|min:0',
            'is_active' => 'boolean',
            'level' => 'sometimes|required|in:premier,promoted,featured', // Release C2 (B174)
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $template = PromotionTemplate::create($request->all());
        return $this->success($template, 'Promotion template created successfully', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $template = PromotionTemplate::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name_en' => 'string|max:255',
            'name_ar' => 'string|max:255',
            'description_en' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'price_per_day' => 'numeric|min:0',
            'is_active' => 'boolean',
            'level' => 'sometimes|required|in:premier,promoted,featured', // Release C2 (B174)
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $template->update($request->all());
        return $this->success($template, 'Promotion template updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $template = PromotionTemplate::findOrFail($id);

        if ($template->subscriptions()->exists()) {
            return $this->error('Cannot delete template with existing subscriptions. Deactivate it instead.', 422);
        }

        $template->delete();
        return $this->success(null, 'Promotion template deleted successfully');
    }
}
