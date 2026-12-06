<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\SubArea;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SubAreaController extends BaseController
{
    /**
     * List all sub-areas, optionally filtered by area.
     */
    public function index(Request $request): JsonResponse
    {
        $query = SubArea::with('area')->withCount('restaurants');

        if ($request->has('area_id')) {
            $query->where('area_id', $request->area_id);
        }

        $subAreas = $query->orderBy('name_en')->get();

        return $this->success($subAreas, 'Sub-areas retrieved successfully');
    }

    /**
     * Store a new sub-area.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'area_id' => 'required|exists:areas,id',
            'name_en' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $subArea = SubArea::create($request->only(['area_id', 'name_en', 'name_ar']));

        return $this->success($subArea, 'Sub-area created successfully', 201);
    }

    /**
     * Update a sub-area.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $subArea = SubArea::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'area_id' => 'sometimes|exists:areas,id',
            'name_en' => 'sometimes|string|max:255',
            'name_ar' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $subArea->update($request->only(['area_id', 'name_en', 'name_ar']));

        return $this->success($subArea, 'Sub-area updated successfully');
    }

    /**
     * Delete a sub-area (with usage check).
     */
    public function destroy(int $id): JsonResponse
    {
        $subArea = SubArea::withCount('restaurants')->findOrFail($id);

        // Check if sub-area is in use
        if ($subArea->restaurants_count > 0) {
            return $this->error(
                "Cannot delete: This sub-area is used by {$subArea->restaurants_count} restaurant(s). Please reassign them first.",
                422
            );
        }

        $subArea->delete();

        return $this->success(null, 'Sub-area deleted successfully');
    }
}
