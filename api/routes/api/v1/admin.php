<?php

use App\Http\Controllers\Api\V1\Admin\AuthController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\OwnerController;
use App\Http\Controllers\Api\V1\Admin\RestaurantController;
use App\Http\Controllers\Api\V1\Admin\ReservationController;
use App\Http\Controllers\Api\V1\Admin\InvoiceController;
use App\Http\Controllers\Api\V1\Admin\ContactMessageController;
use App\Http\Controllers\Api\V1\Admin\LookupController;
use App\Http\Controllers\Api\V1\Admin\SubAreaController;
use App\Http\Controllers\Api\V1\Admin\PlanController;
use App\Http\Controllers\Api\V1\Admin\StatisticsController;
use App\Http\Controllers\Api\V1\Admin\FacilityController;
use App\Http\Controllers\Api\V1\Admin\ReviewController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionController;
use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\PromotionTemplateController;
use App\Http\Controllers\Api\V1\Admin\PromotionController;
use App\Http\Controllers\Api\V1\Admin\BannerController;
use App\Http\Controllers\Api\V1\Admin\FaqController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\CampaignAdminController;
use App\Http\Controllers\Api\V1\Admin\PayoutAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin API Routes
|--------------------------------------------------------------------------
*/

// Public Auth Routes
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');

