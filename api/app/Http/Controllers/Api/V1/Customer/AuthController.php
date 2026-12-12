<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends BaseController
{
    /**
     * Register a new customer.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'required|string|max:20',
            // Release A (CRM): optional birthday (day and month only, no year)
            'birth_day' => 'nullable|integer|between:1,31|required_with:birth_month',
            'birth_month' => 'nullable|integer|between:1,12|required_with:birth_day',
            'password' => 'required|string|min:8|confirmed',
            'terms' => 'required|accepted',
        ], [
            'email.unique' => 'This email is already registered.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password.min' => 'Password must be at least 8 characters.',
            'terms.accepted' => 'You must agree to the Terms of Service and Privacy Policy.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        if ($request->filled('birth_day') && !checkdate((int) $request->input('birth_month'), (int) $request->input('birth_day'), 2024)) {
            return $this->error('Please enter a valid birthday.', 422);
        }

        // Release C6 (Boss, 12 December): one phone number, one account.
        $phone = \App\Utils\Phone::normalize($request->input('phone'));
        if ($phone === null) {
            return $this->error('Please enter a valid mobile number, for example 01012345678 (or with your country code, for example +44...).', 422);
        }
        if (User::phoneTakenBy($phone)) {
            Log::channel('api')->info('Registration refused: phone already registered', ['phone_end' => substr($phone, -4)]);
            return $this->error('This phone number is already registered with another Venyo account. Please log in with that account, or use "Forgot password" if you no longer remember it.', 422);
        }

        try {
            $user = User::create([
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'phone' => $phone,
                'birth_day' => $request->filled('birth_day') ? (int) $request->input('birth_day') : null,
                'birth_month' => $request->filled('birth_month') ? (int) $request->input('birth_month') : null,
                'password' => Hash::make($request->input('password')),
                'is_active' => true,
            ]);

            // Generate verification code and send email
            $this->sendVerificationCode($user);

            $token = $user->createToken('customer_token')->plainTextToken;

            Log::channel('api')->info('User registered', ['user_id' => $user->id, 'email' => $user->email]);

            return $this->success([
                'user' => new UserResource($user),
                'token' => $token,
                'email_verified' => false,
            ], 'Registration successful! Please check your email for a verification code.', 201);

        } catch (\Exception $e) {
            Log::channel('api')->error('Registration failed', ['error' => $e->getMessage()]);
            return $this->error('Registration failed. Please try again.', 500);
        }
    }

    /**
     * Login a customer.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->error('Please enter a valid email and password.', 422);
        }

        $user = User::where('email', $request->input('email'))->first();

        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            return $this->error('Invalid email or password.', 401);
        }

        if (!$user->is_active) {
            $message = 'Your account has been deactivated.';
            if ($user->admin_note) {
                $message .= ' Reason: ' . $user->admin_note;
            } else {
                $message .= ' Please contact support.';
            }
            return $this->error($message, 403);
        }

        $token = $user->createToken('customer_token')->plainTextToken;

        Log::channel('api')->info('User logged in', ['user_id' => $user->id]);

        return $this->success([
            'user' => new UserResource($user),
            'token' => $token,
            'email_verified' => $user->hasVerifiedEmail(),
        ], 'Welcome back!');
    }

    /**
     * Sign in / register a customer with Google (Google Identity Services).
     *
     * The frontend obtains a signed Google ID token (JWT) and posts it here as
     * `credential`. We verify it against Google, match the audience to our own
     * OAuth client id, then find-or-create the user and issue a Sanctum token.
     */
    public function googleAuth(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'credential' => 'required|string',
        ], [
            'credential.required' => 'Missing Google credential.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        $clientId = config('services.google.client_id');
        if (empty($clientId)) {
            return $this->error('Google sign-in is not configured yet.', 503);
        }

        // Verify the ID token with Google (validates signature + expiry server-side).
        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(15)
                ->get('https://oauth2.googleapis.com/tokeninfo', [
                    'id_token' => $request->input('credential'),
                ]);
        } catch (\Throwable $e) {
            Log::channel('api')->error('Google tokeninfo request failed', ['error' => $e->getMessage()]);
            return $this->error('Could not verify Google account. Please try again.', 502);
        }

        if (!$resp->successful()) {
            return $this->error('Invalid or expired Google session. Please try again.', 401);
        }

        $payload = $resp->json();

        // Audience must match our own client id (rejects tokens minted for other apps).
        if (!isset($payload['aud']) || !hash_equals((string) $clientId, (string) $payload['aud'])) {
            Log::channel('api')->warning('Google token audience mismatch', ['aud' => $payload['aud'] ?? null]);
            return $this->error('This Google sign-in could not be verified.', 401);
        }

        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $email = $payload['email'] ?? null;
        $googleId = $payload['sub'] ?? null;

        if (!$email || !$googleId || !$emailVerified) {
            return $this->error('Your Google account has no verified email.', 422);
        }

        try {
            $user = User::where('google_id', $googleId)
                ->orWhere('email', $email)
                ->first();

            if (!$user) {
                $user = User::create([
                    'name' => $payload['name'] ?? strtok($email, '@'),
                    'email' => $email,
                    'google_id' => $googleId,
                    // Google users have no password; set a random one they can reset later.
                    'password' => Hash::make(Str::random(40)),
                    'is_active' => true,
                ]);
                // Google already verified the email — mark it verified locally too.
                $user->forceFill(['email_verified_at' => now()])->save();
            } else {
                // Link the Google id on first Google login for an existing email account.
                $dirty = false;
                if (empty($user->google_id)) {
                    $user->google_id = $googleId;
                    $dirty = true;
                }
                if (!$user->hasVerifiedEmail()) {
                    $user->email_verified_at = now();
                    $dirty = true;
                }
                if ($dirty) {
                    $user->save();
                }
            }

            if (!$user->is_active) {
                $message = 'Your account has been deactivated.';
                $message .= $user->admin_note ? ' Reason: ' . $user->admin_note : ' Please contact support.';
                return $this->error($message, 403);
            }

            $token = $user->createToken('customer_token')->plainTextToken;

            Log::channel('api')->info('User signed in with Google', ['user_id' => $user->id]);

            return $this->success([
                'user' => new UserResource($user),
                'token' => $token,
                'email_verified' => $user->hasVerifiedEmail(),
            ], 'Welcome to Venyo!');
        } catch (\Exception $e) {
            Log::channel('api')->error('Google sign-in failed', ['error' => $e->getMessage()]);
            return $this->error('Google sign-in failed. Please try again.', 500);
        }
    }

    /**
     * Logout a customer.
     */
    public function logout(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $request->user()->currentAccessToken()->delete();

        Log::channel('api')->info('User logged out', ['user_id' => $userId]);

        return $this->success(null, 'Logged out successfully');
    }

    /**
     * Verify email with code.
     */
    public function verifyEmailCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return $this->error('Please enter a valid 6-digit code.', 422);
        }

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->success(['already_verified' => true], 'Your email is already verified.');
        }

        $verification = VerificationCode::where('user_id', $user->id)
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

        $verification->markAsUsed();
        $user->markEmailAsVerified();

        Log::channel('api')->info('Email verified', ['user_id' => $user->id]);

        return $this->success(['verified' => true], 'Email verified successfully!');
    }

    /**
     * Resend verification code.
     */
    public function resendVerificationCode(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->success(['already_verified' => true], 'Your email is already verified.');
        }

        try {
            $this->sendVerificationCode($user);
            return $this->success(null, 'A new verification code has been sent to your email.');
        } catch (\Exception $e) {
            Log::channel('api')->error('Failed to send verification code', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            return $this->error('Unable to send verification code. Please try again.', 500);
        }
    }

    /**
     * Send password reset code.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return $this->error('Please enter a valid email address.', 422);
        }

        $user = User::where('email', $request->input('email'))->first();

        if (!$user) {
            // Return success even if email doesn't exist (security best practice)
            return $this->success(null, 'If this email is registered, you will receive a reset code.');
        }

        try {
            $this->sendResetCode($user);
            Log::channel('api')->info('Password reset code sent', ['user_id' => $user->id]);
            return $this->success(null, 'Password reset code sent to your email!');
        } catch (\Exception $e) {
            Log::channel('api')->error('Failed to send reset code', ['email' => $request->input('email'), 'error' => $e->getMessage()]);
            return $this->error('Unable to send reset code. Please try again.', 500);
        }
    }

    /**
     * Verify password reset code.
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        $user = User::where('email', $request->input('email'))->first();

        if (!$user) {
            return $this->error('Invalid email address.', 400);
        }

        $verification = VerificationCode::where('user_id', $user->id)
            ->where('type', VerificationCode::TYPE_PASSWORD_RESET)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$verification) {
            return $this->error('No active reset code found. Please request a new one.', 404);
        }

        if ($verification->expires_at->isPast()) {
            return $this->error('Reset code has expired. Please request a new one.', 400);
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

        // Don't mark as used yet - will be used when password is actually reset
        return $this->success(['valid' => true], 'Code verified. You can now reset your password.');
    }

    /**
     * Reset password with code.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|string|size:6',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'password.confirmed' => 'Password confirmation does not match.',
            'password.min' => 'Password must be at least 8 characters.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        $user = User::where('email', $request->input('email'))->first();

        if (!$user) {
            return $this->error('Invalid email address.', 400);
        }

        $verification = VerificationCode::where('user_id', $user->id)
            ->where('type', VerificationCode::TYPE_PASSWORD_RESET)
            ->where('code', $request->input('code'))
            ->whereNull('used_at')
            ->first();

        if (!$verification) {
            return $this->error('Registration record not found or code already used.', 404);
        }

        if ($verification->expires_at->isPast()) {
            return $this->error('Reset code has expired. Please request a new one.', 400);
        }

        if ($verification->attempts > VerificationCode::MAX_ATTEMPTS) {
            return $this->error('Too many incorrect attempts. Please request a new code.', 429);
        }

        try {
            $user->forceFill([
                'password' => Hash::make($request->input('password')),
                'remember_token' => Str::random(60),
            ])->save();

            $verification->markAsUsed();

            Log::channel('api')->info('Password reset successful', ['user_id' => $user->id]);

            return $this->success(null, 'Password has been reset successfully!');
        } catch (\Exception $e) {
            Log::channel('api')->error('Password reset failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            return $this->error('Unable to reset password. Please try again.', 500);
        }
    }

    /**
     * Sign a customer in from a link we emailed them.
     *
     * Used by the "write a review" email so the guest lands on the review form
     * without being asked for a password. The token is single-purpose, expires
     * after two weeks, and only ever returns a session for the account it was
     * issued to.
     */
    public function loginWithEmailLink(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|string|max:128',
        ]);

        if ($validator->fails()) {
            return $this->error('This link is not valid.', 422);
        }

        $link = \App\Models\LoginLink::resolve($request->input('token'));

        if (!$link) {
            return $this->error('This link has expired. Please sign in as usual.', 401);
        }

        $user = $link->user;

        if (!$user->is_active) {
            return $this->error('Your account has been deactivated. Please contact support.', 403);
        }

        $link->update(['last_used_at' => now()]);

        $token = $user->createToken('customer_email_link')->plainTextToken;

        Log::channel('api')->info('User signed in from an email link', [
            'user_id' => $user->id,
            'purpose' => $link->purpose,
        ]);

        return $this->success([
            'user' => new UserResource($user),
            'token' => $token,
            'email_verified' => $user->hasVerifiedEmail(),
        ], 'Welcome back!');
    }

    /**
     * Helper: Send verification code email.
     */
    private function sendVerificationCode(User $user): void
    {
        $verification = VerificationCode::generateFor($user, VerificationCode::TYPE_EMAIL_VERIFICATION);
        $user->notify(new VerifyEmailNotification($verification->code));
        Log::channel('api')->info('Verification code sent', ['user_id' => $user->id]);
    }

    /**
     * Helper: Send password reset code email.
     */
    private function sendResetCode(User $user): void
    {
        $verification = VerificationCode::generateFor($user, VerificationCode::TYPE_PASSWORD_RESET);
        $user->notify(new ResetPasswordNotification($verification->code));
    }
}
