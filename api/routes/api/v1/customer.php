<?php

use App\Http\Controllers\Api\V1\Customer\AuthController;
use App\Http\Controllers\Api\V1\Customer\RestaurantController;
use App\Http\Controllers\Api\V1\Customer\ReservationController;
use App\Http\Controllers\Api\V1\Customer\ReviewController;
use App\Http\Controllers\Api\V1\Customer\FavoriteController;
use App\Http\Controllers\Api\V1\Customer\ProfileController;
use App\Http\Controllers\Api\V1\PublicLookupController;
use App\Http\Controllers\Api\V1\Customer\ContactController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customer API Routes
|--------------------------------------------------------------------------
*/

// Public Lookups (cached server-side; still under global api throttle)
Route::get('areas', [PublicLookupController::class, 'areas']);
Route::get('cuisines', [PublicLookupController::class, 'cuisines']);
Route::get('types', [PublicLookupController::class, 'types']);
Route::get('banners', [PublicLookupController::class, 'banners']);
Route::get('faqs', [PublicLookupController::class, 'faqs']);

// Public Auth Routes
Route::middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('auth/google', [AuthController::class, 'googleAuth']);
});

Route::middleware('throttle:auth-sensitive')->group(function () {
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('password/verify-code', [AuthController::class, 'verifyResetCode']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);

// Sign in straight from a link we emailed (used by the review request email)
Route::post('auth/email-link', [AuthController::class, 'loginWithEmailLink'])
    ->middleware('throttle:20,1');
});

// contact us
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:contact');

// Restaurant Browsing (Public)
Route::prefix('restaurants')->middleware('throttle:customer-browse')->group(function () {
    Route::get('/', [RestaurantController::class, 'index']);
    Route::get('/home', [RestaurantController::class, 'home']);
    Route::get('/promoted', [RestaurantController::class, 'promoted']);
    Route::get('/{slug}', [RestaurantController::class, 'show']);
    Route::post('/{slug}/visit', [RestaurantController::class, 'trackVisit']);
    Route::get('/{slug}/available-slots', [RestaurantController::class, 'availableSlots']);
    // Read-only menu browsing (no ordering) — used by customer/menu.html
    Route::get('/{slug}/menu', [RestaurantController::class, 'menu']);
});

// Release B: the diner's personal campaign link ("Book with this offer")
Route::get('offers/{token}', [\App\Http\Controllers\Api\V1\Customer\OfferController::class, 'show'])
    ->middleware('throttle:60,1');

// Pre-order Config (Public)
Route::get('/preorder/config', function (\Illuminate\Http\Request $request) {
    // Release C2 (B162): the deposit depends on the diner's status at the restaurant.
    // Without a signed-in diner and his reservation, the First-timer deposit (the highest) is quoted.
    $deposits = \App\Models\Setting::depositsByStatus();
    $status = 'first_timer';
    $user = auth('sanctum')->user();
    $rawId = (string) $request->query('reservation_id', '');
    if ($user instanceof \App\Models\User && $rawId !== '') {
        $realId = \App\Models\Reservation::decodeId($rawId) ?? (ctype_digit($rawId) ? (int) $rawId : null);
        $reservation = $realId
            ? \App\Models\Reservation::with('restaurant')->where('id', $realId)->where('user_id', $user->id)->first()
            : null;
        if ($reservation && $reservation->restaurant) {
            $status = app(\App\Services\CrmService::class)->statusOfUser($reservation->restaurant, (int) $user->id);
        }
    }

    return response()->json([
        'success' => true,
        'data' => [
            'free_period_enabled' => config('preorder.free_period_enabled', false),
            // Share of the total collected online for THIS diner — set per status from the admin panel.
            'deposit_percent' => $deposits[$status],
            'deposit_status' => $status,
            'deposit_status_name' => \App\Models\Setting::STATUS_NAMES[$status],
            'deposit_by_status' => $deposits,
            'deposit_min_percent' => min($deposits),
            'deposit_max_percent' => max($deposits),
            'commission_percent' => \App\Models\Setting::commissionPercent(),
        ],
    ]);
})->middleware('throttle:customer-browse');

// Protected Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    Route::middleware('throttle:auth-sensitive')->group(function () {
        Route::post('email/verify-code', [AuthController::class, 'verifyEmailCode']);
        Route::post('email/resend-code', [AuthController::class, 'resendVerificationCode']);
    });

    // Reservations
    Route::prefix('reservations')->group(function () {
        Route::get('/', [ReservationController::class, 'index']);
        Route::get('/{id}', [ReservationController::class, 'show']);
        Route::post('/lock-slot', [ReservationController::class, 'lockSlot'])
            ->middleware('throttle:customer-booking');
        Route::post('/', [ReservationController::class, 'store'])
            ->middleware('throttle:customer-booking');
        Route::post('/{id}/cancel', [ReservationController::class, 'cancel']);
        Route::get('/{id}/menu', [ReservationController::class, 'getMenu']);
        Route::post('/{id}/pre-order', [ReservationController::class, 'submitPreOrder'])
            ->middleware('throttle:customer-booking');
        Route::post('/order/{id}/retry-payment', [ReservationController::class, 'retryPayment'])
            ->middleware('throttle:customer-booking');
        Route::post('/{id}/table-deposit/pay', [ReservationController::class, 'initiateTableDepositPayment'])
            ->middleware('throttle:customer-booking');
    });

    // Reviews
    Route::prefix('reviews')->group(function () {
        Route::get('/', [ReviewController::class, 'index']);
        Route::post('/', [ReviewController::class, 'store']);
    });

    // Favorites
    Route::prefix('favorites')->group(function () {
        Route::get('/', [FavoriteController::class, 'index']);
        Route::post('/toggle', [FavoriteController::class, 'toggle']);
    });

    // Profile
    // Release D1: Venyo Rewards (points, badge, Explorer voucher) for the "My Status & Badges" page and the pre-order page
    Route::get('/rewards', function (\Illuminate\Http\Request $request) {
        return response()->json([
            'success' => true,
            'data' => app(\App\Services\LoyaltyService::class)->summaryFor($request->user()),
        ]);
    });

    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::put('/password', [ProfileController::class, 'updatePassword']);
        Route::put('/locale', [ProfileController::class, 'updateLocale']);
        Route::put('/birthday', [ProfileController::class, 'updateBirthday']); // Release C4 (A2, E30)

        // New Profile Features
        Route::post('/avatar', [ProfileController::class, 'updateAvatar']);
        Route::delete('/avatar', [ProfileController::class, 'deleteAvatar']);
        Route::post('/dates', [ProfileController::class, 'storeDate']);
        Route::delete('/dates/{id}', [ProfileController::class, 'deleteDate']);
    });

});
