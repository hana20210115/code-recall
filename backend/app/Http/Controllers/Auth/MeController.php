<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\AiRateLimiterService;
use Illuminate\Http\Request;

/**
 * GET /api/v1/auth/me
 *
 * ログイン中のユーザー情報と、今日の残りAI回数を返す（未ログインはルートの auth:sanctum で 401 になる）。
 */
class MeController extends Controller
{
    public function __invoke(Request $request, AiRateLimiterService $aiRateLimiterService): UserResource
    {
        $user = $request->user();

        return (new UserResource($user))
            ->withRemainingAiUses($aiRateLimiterService->remainingCount($user));
    }
}
