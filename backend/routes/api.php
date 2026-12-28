<?php

use App\Http\Controllers\Ai\GenerateCardDraftController;
use App\Http\Controllers\Ai\ShowAiGenerationJobController;
use App\Http\Controllers\Auth\GuestLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Card\DeleteCardController;
use App\Http\Controllers\Card\IndexCardController;
use App\Http\Controllers\Card\ShowCardController;
use App\Http\Controllers\Card\StoreCardController;
use App\Http\Controllers\Card\UpdateCardController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Guest\ResetGuestDataController;
use App\Http\Controllers\Review\IndexReviewLogController;
use App\Http\Controllers\Review\IndexTodayReviewController;
use App\Http\Controllers\Review\SubmitReviewController;
use App\Http\Controllers\Tag\DeleteTagController;
use App\Http\Controllers\Tag\IndexTagController;
use App\Http\Controllers\Tag\StoreTagController;
use Illuminate\Support\Facades\Route;

// すべての API は /api/v1 から始める（/api は bootstrap/app.php で自動的に付く）
Route::prefix('v1')->group(function () {

    // ログインなしで使える API
    Route::post('/auth/register', RegisterController::class);
    Route::post('/auth/login', LoginController::class);
    // 同じIPアドレスから1時間5回まで（制限の中身は AppServiceProvider の RateLimiter::for('guest-login')）
    Route::post('/auth/guest-login', GuestLoginController::class)->middleware('throttle:guest-login');

    // ログインが必要な API
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', LogoutController::class);
        Route::get('/auth/me', MeController::class);

        Route::post('/guest/reset', ResetGuestDataController::class);

        // ダッシュボード
        Route::get('/dashboard', DashboardController::class);

        // かみ砕きカード（{card} の ID から Card モデルが自動で取り出される。見つからなければ 404）
        Route::get('/cards', IndexCardController::class);
        Route::post('/cards', StoreCardController::class);
        Route::get('/cards/{card}', ShowCardController::class);
        Route::put('/cards/{card}', UpdateCardController::class);
        Route::delete('/cards/{card}', DeleteCardController::class);

        // タグ
        Route::get('/tags', IndexTagController::class);
        Route::post('/tags', StoreTagController::class);
        Route::delete('/tags/{tag}', DeleteTagController::class);

        // AI 下書き生成（受け付けたら 202 を返し、Gemini はキューの中で呼ぶ）
        Route::post('/ai/cards/generate', GenerateCardDraftController::class);
        // 下書きの完了を待つポーリング用（{aiGenerationJob} の UUID から記録が自動で取り出される。見つからなければ 404）
        Route::get('/ai/cards/jobs/{aiGenerationJob}', ShowAiGenerationJobController::class);

        // 忘却曲線レビュー
        Route::get('/reviews/today', IndexTodayReviewController::class);
        Route::post('/reviews/{card}/submit', SubmitReviewController::class);
        Route::get('/reviews/logs', IndexReviewLogController::class);
    });
});
