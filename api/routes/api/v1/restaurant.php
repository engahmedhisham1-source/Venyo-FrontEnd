<?php

use App\Http\Controllers\Api\V1\Restaurant\AuthController;
use App\Http\Controllers\Api\V1\Restaurant\ProfileController;
use App\Http\Controllers\Api\V1\Restaurant\TimeSlotController;
use App\Http\Controllers\Api\V1\Restaurant\ReservationController;
use App\Http\Controllers\Api\V1\Restaurant\PhotoController;
use App\Http\Controllers\Api\V1\Restaurant\SubscriptionController;
use App\Http\Controllers\Api\V1\Restaurant\StatisticsController;
use App\Http\Controllers\Api\V1\Restaurant\NotificationController;
use App\Http\Controllers\Api\V1\Restaurant\FacilityController;
use App\Http\Controllers\Api\V1\Restaurant\PromotionController;
use App\Http\Controllers\Api\V1\Restaurant\PaymentController;
use App\Http\Controllers\Api\V1\Restaurant\CrmController;
use App\Http\Controllers\Api\V1\Restaurant\CampaignController;
use App\Http\Controllers\Api\V1\Restaurant\CreditController;
use App\Http\Controllers\Api\V1\Restaurant\PayoutController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Restaurant API Routes
|--------------------------------------------------------------------------
*/

// Public Auth Routes
Route::middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

