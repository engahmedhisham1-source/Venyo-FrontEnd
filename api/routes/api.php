<?php

use App\Http\Controllers\Api\V1\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return response()->json(['message' => 'Welcome to Venyo API']);
});

/*
|--------------------------------------------------------------------------
| Paymob Payment Callbacks (Public - No Auth Required)
|--------------------------------------------------------------------------
| These routes are called by Paymob servers to notify us of payment status.
| Security is ensured via HMAC signature verification in the controller.
*/
Route::prefix('v1/payment')->group(function () {
    // Server-to-server webhook (POST)
    Route::post('callback', [PaymentCallbackController::class, 'handleCallback'])
        ->middleware('throttle:100,1'); // Increased for high-volume webhooks

    // User redirect after payment (GET) - Paymob redirects here
    Route::get('callback', [PaymentCallbackController::class, 'handleReturn']);
    Route::get('return', [PaymentCallbackController::class, 'handleReturn']);

    // Alternative webhook endpoint
    Route::post('processed', [PaymentCallbackController::class, 'handleProcessed'])
        ->middleware('throttle:100,1');
});

Route::prefix('v1')->group(function () {

    Route::get('/', function () {
        return response()->json(['message' => 'Welcome to Venyo V1 API']);
    });

    // Release A (CRM): public links in e-mails sent to restaurant guests (unsubscribe / confirm)
    Route::prefix('guest-response')->middleware('throttle:30,1')->group(function () {
        Route::get('info', [\App\Http\Controllers\Api\V1\GuestResponseController::class, 'info']);
        Route::post('unsubscribe', [\App\Http\Controllers\Api\V1\GuestResponseController::class, 'unsubscribe']);
        Route::post('confirm', [\App\Http\Controllers\Api\V1\GuestResponseController::class, 'confirm']);
    });

    // Release B: Amazon SES reports failed addresses (bounces) and spam complaints here
    Route::post('webhooks/ses/{secret}', [\App\Http\Controllers\Api\V1\SesWebhookController::class, 'handle'])
        ->middleware('throttle:600,1');

    // Customer Routes
    Route::prefix('customer')->group(base_path('routes/api/v1/customer.php'));

    // Restaurant Routes
    Route::prefix('restaurant')->group(base_path('routes/api/v1/restaurant.php'));

    // Admin Routes
    Route::prefix('admin')->group(base_path('routes/api/v1/admin.php'));

});
