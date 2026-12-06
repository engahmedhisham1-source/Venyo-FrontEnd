<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends BaseController
{
    /**
     * List all customers with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::withCount('reservations');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('is_active', $request->status);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('phone', 'like', "%$search%");
            });
        }

        $users = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($users, 'Users retrieved successfully');
    }

    /**
     * Show user details.
     */
    public function show(int $id): JsonResponse
    {
        $user = User::with(['reservations.restaurant', 'reviews.restaurant', 'favorites.restaurant'])
            ->withCount('reservations')
            ->find($id);

        if (!$user) {
            return $this->error('User not found', 404);
        }

        return $this->success($user, 'User details retrieved successfully');
    }

    /**
     * Update user status and admin note.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $data = [];

        if ($request->has('is_active')) {
            $data['is_active'] = $request->is_active;
        }

        if ($request->has('admin_note')) {
            $data['admin_note'] = $request->admin_note;
        }

        if (empty($data)) {
            // Toggle if no specific data provided
            $data['is_active'] = !$user->is_active;
        }

        $oldIsActive = $user->is_active;
        $user->update($data);

        if (isset($data['is_active']) && $oldIsActive !== $user->is_active) {
            \App\Utils\CriticalLogger::log('activity', "[USER] STATUS_CHANGED", [
                'user_id' => $user->id,
                'old_status' => $oldIsActive ? 'active' : 'inactive',
                'new_status' => $user->is_active ? 'active' : 'inactive',
            ]);
        }

        // Revoke all tokens if user is deactivated
        if (isset($data['is_active']) && !$data['is_active']) {
            $user->tokens()->delete();
        }

        return $this->success($user, 'User updated successfully');
    }


    /**
     * Delete user.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = User::withCount(['reservations', 'reviews', 'favorites'])->findOrFail($id);

        if ($user->reservations_count > 0 || $user->reviews_count > 0 || $user->favorites_count > 0) {
            return $this->error(
                "Cannot delete: This user has existing history (Reservations: {$user->reservations_count}, Reviews: {$user->reviews_count}, Favorites: {$user->favorites_count}). Deactivate them instead.",
                422
            );
        }

        $user->delete();

        return $this->success(null, 'User deleted successfully');
    }
}
