<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileController extends BaseController
{
    /**
     * Get user profile.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load(['importantDates']);
        return $this->success(new UserResource($user), 'Profile retrieved successfully');
    }

    /**
     * Update user profile.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => 'required|string|max:20',
            // Release A (CRM): optional birthday (day and month only, no year)
            'birth_day' => 'nullable|integer|between:1,31|required_with:birth_month',
            'birth_month' => 'nullable|integer|between:1,12|required_with:birth_day',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        if ($request->filled('birth_day') && !checkdate((int) $request->input('birth_month'), (int) $request->input('birth_day'), 2024)) {
            return $this->error('Please enter a valid birthday.', 422);
        }

        // Release C6 (Boss, 12 December): one phone number, one account.
        $phone = \App\Utils\Phone::normalize($request->input('phone'));
        if ($phone === null) {
            return $this->error('Please enter a valid mobile number, for example 01012345678 (or with your country code, for example +44...).', 422);
        }
        if (User::phoneTakenBy($phone, (int) $user->id)) {
            return $this->error('This phone number is already registered with another Venyo account.', 422);
        }

        // Email cannot be changed by user
        $user->update(['name' => $request->input('name'), 'phone' => $phone]);

        // Birthday is only touched when the page sends it (sending empty values clears it).
        if ($request->has('birth_day') || $request->has('birth_month')) {
            $user->update([
                'birth_day' => $request->filled('birth_day') ? (int) $request->input('birth_day') : null,
                'birth_month' => $request->filled('birth_month') ? (int) $request->input('birth_month') : null,
            ]);
        }

        return $this->success(new UserResource($user), 'Profile updated successfully');
    }

    /**
     * Release C4 (Release A2, E30): save only the birthday (day and month), for example from the
     * question on the booking page when the occasion is "Birthday".
     */
    public function updateBirthday(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'birth_day' => 'required|integer|between:1,31',
            'birth_month' => 'required|integer|between:1,12',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }
        if (!checkdate((int) $request->input('birth_month'), (int) $request->input('birth_day'), 2024)) {
            return $this->error('Please enter a valid birthday.', 422);
        }

        $user = $request->user();
        $user->update([
            'birth_day' => (int) $request->input('birth_day'),
            'birth_month' => (int) $request->input('birth_month'),
        ]);

        return $this->success(new UserResource($user), 'Birthday saved');
    }

    /**
     * Update user password.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        if (!Hash::check($request->input('current_password'), $request->user()->password)) {
            return $this->error('The provided password does not match your current password.', 422);
        }

        $request->user()->update([
            'password' => Hash::make($request->input('password')),
        ]);

        // Revoke all tokens after password change (Fix #2)
        $request->user()->tokens()->delete();

        return $this->success(null, 'Password updated successfully. Please log in again.');
    }

    /**
     * Update user locale.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function updateLocale(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'locale' => 'required|string|in:ar,en',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $request->user()->update([
            'locale' => $request->input('locale'),
        ]);

        return $this->success(null, 'Language preference updated successfully');
    }

    /**
     * Update user avatar.
     */
    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => 'required|image|max:2048', // 2MB Max
        ]);

        $user = $request->user();

        if ($request->hasFile('avatar')) {
            // Delete old avatar if exists
            if ($user->avatar_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($user->avatar_path);
            }

            $path = $request->file('avatar')->store('users/' . $user->id . '/avatars', 'public');

            $user->update([
                'avatar_path' => $path
            ]);
        }

        return $this->success(new UserResource($user), 'Avatar updated successfully');
    }

    /**
     * Delete user avatar.
     */
    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($user->avatar_path);
            $user->update(['avatar_path' => null]);
        }

        return $this->success(null, 'Avatar deleted successfully');
    }

    /**
     * Store a new important date.
     */
    public function storeDate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'type' => 'required|string',
            'label' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $date = $request->user()->importantDates()->create($request->all());

        return $this->success($date, 'Date added successfully');
    }

    /**
     * Delete an important date.
     */
    public function deleteDate($id): JsonResponse
    {
        // Using auth()->user() is easier.
        $date = auth()->user()->importantDates()->find($id);

        if (!$date) {
            return $this->error('Date not found', 404);
        }

        $date->delete();

        return $this->success(null, 'Date deleted successfully');
    }
}
