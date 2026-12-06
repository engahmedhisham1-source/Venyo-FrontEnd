<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Area;
use App\Models\SubArea;
use App\Models\RestaurantType;
use App\Models\RestaurantOwner;
use App\Models\VerificationCode;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends BaseController
{
    /**
     * Register a new restaurant owner and their restaurant details.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function register(Request $request): JsonResponse
    {
        // Decode hashed IDs from lookup API
        if ($request->has('sub_area_id') && !is_numeric($request->sub_area_id)) {
            $request->merge(['sub_area_id' => SubArea::decodeId($request->sub_area_id)]);
        }
        if ($request->has('restaurant_type_id') && !is_numeric($request->restaurant_type_id)) {
            $request->merge(['restaurant_type_id' => RestaurantType::decodeId($request->restaurant_type_id)]);
        }

        $walletIssuers = \App\Services\PaymobPayoutService::WALLET_ISSUERS;
        $bankIssuers = \App\Services\PaymobPayoutService::BANK_ISSUERS;
        $allIssuers = array_merge($walletIssuers, $bankIssuers);

        $validator = Validator::make($request->all(), [
            // Step 1: Account Information
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:restaurant_owners,email',
            'phone' => 'required|string|regex:/^01[0125][0-9]{8}$/',
            'password' => 'required|string|min:8|confirmed',
            // Step 2: Restaurant Details
            'restaurant_name' => 'required|string|max:255',
            'restaurant_name_ar' => 'required|string|max:255',
            'sub_area_id' => 'required|exists:sub_areas,id',
            'restaurant_type_id' => 'required|exists:restaurant_types,id',
            'restaurant_phone' => 'required|string|regex:/^01[0125][0-9]{8}$/',
            'menu_link' => 'nullable|url|max:255',
            // Step 2: Payout account (where Venyo disburses the restaurant's 60% share)
            'payout_issuer' => 'required|string|in:' . implode(',', $allIssuers),
            'payout_national_id' => 'required|string|size:14',
            'payout_msisdn' => 'nullable|string|regex:/^01[0-9]{9}$/',
            'payout_full_name' => 'nullable|string|max:255',
            'payout_bank_account_number' => 'nullable|string|max:64',
            'payout_bank_code' => 'nullable|string|max:32',
        ], [
            'restaurant_name_ar.required' => 'Please provide the restaurant name in Arabic.',
            'sub_area_id.required' => 'Please select a sub-area.',
            'restaurant_type_id.required' => 'Please select your establishment type.',
            'phone.regex' => 'Owner phone must be a valid Egyptian number.',
            'restaurant_phone.regex' => 'Restaurant phone must be a valid Egyptian number.',
            'sub_area_id.exists' => 'The selected sub-area is invalid.',
            'email.unique' => 'This email is already registered as a business partner.',
            'password.confirmed' => 'The password confirmation does not match.',
            'password.min' => 'For security, use at least 8 characters for your password.',
            'payout_issuer.required' => 'Please choose how you want to receive your payouts.',
            'payout_issuer.in' => 'The selected payout method is invalid.',
            'payout_national_id.required' => 'The account holder national ID is required.',
            'payout_national_id.size' => 'National ID must be exactly 14 digits.',
            'payout_msisdn.regex' => 'Enter a valid wallet phone number (01XXXXXXXXX).',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        // Enforce issuer-specific required payout fields.
        $issuer = $request->input('payout_issuer');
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

        try {
            return DB::transaction(function () use ($request) {
                $owner = RestaurantOwner::create([
                    'name' => $request->input('name'),
                    'email' => $request->input('email'),
                    'phone' => $request->input('phone'),
                    'password' => Hash::make($request->input('password')),
                    'temp_password' => false,
                ]);

                $walletIssuers = \App\Services\PaymobPayoutService::WALLET_ISSUERS;
                $bankIssuers = \App\Services\PaymobPayoutService::BANK_ISSUERS;
                $issuer = $request->input('payout_issuer');

                $owner->restaurant()->create([
                    'name_en' => $request->input('restaurant_name'),
                    'name_ar' => $request->input('restaurant_name_ar'),
                    'slug' => Str::slug($request->input('restaurant_name')) . '-' . Str::random(5),
                    'sub_area_id' => $request->input('sub_area_id'),
                    'restaurant_type_id' => $request->input('restaurant_type_id'),
                    'phone' => $request->input('restaurant_phone'),
                    'menu_link' => $request->input('menu_link'),
                    'is_active' => false,
                    // Payout account captured at registration (disbursement of the 60% share)
                    'payout_issuer' => $issuer,
                    'payout_national_id' => $request->input('payout_national_id'),
                    'payout_msisdn' => in_array($issuer, $walletIssuers, true) ? $request->input('payout_msisdn') : null,
                    'payout_full_name' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_full_name') : null,
                    'payout_bank_account_number' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_bank_account_number') : null,
                    'payout_bank_code' => in_array($issuer, $bankIssuers, true) ? $request->input('payout_bank_code') : null,
                    'payout_verified' => false,
                ]);

                $this->sendVerificationCode($owner);

                Log::channel('api')->info('New restaurant owner registered', ['owner_id' => $owner->id]);

                return $this->success([
                    'email' => $owner->email
                ], 'Registration initiated. Please verify your email.', 201);
            });
        } catch (\Exception $e) {
            Log::channel('api')->error('Restaurant registration failed', ['error' => $e->getMessage()]);
            return $this->error('Registration failed. Please try again.', 500);
        }
    }

    /**
     * Login a restaurant owner.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::with('restaurant')->where('email', $request->input('email'))->first();

        if (!$owner || !Hash::check($request->input('password'), $owner->password)) {
            return $this->error('Invalid credentials', 401);
        }

        // Check if owner account is suspended (banned by admin)
        if ($owner->is_active === false) {
            $message = 'Your owner account has been suspended.';
            if ($owner->admin_note) {
                $message .= ' Reason: ' . $owner->admin_note;
            } else {
                $message .= ' Please contact support.';
            }
            return $this->error($message, 403);
        }

        // Check if restaurant is deactivated (e.g., no subscription - owner can still access dashboard)
        // Note: This check is optional - if restaurant is inactive but owner is active,
        // we allow login so owner can manage subscription
        $restaurantSuspended = $owner->restaurant && !$owner->restaurant->is_active;
        $restaurantNote = $restaurantSuspended ? $owner->restaurant->admin_note : null;

        $token = $owner->createToken('owner_token')->plainTextToken;

        $hasActiveSubscription = $owner->restaurant?->subscriptions()
            ->where('status', 'active')
            ->exists() ?? false;

        $latestSubscription = $owner->restaurant?->subscriptions()->latest()->first();

        return $this->success([
            'owner' => $owner,
            'token' => $token,
            'email_verified' => $owner->email_verified_at !== null,
            'has_active_subscription' => $hasActiveSubscription,
            'subscription_status' => $latestSubscription?->status,
            'restaurant_active' => $owner->restaurant?->is_active ?? false,
            'restaurant_suspended' => $restaurantSuspended,
            'suspension_note' => $restaurantNote,
        ], 'Login successful');
    }

    /**
     * Request a password reset code.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:restaurant_owners,email',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::where('email', $request->input('email'))->first();

        // Check for rate limiting (at least 1 minute between resends)
        $latest = VerificationCode::where('owner_id', $owner->id)
            ->where('type', VerificationCode::TYPE_PASSWORD_RESET)
            ->latest()
            ->first();

        if ($latest && $latest->created_at->addMinute()->isFuture()) {
            return $this->error('Please wait a minute before requesting another code.', 429);
        }

        $verification = VerificationCode::generateFor($owner, VerificationCode::TYPE_PASSWORD_RESET);
        $owner->notify(new \App\Notifications\ResetPasswordNotification($verification->code));

        Log::channel('api')->info('Restaurant reset password code sent', ['owner_id' => $owner->id]);

        return $this->success(null, 'Password reset code has been sent to your email.');
    }

    /**
     * Verify the reset password code.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:restaurant_owners,email',
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::where('email', $request->input('email'))->first();

        $verification = VerificationCode::where('owner_id', $owner->id)
            ->where('type', VerificationCode::TYPE_PASSWORD_RESET)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$verification || !$verification->isValid()) {
            return $this->error('Invalid or expired reset code.', 400);
        }

        if ($verification->code !== $request->input('code')) {
            $verification->incrementAttempts();
            return $this->error('Incorrect code.', 400);
        }

        return $this->success(null, 'Reset code verified successfully.');
    }

    /**
     * Reset the password using the code.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:restaurant_owners,email',
            'code' => 'required|string|size:6',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::where('email', $request->input('email'))->first();

        $verification = VerificationCode::where('owner_id', $owner->id)
            ->where('type', VerificationCode::TYPE_PASSWORD_RESET)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$verification || !$verification->isValid() || $verification->code !== $request->input('code')) {
            return $this->error('Invalid reset request.', 400);
        }

        try {
            DB::transaction(function () use ($owner, $verification, $request) {
                $owner->update([
                    'password' => Hash::make($request->input('password')),
                ]);

                $verification->markAsUsed();
            });

            Log::channel('api')->info('Restaurant owner password reset successful', ['owner_id' => $owner->id]);

            return $this->success(null, 'Password has been reset successfully. You can now login.');
        } catch (\Exception $e) {
            Log::channel('api')->error('Password reset failed', ['owner_id' => $owner->id, 'error' => $e->getMessage()]);
            return $this->error('Unable to reset password. Please try again.', 500);
        }
    }

    /**
     * Logout a restaurant owner.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success(null, 'Logged out successfully');
    }

    /**
     * Verify email with 6-digit code.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function verifyEmailCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:restaurant_owners,email',
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::where('email', $request->input('email'))->first();

        if ($owner->email_verified_at) {
            return $this->success(null, 'Email already verified.');
        }

        $verification = VerificationCode::where('owner_id', $owner->id)
            ->where('type', VerificationCode::TYPE_EMAIL_VERIFICATION)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$verification) {
            return $this->error('No active verification code found. Please request a new one.', 404);
        }

        if ($verification->expires_at->isPast()) {
            return $this->error('Verification code has expired. Please request a new one.', 400);
        }

        if ($verification->attempts >= VerificationCode::MAX_ATTEMPTS) {
            return $this->error('Too many incorrect attempts. Please request a new code.', 429);
        }

        $verification->incrementAttempts();

        if ($verification->code !== $request->input('code')) {
            $remaining = VerificationCode::MAX_ATTEMPTS - $verification->attempts;
            if ($remaining <= 0) {
                return $this->error('Too many attempts. Please request a new code.', 429);
            }
            return $this->error("Incorrect code. {$remaining} attempts remaining.", 400);
        }

        try {
            DB::transaction(function () use ($owner, $verification) {
                $owner->forceFill([
                    'email_verified_at' => now(),
                ])->save();

                $verification->markAsUsed();
            });

            $token = $owner->createToken('owner_token')->plainTextToken;

            Log::channel('api')->info('Restaurant owner email verified', ['owner_id' => $owner->id]);

            $hasActiveSubscription = $owner->restaurant?->subscriptions()
                ->where('status', 'active')
                ->exists() ?? false;

            $latestSubscription = $owner->restaurant?->subscriptions()->latest()->first();

            return $this->success([
                'owner' => $owner,
                'token' => $token,
                'email_verified' => true,
                'has_active_subscription' => $hasActiveSubscription,
                'subscription_status' => $latestSubscription?->status,
                'restaurant_active' => $owner->restaurant?->is_active ?? false,
            ], 'Email verified successfully!');
        } catch (\Exception $e) {
            Log::channel('api')->error('Email verification failed', ['owner_id' => $owner->id, 'error' => $e->getMessage()]);
            return $this->error('Unable to verify email. Please try again.', 500);
        }
    }

    /**
     * Resend verification code.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function resendVerificationCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:restaurant_owners,email',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $owner = RestaurantOwner::where('email', $request->input('email'))->first();

        if ($owner->email_verified_at) {
            return $this->error('Email already verified.', 400);
        }

        // Check for rate limiting (at least 1 minute between resends)
        $latest = VerificationCode::where('owner_id', $owner->id)
            ->where('type', VerificationCode::TYPE_EMAIL_VERIFICATION)
            ->latest()
            ->first();

        if ($latest && $latest->created_at->addMinute()->isFuture()) {
            return $this->error('Please wait a minute before requesting another code.', 429);
        }

        $this->sendVerificationCode($owner);

        return $this->success(null, 'Verification code has been resent to your email.');
    }

    /**
     * Helper: Send verification code email.
     */
    private function sendVerificationCode(RestaurantOwner $owner): void
    {
        $verification = VerificationCode::generateFor($owner, VerificationCode::TYPE_EMAIL_VERIFICATION);
        $owner->notify(new VerifyEmailNotification($verification->code));
        Log::channel('api')->info('Restaurant verification code sent', ['owner_id' => $owner->id]);
    }
}