Route::middleware('throttle:auth-sensitive')->group(function () {
    Route::post('verify-email', [AuthController::class, 'verifyEmailCode']);
    Route::post('resend-verification', [AuthController::class, 'resendVerificationCode']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('verify-reset-code', [AuthController::class, 'verifyResetCode']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
});

// Protected Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Pusher Broadcasting Auth
    Route::post('broadcasting/auth', function (\Illuminate\Http\Request $request) {
        $pusher = new \Pusher\Pusher(
            config('broadcasting.connections.pusher.key'),
            config('broadcasting.connections.pusher.secret'),
            config('broadcasting.connections.pusher.app_id'),
            config('broadcasting.connections.pusher.options')
        );

        $channelName = $request->input('channel_name');
        $socketId = $request->input('socket_id');

        // Extract restaurant ID from channel name (private-restaurant.{id})
        if (preg_match('/^private-restaurant\.([a-zA-Z0-9]+)$/', $channelName, $matches)) {
            $id = $matches[1];
            $restaurantId = is_numeric($id) ? (int) $id : \App\Models\Restaurant::decodeId($id);
            $owner = $request->user();

            // Check if this owner owns a restaurant with this ID
            $restaurant = $owner->restaurant;
            $hasAccess = $restaurantId && $restaurant && $restaurant->id == $restaurantId;

            if ($hasAccess) {
                $auth = $pusher->authorizeChannel($channelName, $socketId);
                return response()->json(json_decode($auth));
            }
        }

        return response()->json(['error' => 'Unauthorized'], 403);
    });

    // Statistics
    Route::get('statistics/summary', [StatisticsController::class, 'index']);

    // Profile
    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::get('lookups', [ProfileController::class, 'lookups']);
    Route::put('profile/owner', [ProfileController::class, 'updateOwner']);
    Route::put('profile/password', [ProfileController::class, 'changePassword']);
    Route::put('profile/policies', [ProfileController::class, 'updatePolicies']);
    Route::put('profile/status', [ProfileController::class, 'updateStatus']);
    Route::get('profile/payout', [ProfileController::class, 'getPayout']);
    Route::put('profile/payout', [ProfileController::class, 'updatePayout']);

    // Photos
    Route::prefix('photos')->group(function () {
        Route::post('/', [PhotoController::class, 'store']);
        Route::delete('/{id}', [PhotoController::class, 'destroy']);
        Route::post('/{id}/set-cover', [PhotoController::class, 'setCover']);
    });

    // Time Slots
    Route::prefix('slots')->group(function () {
        Route::get('/', [TimeSlotController::class, 'index']);
        Route::post('/', [TimeSlotController::class, 'store']);
        Route::post('/regenerate', [TimeSlotController::class, 'regenerate']);
        Route::put('/capacity', [TimeSlotController::class, 'updateCapacity']);
        Route::put('/{id}/capacity', [TimeSlotController::class, 'updateSlotCapacity'])->whereNumber('id'); // Release B
        Route::post('/toggle-availability', [TimeSlotController::class, 'toggleAvailability']);
        Route::post('/table-deposit-required', [TimeSlotController::class, 'updateTableDepositRequired']); // Release E2
        Route::delete('/{id}', [TimeSlotController::class, 'destroy']);
    });

    // Reservations
    Route::prefix('reservations')->group(function () {
        Route::get('/', [ReservationController::class, 'index']);
        Route::get('/{id}', [ReservationController::class, 'show']);
        Route::put('/{id}/status', [ReservationController::class, 'updateStatus']);
    });

    // Release A (CRM): guests, profile, audiences, Add Customer and import
    // Release B: CRM, campaigns and credits need a paid, running subscription
    Route::prefix('crm')->middleware('subscribed')->group(function () {
        Route::get('guests', [CrmController::class, 'index']);
        Route::post('guests', [CrmController::class, 'store'])->middleware('throttle:60,1');
        Route::get('guests/{id}', [CrmController::class, 'show']);
        Route::put('guests/{id}/spend', [CrmController::class, 'updateSpend']);
        Route::put('guests/{id}/visits', [CrmController::class, 'updateVisits']); // Release C3 (B91)
        Route::post('guests/{id}/notes', [CrmController::class, 'addNote']);
        Route::delete('guests/{id}/notes/{noteId}', [CrmController::class, 'deleteNote']);
        Route::get('tab-counts', [CrmController::class, 'tabCounts']);
        Route::get('settings', [CrmController::class, 'settings']);
        Route::put('settings', [CrmController::class, 'updateSettings']);
        // Release D2: guest ladder treats and Badge-friendly (Loyalty Final V3 A and C2)
        Route::get('loyalty', [\App\Http\Controllers\Api\V1\Restaurant\LoyaltySettingsController::class, 'show']);
        Route::put('loyalty', [\App\Http\Controllers\Api\V1\Restaurant\LoyaltySettingsController::class, 'update']);
        Route::get('import/template', [CrmController::class, 'importTemplate']);
        Route::post('import', [CrmController::class, 'import'])->middleware('throttle:10,1');
        Route::get('audiences', [CrmController::class, 'audiences']);
        Route::post('audiences/preview', [CrmController::class, 'previewAudience']);
        Route::post('audiences', [CrmController::class, 'storeAudience']);
        Route::get('audiences/{id}', [CrmController::class, 'showAudience']);
        Route::put('audiences/{id}', [CrmController::class, 'updateAudience']);
        Route::post('audiences/{id}/duplicate', [CrmController::class, 'duplicateAudience']);
        Route::delete('audiences/{id}', [CrmController::class, 'destroyAudience']);
    });

    // Release B: campaigns (Screens 5 to 11)
    Route::prefix('campaigns')->middleware('subscribed')->group(function () {
        Route::get('/', [CampaignController::class, 'index']);
        Route::get('options', [CampaignController::class, 'options']);
        Route::put('settings', [CampaignController::class, 'updateSettings']);
        Route::post('preview-audience', [CampaignController::class, 'previewAudience']);
        Route::post('/', [CampaignController::class, 'save'])->middleware('throttle:60,1');
        Route::get('{id}', [CampaignController::class, 'show']);
        Route::put('{id}', [CampaignController::class, 'save'])->middleware('throttle:60,1');
        Route::get('{id}/numbers', [CampaignController::class, 'numbers']);
        Route::post('{id}/launch', [CampaignController::class, 'launch'])->middleware('throttle:20,1');
        Route::post('{id}/edit', [CampaignController::class, 'backToDraft']);
        Route::delete('{id}', [CampaignController::class, 'destroy']);
        Route::get('{id}/analytics', [CampaignController::class, 'analytics']);
    });

    // Release B: campaign credits (bought through Paymob)
    Route::prefix('credits')->middleware('subscribed')->group(function () {
        Route::get('/', [CreditController::class, 'index']);
        Route::post('topup', [CreditController::class, 'topup'])->middleware('throttle:20,1');
    });

    // Release C: weekly payouts (what Venyo owes this restaurant, paid every Thursday)
    Route::get('payouts', [PayoutController::class, 'index']);

    // Subscriptions & Plans
    Route::get('plans', [SubscriptionController::class, 'plans']);
    Route::prefix('subscriptions')->group(function () {
        Route::get('/', [SubscriptionController::class, 'index']);
        Route::post('/', [SubscriptionController::class, 'subscribe']);
        Route::post('/cancel', [SubscriptionController::class, 'cancelPending']);
        Route::get('/invoices', [SubscriptionController::class, 'invoices']);
    });

    // Menu Management
    Route::prefix('menu')->group(function () {
        Route::get('/categories', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'categories']);
        Route::post('/categories', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'storeCategory']);
        Route::put('/categories/{id}', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'updateCategory']);
        Route::delete('/categories/{id}', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'destroyCategory']);
        Route::post('/categories/sort', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'sortCategories']);

        Route::get('/items', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'items']);
        Route::post('/items', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'storeItem']);
        Route::post('/items/{id}', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'updateItem']); // Use POST for multipart/form-data
        Route::delete('/items/{id}', [\App\Http\Controllers\Api\V1\Restaurant\MenuController::class, 'destroyItem']);
    });

    // Profile Photos
    Route::post('profile/photos', [PhotoController::class, 'store']);

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::put('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::put('/read-all', [NotificationController::class, 'markAllAsRead']);
    });

    // Facilities (Experience Highlights)
    Route::prefix('facilities')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\V1\Restaurant\FacilityController::class, 'index']);
        Route::get('/current', [\App\Http\Controllers\Api\V1\Restaurant\FacilityController::class, 'current']);
        Route::post('/sync', [\App\Http\Controllers\Api\V1\Restaurant\FacilityController::class, 'sync']);
    });

    // Promotions
    Route::prefix('promotions')->group(function () {
        Route::get('/', [PromotionController::class, 'index']);
        Route::post('/subscribe', [PromotionController::class, 'subscribe']);
        Route::get('/history', [PromotionController::class, 'history']);
        Route::delete('/{id}', [PromotionController::class, 'cancel']);
    });

    // Payment (Paymob Integration)
    Route::prefix('payment')->middleware('throttle:10,1')->group(function () {
        Route::post('/initiate', [PaymentController::class, 'initiatePayment']);
        Route::get('/status/{transactionId}', [PaymentController::class, 'checkStatus']);
        Route::get('/history', [PaymentController::class, 'history']);
    });
});