// Protected Routes (Release B: only a signed-in Venyo admin, never a diner's or a restaurant's login)
Route::middleware(['auth:sanctum', 'only.admin'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Profile Management
    Route::put('profile', [AuthController::class, 'updateProfile']);
    Route::put('profile/password', [AuthController::class, 'updatePassword']);


    // Dashboard Stats
    Route::prefix('statistics')->group(function () {
        Route::get('summary', [StatisticsController::class, 'summary']);
        Route::get('reservations', [StatisticsController::class, 'reservations']);
        Route::get('revenue', [StatisticsController::class, 'revenue']);
        Route::get('restaurants', [StatisticsController::class, 'restaurants']);
        Route::get('users', [StatisticsController::class, 'users']);
    });

    // User Management (Customers)
    Route::apiResource('users', UserController::class);

    // Restaurant Owner Management
    Route::apiResource('owners', OwnerController::class);

    // Marketing / Homepage Banners
    Route::apiResource('banners', BannerController::class);

    // FAQ Management
    Route::apiResource('faqs', FaqController::class);

    // Promotion Management
    Route::apiResource('promotion-templates', PromotionTemplateController::class);
    Route::post('promotions/{id}/reactivate', [PromotionController::class, 'reactivate']);
    Route::apiResource('promotions', PromotionController::class);

    // Restaurant Management
    Route::apiResource('restaurants', RestaurantController::class);
    Route::post('restaurants/{id}/crm-resume', [RestaurantController::class, 'crmResume']);
    Route::get('restaurants/{id}/menu', [RestaurantController::class, 'menu']);
    Route::get('restaurants/{id}/reservations', [RestaurantController::class, 'reservations']);

    // Reservation Management
    Route::apiResource('reservations', ReservationController::class);

    // Subscription Management
    Route::apiResource('subscriptions', SubscriptionController::class);
    Route::post('subscriptions/{id}/suspend', [SubscriptionController::class, 'suspend']);
    Route::post('subscriptions/{id}/resume', [SubscriptionController::class, 'resume']);

    // Invoice Management
    Route::apiResource('invoices', InvoiceController::class)->only(['index', 'show']);
    Route::post('invoices/{id}/approve', [InvoiceController::class, 'approve']);
    Route::post('invoices/{id}/reject', [InvoiceController::class, 'reject']);
    Route::post('invoices/{id}/void', [InvoiceController::class, 'void']);

    // Review Management
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show', 'update', 'destroy']);

    // Contact Messages (Read-only)
    Route::get('contact-messages', [ContactMessageController::class, 'index']);
    Route::get('contact-messages/{id}', [ContactMessageController::class, 'show']);
    Route::post('contact-messages/{id}/read', [ContactMessageController::class, 'markAsRead']);

    // Activity Log
    Route::get('activity-log', [ActivityLogController::class, 'index']);

    // Lookups Management
    Route::prefix('lookups')->group(function () {
        Route::get('areas', [LookupController::class, 'areasIndex']);
        Route::post('areas', [LookupController::class, 'areaStore']);
        Route::put('areas/{id}', [LookupController::class, 'areaUpdate']);
        Route::delete('areas/{id}', [LookupController::class, 'areaDestroy']);

        // Sub-Areas CRUD
        Route::get('sub-areas', [SubAreaController::class, 'index']);
        Route::post('sub-areas', [SubAreaController::class, 'store']);
        Route::put('sub-areas/{id}', [SubAreaController::class, 'update']);
        Route::delete('sub-areas/{id}', [SubAreaController::class, 'destroy']);

        Route::get('cuisines', [LookupController::class, 'cuisinesIndex']);
        Route::post('cuisines', [LookupController::class, 'cuisineStore']);
        Route::put('cuisines/{id}', [LookupController::class, 'cuisineUpdate']);
        Route::delete('cuisines/{id}', [LookupController::class, 'cuisineDestroy']);

        Route::get('restaurant-types', [LookupController::class, 'typesIndex']);
        Route::post('restaurant-types', [LookupController::class, 'typeStore']);
        Route::put('restaurant-types/{id}', [LookupController::class, 'typeUpdate']);
        Route::delete('restaurant-types/{id}', [LookupController::class, 'typeDestroy']);
    });

    // Plans Management
    Route::apiResource('plans', PlanController::class);

    // Facilities Management
    Route::apiResource('facilities', FacilityController::class);

    // Platform Settings (pre-order deposit, ...)
    Route::get('settings', [SettingController::class, 'index']);
    Route::put('settings', [SettingController::class, 'update']);

    // Release B: campaigns, credits and leads
    Route::get('campaigns/overview', [CampaignAdminController::class, 'overview']);
    Route::post('campaigns/resume/{restaurantId}', [CampaignAdminController::class, 'resume'])->whereNumber('restaurantId');
    // Release C: weekly payouts to restaurants (every Thursday)
    Route::get('payouts', [PayoutAdminController::class, 'index']);
    Route::get('payouts/batches/{id}', [PayoutAdminController::class, 'batch'])->whereNumber('id');
    Route::post('payouts/batches/{id}/pause', [PayoutAdminController::class, 'pause'])->whereNumber('id');
    Route::post('payouts/batches/{id}/resume', [PayoutAdminController::class, 'resume'])->whereNumber('id');
    Route::get('payout-settings', [PayoutAdminController::class, 'settings']);
    Route::put('payout-settings', [PayoutAdminController::class, 'updateSettings']);

    // Release C5: the ledger (B38, H1): every pre-order deposit and what Venyo owes each restaurant
    Route::get('ledger', [\App\Http\Controllers\Api\V1\Admin\LedgerController::class, 'index']);
    Route::get('ledger/summary', [\App\Http\Controllers\Api\V1\Admin\LedgerController::class, 'summary']);
    Route::put('ledger/{id}/note', [\App\Http\Controllers\Api\V1\Admin\LedgerController::class, 'updateNote'])->whereNumber('id');

    Route::get('campaign-settings', [CampaignAdminController::class, 'settings']);
    Route::put('campaign-settings', [CampaignAdminController::class, 'updateSettings']);
    Route::get('credit-packages', [CampaignAdminController::class, 'packages']);
    Route::post('credit-packages', [CampaignAdminController::class, 'savePackage']);
    Route::put('credit-packages/{id}', [CampaignAdminController::class, 'savePackage'])->whereNumber('id');
    Route::delete('credit-packages/{id}', [CampaignAdminController::class, 'deletePackage'])->whereNumber('id');
    Route::get('credits/restaurants', [CampaignAdminController::class, 'restaurants']);
    Route::post('credits/grant/{restaurantId}', [CampaignAdminController::class, 'grant'])->whereNumber('restaurantId');
    Route::get('credits/ledger/{restaurantId}', [CampaignAdminController::class, 'ledger'])->whereNumber('restaurantId');
    Route::get('leads', [CampaignAdminController::class, 'leads']);
    Route::post('leads', [CampaignAdminController::class, 'saveLead']);
    Route::put('leads/{id}', [CampaignAdminController::class, 'saveLead'])->whereNumber('id');
    Route::delete('leads/{id}', [CampaignAdminController::class, 'deleteLead'])->whereNumber('id');
});
