<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Facility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FacilityController extends BaseController
{
    /**
     * Get all available facilities that a restaurant can choose from.
     */
    public function index(): JsonResponse
    {
        $facilities = Facility::where('is_active', true)->get();
        return $this->success($facilities, 'Available facilities retrieved successfully.');
    }

    /**
     * Get the facilities currently selected by the restaurant.
     */
    public function current(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        return $this->success($restaurant->facilities, 'Current restaurant facilities retrieved.');
    }

    /**
     * Sync restaurant facilities.
     */
    public function sync(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $validator = Validator::make($request->all(), [
            'facility_ids' => 'required|array',
            'facility_ids.*' => 'exists:facilities,id',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant->facilities()->sync($request->input('facility_ids'));

        return $this->success($restaurant->load('facilities')->facilities, 'Facilities updated successfully.');
    }
}
