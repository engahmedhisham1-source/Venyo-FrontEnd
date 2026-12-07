<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RestaurantController extends BaseController
{
    /**
     * List all restaurants with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Restaurant::with(['owner', 'subArea.area', 'type', 'cuisines'])
            ->withCount(['reservations', 'reviews']);

        // Filter by status
        if ($request->filled('status')) {
            $query->where('is_active', $request->status);
        }

        // Filter by area
        if ($request->filled('area_id')) {
            $query->whereHas('subArea', fn($q) => $q->where('area_id', $request->area_id));
        }

        // Filter by cuisine
        if ($request->filled('cuisine_id')) {
            $query->whereHas('cuisines', fn($q) => $q->where('cuisine_type_id', $request->cuisine_id));
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name_en', 'like', "%$search%")
                    ->orWhere('name_ar', 'like', "%$search%");
            });
        }

        $restaurants = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15))
            ->through(function ($item) {
                return new \App\Http\Resources\RestaurantResource($item);
            });

        return $this->paginate($restaurants, 'Restaurants retrieved successfully');
    }

    /**
     * Show restaurant details with deep-dive data.
     */
    public function show(string $id): JsonResponse
    {
        // Handle hashed id or numeric id
        $realId = is_numeric($id) ? $id : Restaurant::decodeId($id);

        if (!$realId) {
            return $this->error('Invalid restaurant ID', 400);
        }

        $restaurant = Restaurant::with([
            'owner',
            'subArea.area',
            'type',
            'cuisines',
            'photos',
            'slots',
            'facilities',
            'menuCategories.menuItems',
            'reservations' => fn($q) => $q->with('user')->latest()->limit(20),
            'reviews.user',
            'subscription.plan'
        ])->find($realId);

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $resource = new \App\Http\Resources\RestaurantResource($restaurant);
        $data = $resource->resolve();
        $data['completeness'] = $restaurant->getProfileCompleteness();

        // Paymob payout account (for admin review + manual verification)
        $data['payout'] = [
            'issuer' => $restaurant->payout_issuer,
            'national_id' => $restaurant->payout_national_id,
            'msisdn' => $restaurant->payout_msisdn,
            'full_name' => $restaurant->payout_full_name,
            'bank_account_number' => $restaurant->payout_bank_account_number,
            'bank_code' => $restaurant->payout_bank_code,
            'verified' => (bool) $restaurant->payout_verified,
            'is_complete' => $restaurant->hasPayoutAccount(),
        ];

        // Release C2 (B112): branch number and the branch discount it gives.
        $data['branch_number'] = max(1, (int) ($restaurant->branch_number ?? 1));
        $data['branch_discount_percent'] = \App\Models\Setting::branchDiscountPercent($data['branch_number']);

        // Release A (CRM): imported-contact safety rule (pause at 100 flags)
        $data['crm'] = [
            'paused'        => $restaurant->crm_paused_at !== null,
            'paused_at'     => optional($restaurant->crm_paused_at)->toIso8601String(),
            'guests'        => \App\Models\RestaurantGuest::where('restaurant_id', $restaurant->id)->count(),
            'imported'      => \App\Models\RestaurantGuest::where('restaurant_id', $restaurant->id)->where('source', '!=', 'venyo')->count(),
            'flagged'       => \App\Models\RestaurantGuest::where('restaurant_id', $restaurant->id)->whereNotNull('flagged_at')->count(),
        ];

        return $this->success($data, 'Restaurant details retrieved successfully');
    }

    /**
     * Release A (CRM): Venyo has reviewed a restaurant paused by the 100-flag rule and lets it continue.
     * Only flags raised after this moment are counted towards the next pause.
     */
    public function crmResume(Request $request, string $id): JsonResponse
    {
        $realId = is_numeric($id) ? $id : Restaurant::decodeId($id);
        $restaurant = $realId ? Restaurant::find($realId) : null;
        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $restaurant->update(['crm_paused_at' => null, 'crm_flags_reviewed_at' => now()]);

        activity('settings')
            ->causedBy($request->user())
            ->log("CRM imports and campaigns resumed for restaurant #{$restaurant->id}");

        return $this->success(null, 'Imports and campaigns resumed for this restaurant');
    }

    /**
     * Update restaurant status and admin note.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $realId = is_numeric($id) ? $id : Restaurant::decodeId($id);
        $restaurant = Restaurant::with('owner')->findOrFail($realId);

        $validator = Validator::make($request->all(), [
            'is_active' => 'boolean',
            'admin_note' => 'nullable|string|max:2000', // Fix #7
            'owner_suspended' => 'boolean',
            'owner_admin_note' => 'nullable|string|max:2000', // Fix #7
            'payout_verified' => 'boolean',
            'branch_number' => 'nullable|integer|in:1,2,3', // Release C2 (B112)
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Release C2 (B112): which branch this restaurant is, for the branch discount on its next subscription.
        if ($request->filled('branch_number')) {
            $oldBranch = (int) ($restaurant->branch_number ?? 1);
            $newBranch = (int) $request->input('branch_number');
            if ($oldBranch !== $newBranch) {
                $restaurant->update(['branch_number' => $newBranch]);
                \App\Utils\CriticalLogger::billing('RESTAURANT_BRANCH_CHANGED', [
                    'restaurant_id' => $restaurant->id,
                    'old_branch' => $oldBranch,
                    'new_branch' => $newBranch,
                    'admin_id' => $request->user()?->id,
                ]);
            }
        }

        // Update restaurant fields
        $restaurantData = $request->only(['is_active', 'admin_note']);
        $oldIsActive = $restaurant->is_active;
        $restaurant->update($restaurantData);

        if ($request->has('is_active') && $oldIsActive !== $restaurant->is_active) {
            \App\Utils\CriticalLogger::restaurant('RESTAURANT_STATUS_CHANGED', [
                'restaurant_id' => $restaurant->id,
                'old_status' => $oldIsActive ? 'active' : 'inactive',
                'new_status' => $restaurant->is_active ? 'active' : 'inactive',
                'admin_note' => $restaurant->admin_note,
            ]);
        }

        // Manual payout verification (admin only). Only allow verifying a complete account.
        if ($request->has('payout_verified')) {
            $newVerified = $request->boolean('payout_verified');
            if ($newVerified && !$restaurant->hasPayoutAccount()) {
                return $this->error('Cannot verify: the restaurant has not submitted a complete payout account yet.', 422);
            }
            $oldVerified = (bool) $restaurant->payout_verified;
            if ($oldVerified !== $newVerified) {
                $restaurant->update(['payout_verified' => $newVerified]);
                \App\Utils\CriticalLogger::restaurant('PAYOUT_VERIFICATION_CHANGED', [
                    'restaurant_id' => $restaurant->id,
                    'old_status' => $oldVerified ? 'verified' : 'pending',
                    'new_status' => $newVerified ? 'verified' : 'pending',
                    'admin_id' => $request->user()?->id,
                ]);
            }
        }

        // Update owner suspension if provided
        if ($request->has('owner_suspended') && $restaurant->owner) {
            $oldOwnerActive = $restaurant->owner->is_active;
            $newOwnerActive = !$request->owner_suspended;

            $restaurant->owner->update([
                'is_active' => $newOwnerActive,
                'admin_note' => $request->owner_admin_note ?? $request->admin_note,
            ]);

            if ($oldOwnerActive !== $newOwnerActive) {
                \App\Utils\CriticalLogger::restaurant('OWNER_STATUS_CHANGED', [
                    'restaurant_id' => $restaurant->id,
                    'owner_id' => $restaurant->owner->id,
                    'old_status' => $oldOwnerActive ? 'active' : 'suspended',
                    'new_status' => $newOwnerActive ? 'active' : 'suspended',
                ]);
            }

            // Revoke owner tokens if owner is suspended
            if ($request->owner_suspended) {
                $restaurant->owner->tokens()->delete();
            }
        }

        // Also revoke tokens if restaurant is deactivated (legacy behavior)
        if (isset($restaurantData['is_active']) && !$restaurantData['is_active'] && $restaurant->owner) {
            // Only revoke if owner is also suspended (new behavior)
            // Comment out to allow owner to still login when restaurant is hidden
            // $restaurant->owner->tokens()->delete();
        }

        $restaurant->load('owner');
        return $this->success($restaurant, 'Restaurant updated successfully');
    }


    /**
     * Get restaurant menu.
     */
    public function menu(string $id): JsonResponse
    {
        $realId = is_numeric($id) ? $id : Restaurant::decodeId($id);
        $restaurant = Restaurant::with(['menuCategories.menuItems'])->find($realId);

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        return $this->success($restaurant->menuCategories, 'Menu retrieved successfully');
    }

    /**
     * Get restaurant reservations.
     */
    public function reservations(Request $request, string $id): JsonResponse
    {
        $realId = is_numeric($id) ? $id : Restaurant::decodeId($id);
        $restaurant = Restaurant::find($realId);

        if (!$restaurant) {
            return $this->error('Restaurant not found', 404);
        }

        $query = $restaurant->reservations()->with('user');

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $reservations = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('limit', 15));

        return $this->paginate($reservations, 'Reservations retrieved successfully');
    }
}
