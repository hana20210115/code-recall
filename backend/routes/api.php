<?php

use App\Http\Controllers\Auth\MeController;
use Illuminate\Support\Facades\Route;

// すべての API は /api/v1 から始める（/api は bootstrap/app.php で自動的に付く）
Route::prefix('v1')->group(function () {

    // ログインが必要な API
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', MeController::class);
    });
});
