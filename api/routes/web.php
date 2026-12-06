<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return response()->json(['message' => 'Welcome to Venyo API']);
});

// Release 4 (I20): sitemap for Google (the .htaccess sends /sitemap.xml here).
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index']);
