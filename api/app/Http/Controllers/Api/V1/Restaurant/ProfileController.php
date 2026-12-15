<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProfileController extends BaseController
{
    /** Release E1: default consent text saved when the host ticks consent. */
    public const OPS_DIRECTOR_CONSENT_TEXT = 'I agree that Venyo may contact the Operations Director about open bookings and closing reminders.';

    public function show(Request $request): JsonResponse
    {
        $owner = $request->user();
        $restaurant = $owner->restaurant()
            ->with(['subArea.area', 'type', 'cuisines', 'photos', 'facilities', 'subscription.plan', 'activeSubscription.plan', 'pendingSubscription.plan'])
            ->first();

        if (!$restaurant) {
            return $this->error('Restaurant profile not found. Please complete your registration.', 404);
        }

        // Include owner details in the response
        $resource = new \App\Http\Resources\RestaurantResource($restaurant);
        $data = $resource->resolve();
        $data['owner'] = [
            'name' => $owner->name,
            'email' => $owner->email,
            'phone' => $owner->phone,
        ];

        // Add raw integer IDs for frontend dropdown pre-selection
        $data['area_id'] = $restaurant->subArea?->area_id;
        $data['sub_area_id'] = $restaurant->sub_area_id;
        $data['restaurant_type_id'] = $restaurant->restaurant_type_id;
        $data['cuisine_ids'] = $restaurant->cuisines->pluck('id')->toArray();
        $data['completeness'] = $restaurant->getProfileCompleteness();
        // Release E1: Operations Director contact and consent (settings only)
        $data['ops_director_name'] = $restaurant->ops_director_name;
        $data['ops_director_phone'] = $restaurant->ops_director_phone;
        $data['ops_director_consent'] = (bool) $restaurant->ops_director_consent;
        $data['ops_director_consent_at'] = $restaurant->ops_director_consent_at
            ? $restaurant->ops_director_consent_at->toIso8601String()
            : null;
        $data['ops_director_consent_text'] = $restaurant->ops_director_consent_text;

        return $this->success($data, 'Restaurant profile retrieved successfully');
    }

    /**
     * Update restaurant profile.
     */
    public function update(Request $request): JsonResponse
    {
        $owner = $request->user();
        $restaurant = $owner->restaurant;

        $validator = Validator::make($request->all(), [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'description_en' => 'nullable|string',
            'description_ar' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'address' => 'required|string|max:500',
            'opening_time' => 'nullable',
            'closing_time' => 'nullable',
            'is_reservable' => 'boolean',
            'auto_accept' => 'boolean',
            'is_active' => 'boolean',
            'sub_area_id' => 'nullable|integer',
            'restaurant_type_id' => 'nullable|integer',
            'cuisines' => 'nullable|array|max:3',
            'google_maps_link' => 'nullable|url|max:255',
            'facilities' => 'nullable|array',
            'dress_code' => 'nullable|string',
            'seating_options' => 'nullable|string',
            'main_chef' => 'nullable|string|max:255',
            // Release E2: table deposit amount per guest (null = off; allowed: 50,100,150,200,300,400,500)
            'table_deposit_amount' => 'nullable|integer|in:50,100,150,200,300,400,500',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:50',
            'iban' => 'nullable|string|max:50',
            // Release E1: Operations Director contact and consent
            'ops_director_name' => 'nullable|string|max:120',
            'ops_director_phone' => 'nullable|string|max:40',
            'ops_director_consent' => 'nullable|boolean',
            'ops_director_consent_text' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Release E1: an Operations Director phone number needs consent.
        $opsPhone = trim((string) $request->input('ops_director_phone', ''));
        $opsConsent = $request->has('ops_director_consent')
            ? $request->boolean('ops_director_consent')
            : (bool) ($restaurant->ops_director_consent ?? false);
        if ($opsPhone !== '' && !$opsConsent) {
            return $this->validationError([
                'ops_director_consent' => ['Consent is required when an Operations Director phone number is provided.'],
            ]);
        }

        // Activation Guard: Check for active subscription AND profile completeness if trying to activate
        $isActivating = $request->input('is_active') === true || $request->input('is_active') === 1;
        if ($isActivating) {
            // 1. Check Subscription
            $hasActiveSub = $restaurant->subscriptions()
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->exists();

            if (!$hasActiveSub) {
                return $this->error('Activation failed: You need an active subscription to go online.', 422);
            }

            // 2. Check Profile Completeness
            $completeness = $restaurant->getProfileCompleteness();
            if (!$completeness['is_complete']) {
                $missingItems = implode(', ', $completeness['missing_items']);
                return $this->error("Activation failed. Your profile is incomplete. Please finish: $missingItems", 422);
            }

            // 3. check if there's suspension from the admin (Fix #1)
            if ($restaurant->isSuspended()) {
                return $this->error('Failed to go online: Your restaurant is suspended with note: "' . $restaurant->admin_note . '", please contact support for more information.', 422);
            }

            if (!$restaurant->canGoOnline()) {
                // If it can't go online but isn't suspended, it must be sub or completeness
                $completeness = $restaurant->getProfileCompleteness();
                if (!$completeness['is_complete']) {
                    return $this->error("Activation failed. Your profile is incomplete.", 422);
                }
                return $this->error('Activation failed: You need an active subscription to go online.', 422);
            }
        }

        if (!$restaurant) {
            $restaurant = new Restaurant();
            $restaurant->owner_id = $owner->id;
            $restaurant->slug = Str::slug($request->input('name_en'));
        }

        $restaurant->fill($request->only([
            'name_en',
            'name_ar',
            'description_en',
            'description_ar',
            'phone',
            'address',
            'opening_time',
            'closing_time',
            'is_reservable',
            'auto_accept',
            'is_active',
            'sub_area_id',
            'restaurant_type_id',
            'dress_code',
            'seating_options',
            'google_maps_link',
            'main_chef',
            'bank_name',
            'account_number',
            'iban',
            // Release E2: table deposit amount
            'table_deposit_amount'
        ]));

        // Release E1: save Operations Director contact and consent details.
        if ($request->has('ops_director_name')) {
            $restaurant->ops_director_name = $request->input('ops_director_name');
        }
        if ($request->has('ops_director_phone')) {
            $restaurant->ops_director_phone = $request->input('ops_director_phone');
        }
        if ($request->has('ops_director_consent') || $request->has('ops_director_phone')
            || $request->has('ops_director_name') || $request->has('ops_director_consent_text')) {
            if ($opsConsent) {
                $restaurant->ops_director_consent = true;
                $restaurant->ops_director_consent_at = now('Africa/Cairo');
                $restaurant->ops_director_consent_text = $request->filled('ops_director_consent_text')
                    ? $request->input('ops_director_consent_text')
                    : self::OPS_DIRECTOR_CONSENT_TEXT;
            } else {
                $restaurant->ops_director_consent = false;
                $restaurant->ops_director_consent_at = null;
                $restaurant->ops_director_consent_text = null;
            }
        }

        $restaurant->save();

        // Sync cuisines if provided
        if ($request->has('cuisines')) {
            $restaurant->cuisines()->sync($request->input('cuisines'));
            \Illuminate\Support\Facades\Cache::forget('public_cuisines');
            \Illuminate\Support\Facades\Cache::forget('public_areas');
            \Illuminate\Support\Facades\Cache::forget('public_restaurant_types');
        }

        // Sync facilities if provided
        if ($request->has('facilities')) {
            $restaurant->facilities()->sync($request->input('facilities'));
        }

        return $this->success($restaurant, 'Restaurant profile updated successfully');
    }

    /**
     * Update restaurant policies only (is_reservable, auto_accept, times).
     */
    public function updatePolicies(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $validator = Validator::make($request->all(), [
            'is_reservable' => 'boolean',
            'auto_accept' => 'boolean',
            'opening_time' => 'nullable',
            'closing_time' => 'nullable',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $restaurant->fill($request->only(['is_reservable', 'auto_accept', 'opening_time', 'closing_time']));
        $restaurant->save();

        return $this->success($restaurant, 'Policies updated successfully.');
    }

    /**
     * Update restaurant active status only.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $isActivating = $request->input('is_active') === true || $request->input('is_active') === 1;

        if ($isActivating) {
            // Check Subscription
            $hasActiveSub = $restaurant->subscriptions()
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->exists();

            if (!$hasActiveSub) {
                return $this->error('You need an active subscription to go online.', 422);
            }

            // Check Profile Completeness
            $completeness = $restaurant->getProfileCompleteness();
            if (!$completeness['is_complete']) {
                $missingItems = implode(', ', $completeness['missing_items']);
                return $this->error("Profile incomplete: $missingItems", 422);
            }

            // check if there's suspension from the admin
            if ($restaurant->isSuspended()) {
                return $this->error('Your restaurant is suspended with note: "' . $restaurant->admin_note . '", please contact support for more information.', 422);
            }

            if (!$restaurant->canGoOnline()) {
                return $this->error('Activation failed: Ensure you have an active subscription and complete profile.', 422);
            }
        }

        $restaurant->is_active = $request->input('is_active');
        $restaurant->save();

        return $this->success(['is_active' => $restaurant->is_active], $isActivating ? 'Restaurant is now ACTIVE!' : 'Restaurant is now offline.');
    }

    /**
     * Get lookups for the settings page.
     */
    public function lookups(): JsonResponse
    {
        return $this->success([
            'areas' => \App\Models\Area::with('subAreas')->get(),
            'types' => \App\Models\RestaurantType::all(),
            'cuisines' => \App\Models\CuisineType::all(),
            'facilities' => \App\Models\Facility::all()
        ], 'Lookups retrieved successfully');
    }

    /**
     * Update owner profile data.
     */
    public function updateOwner(Request $request): JsonResponse
    {
        $owner = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner->update($request->only(['name', 'phone']));

        return $this->success([
            'name' => $owner->name,
            'phone' => $owner->phone,
            'email' => $owner->email
        ], 'Owner details updated successfully');
    }

    /**
     * Change owner password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $owner = $request->user();

        $validator = Validator::make($request->all(), [
            'current_password' => 'required|current_password',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors(), 'The password update information is invalid.');
        }

        $owner->update([
            'password' => \Illuminate\Support\Facades\Hash::make($request->new_password)
        ]);

        // Revoke all tokens after password change (Fix #2)
        $owner->tokens()->delete();

        return $this->success(null, 'Your password has been changed successfully. Please log in again with your new password.');
    }

    /**
     * Return the restaurant's current payout account (for the settings form).
     */
    public function getPayout(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        return $this->success([
            'payout_issuer' => $restaurant->payout_issuer,
            'payout_national_id' => $restaurant->payout_national_id,
            'payout_msisdn' => $restaurant->payout_msisdn,
            'payout_full_name' => $restaurant->payout_full_name,
            'payout_bank_account_number' => $restaurant->payout_bank_account_number,
            'payout_bank_code' => $restaurant->payout_bank_code,
            'payout_verified' => (bool) $restaurant->payout_verified,
            'is_complete' => $restaurant->hasPayoutAccount(),
            'wallet_issuers' => \App\Services\PaymobPayoutService::WALLET_ISSUERS,
            'bank_issuers' => \App\Services\PaymobPayoutService::BANK_ISSUERS,
        ], 'Payout account retrieved successfully');
    }

    /**
     * Create/update the restaurant's payout account. Editing details resets the
     * admin verification flag so a changed account is re-checked before payout.
     */
    public function updatePayout(Request $request): JsonResponse
    {
        $restaurant = $request->user()->restaurant;
        if (!$restaurant) {
            return $this->error('Restaurant profile not found.', 404);
        }

        $walletIssuers = \App\Services\PaymobPayoutService::WALLET_ISSUERS;
        $bankIssuers = \App\Services\PaymobPayoutService::BANK_ISSUERS;
        $allIssuers = array_merge($walletIssuers, $bankIssuers);

        $validator = Validator::make($request->all(), [
            'payout_issuer' => 'required|string|in:' . implode(',', $allIssuers),
            'payout_national_id' => 'required|string|size:14',
            // Wallet
            'payout_msisdn' => 'nullable|string|regex:/^01[0-9]{9}$/',
            // Bank
            'payout_full_name' => 'nullable|string|max:255',
            'payout_bank_account_number' => 'nullable|string|max:64',
            'payout_bank_code' => 'nullable|string|max:32',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $issuer = $request->input('payout_issuer');

        // Enforce issuer-specific required fields.
        if (in_array($issuer, $walletIssuers, true)) {
            if (!$request->filled('payout_msisdn')) {
                return $this->error('A wallet phone number (msisdn) is required for this payout method.', 422);
            }
        } elseif (in_array($issuer, $bankIssuers, true)) {
            foreach (['payout_full_name', 'payout_bank_account_number', 'payout_bank_code'] as $f) {
                if (!$request->filled($f)) {
                    return $this->error('Full name, account/IBAN and bank code are required for bank payouts.', 422);
                }
            }
        }

        $restaurant->update([
            'payout_issuer' => $issuer,
            'payout_national_id' => $request->input('payout_national_id'),
            'payout_msisdn' => in_array($issuer, $walletIssuers, true) ? $request->input('payout_msisdn') : null,
            'payout_full_name' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_full_name') : null,
            'payout_bank_account_number' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_bank_account_number') : null,
            'payout_bank_code' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_bank_code') : null,
            'payout_verified' => false,
        ]);

        return $this->success([
            'is_complete' => $restaurant->fresh()->hasPayoutAccount(),
        ], 'Payout account saved successfully.');
    }
}
