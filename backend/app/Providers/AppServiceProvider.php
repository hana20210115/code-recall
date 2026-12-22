<?php

namespace App\Providers;

use App\Services\GeminiClient;
use App\Services\GeminiClientInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * 同じIPアドレスから1時間にゲストログインできる回数（docs/requirements.md 4章）
     */
    const GUEST_LOGIN_LIMIT_PER_HOUR = 5;

    /**
     * ゲストログインの回数制限を超えたときのメッセージ（docs/screens.md 1.3）
     */
    const GUEST_LOGIN_LIMIT_MESSAGE = '短時間にゲストログインが続いたため、しばらく時間をおいてから再度お試しください。';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // GeminiClientInterface を頼まれたら、本物の GeminiClient を渡す（テストではここを偽物に差し替える）
        $this->app->bind(GeminiClientInterface::class, GeminiClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ゲストログインの回数制限（routes/api.php の throttle:guest-login で使う）
        // ゲストを大量に作られて DB や AI 利用枠を圧迫されないよう、IPアドレスごとに数える
        RateLimiter::for('guest-login', function (Request $request) {
            return Limit::perHour(self::GUEST_LOGIN_LIMIT_PER_HOUR)
                ->by($request->ip())
                ->response(function (Request $request, array $headers) {
                    // $headers には「あと何秒で再び使えるか」（Retry-After）が入っているので、そのまま返す
                    return response()->json(
                        ['message' => self::GUEST_LOGIN_LIMIT_MESSAGE],
                        Response::HTTP_TOO_MANY_REQUESTS,
                        $headers
                    );
                });
        });
    }
}
