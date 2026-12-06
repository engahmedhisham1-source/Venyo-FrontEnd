<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Facility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FacilityController extends BaseController
{
    public function index(): JsonResponse
    {
        $facilities = Facility::all();
        return $this->success($facilities, 'Facilities retrieved successfully');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $facility = Facility::create($request->all());
        return $this->success($facility, 'Facility created successfully', 201);
    }

    public function show(int $id): JsonResponse
    {
        $facility = Facility::find($id);
        if (!$facility)
            return $this->error('Facility not found', 404);
        return $this->success($facility, 'Facility retrieved successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $facility = Facility::find($id);
        if (!$facility)
            return $this->error('Facility not found', 404);

        $validator = Validator::make($request->all(), [
            'name_en' => 'string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $facility->update($request->all());
        return $this->success($facility, 'Facility updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $facility = Facility::withCount('restaurants')->find($id);
        if (!$facility)
            return $this->error('Facility not found', 404);

        if ($facility->restaurants_count > 0) {
            return $this->error(
                "Cannot delete: This facility is linked to {$facility->restaurants_count} restaurant(s). Please remove associations first.",
                422
            );
        }

        $facility->delete();
        return $this->success(null, 'Facility deleted successfully');
    }
}
