<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Area;
use App\Models\SubArea;
use App\Models\CuisineType;
use App\Models\RestaurantType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class LookupController extends BaseController
{
    // ============ AREAS ============

    /**
     * List areas with sub-areas.
     */
    public function areasIndex(): JsonResponse
    {
        $areas = Area::withCount('restaurants')
            ->with([
                'subAreas' => function ($query) {
                    $query->withCount('restaurants');
                }
            ])
            ->get();
        return $this->success($areas, 'Areas retrieved successfully');
    }

    /**
     * Store area.
     */
    public function areaStore(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
        ]);

        if ($validator->fails())
            return $this->validationError($validator->errors());

        $area = Area::create([
            'name_en' => $request->input('name_en'),
            'name_ar' => $request->input('name_ar'),
            'is_active' => true,
        ]);

        return $this->success($area, 'Area created successfully', 201);
    }

    /**
     * Update area.
     */
    public function areaUpdate(Request $request, int $id): JsonResponse
    {
        $area = Area::findOrFail($id);
        $area->update($request->only(['name_en', 'name_ar', 'is_active']));
        return $this->success($area, 'Area updated successfully');
    }

    /**
     * Delete area.
     */
    public function areaDestroy(int $id): JsonResponse
    {
        $area = Area::withCount('subAreas')->findOrFail($id);

        // Check if area has sub-areas with restaurants
        $restaurantCount = \App\Models\SubArea::where('area_id', $id)
            ->withCount('restaurants')
            ->get()
            ->sum('restaurants_count');

        if ($restaurantCount > 0) {
            return $this->error(
                "Cannot delete: This area has {$restaurantCount} restaurant(s). Please reassign them first.",
                422
            );
        }

        $area->delete();
        return $this->success(null, 'Area deleted successfully');
    }

    // ============ CUISINES ============

    /**
     * List cuisines.
     */
    public function cuisinesIndex(): JsonResponse
    {
        return $this->success(CuisineType::withCount('restaurants')->get(), 'Cuisines retrieved successfully');
    }

    /**
     * Store cuisine.
     */
    public function cuisineStore(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
        ]);

        if ($validator->fails())
            return $this->validationError($validator->errors());

        $cuisine = CuisineType::create([
            'name_en' => $request->input('name_en'),
            'name_ar' => $request->input('name_ar'),
            'is_active' => true,
        ]);

        return $this->success($cuisine, 'Cuisine created successfully', 201);
    }

    /**
     * Update cuisine.
     */
    public function cuisineUpdate(Request $request, int $id): JsonResponse
    {
        $cuisine = CuisineType::findOrFail($id);
        $cuisine->update($request->only(['name_en', 'name_ar', 'slug', 'is_active']));
        return $this->success($cuisine, 'Cuisine updated successfully');
    }

    /**
     * Delete cuisine.
     */
    public function cuisineDestroy(int $id): JsonResponse
    {
        $cuisine = CuisineType::withCount('restaurants')->findOrFail($id);

        if ($cuisine->restaurants_count > 0) {
            return $this->error(
                "Cannot delete: This cuisine is used by {$cuisine->restaurants_count} restaurant(s). Please remove associations first.",
                422
            );
        }

        $cuisine->delete();
        return $this->success(null, 'Cuisine deleted successfully');
    }

    // ============ RESTAURANT TYPES ============

    /**
     * List restaurant types.
     */
    public function typesIndex(): JsonResponse
    {
        $types = RestaurantType::withCount('restaurants')->get();
        return $this->success($types, 'Restaurant types retrieved successfully');
    }

    /**
     * Store restaurant type.
     */
    public function typeStore(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
        ]);

        if ($validator->fails())
            return $this->validationError($validator->errors());

        $type = RestaurantType::create([
            'name_en' => $request->input('name_en'),
            'name_ar' => $request->input('name_ar'),
        ]);

        return $this->success($type, 'Restaurant type created successfully', 201);
    }

    /**
     * Update restaurant type.
     */
    public function typeUpdate(Request $request, int $id): JsonResponse
    {
        $type = RestaurantType::findOrFail($id);
        $type->update($request->only(['name_en', 'name_ar']));
        return $this->success($type, 'Restaurant type updated successfully');
    }

    /**
     * Delete restaurant type.
     */
    public function typeDestroy(int $id): JsonResponse
    {
        $type = RestaurantType::withCount('restaurants')->findOrFail($id);

        if ($type->restaurants_count > 0) {
            return $this->error(
                "Cannot delete: This type is used by {$type->restaurants_count} restaurant(s). Please reassign them first.",
                422
            );
        }

        $type->delete();
        return $this->success(null, 'Restaurant type deleted successfully');
    }
}
