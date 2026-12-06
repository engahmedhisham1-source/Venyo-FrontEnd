<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\RestaurantOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerController extends BaseController
{
    /**
     * List all restaurant owners with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = RestaurantOwner::with('restaurant')
            ->withCount('restaurant as restaurants_count');

        // Filter by status
        if ($request->has('status')) {
            $query->where('is_active', $request->status);
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%");
            });
        }

        $owners = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($owners, 'Restaurant owners retrieved successfully');
    }

    /**
     * Show owner details.
     */
    public function show(int $id): JsonResponse
    {
        $owner = RestaurantOwner::with(['restaurant.subscriptions.plan', 'restaurant.type'])
            ->find($id);

        if (!$owner) {
            return $this->error('Owner not found', 404);
        }

        return $this->success($owner, 'Owner details retrieved successfully');
    }

    /**
     * Update owner status and admin note.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $owner = RestaurantOwner::findOrFail($id);

        $data = [];

        if ($request->has('is_active')) {
            $data['is_active'] = $request->is_active;
        }

        if ($request->has('admin_note')) {
            $data['admin_note'] = $request->admin_note;
        }

        if (empty($data)) {
            $data['is_active'] = !$owner->is_active;
        }

        $owner->update($data);

        return $this->success($owner, 'Owner updated successfully');
    }
}
