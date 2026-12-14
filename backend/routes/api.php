<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

// すべての API は /api/v1 から始める（/api は bootstrap/app.php で自動的に付く）
Route::prefix('v1')->group(function () {

    // ログインなしで使える API
    Route::post('/auth/register', RegisterController::class);
    Route::post('/auth/login', LoginController::class);

    // ログインが必要な API
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', LogoutController::class);
        Route::get('/auth/me', MeController::class);
    });
});
