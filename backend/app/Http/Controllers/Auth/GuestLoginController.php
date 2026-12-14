<?php

namespace App\Http\Controllers\Auth;

use App\Actions\CreateGuestUserAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/auth/guest-login
 *
 * 訪問者専用のゲストユーザーを新しく作り（プリセット12件・うち3件は今日の復習）、そのままログイン状態にする。
 * 同じIPアドレスからの回数制限は、ルートの throttle:guest-login（AppServiceProvider で定義）で行う。
 */
class GuestLoginController extends Controller
{
    public function __invoke(Request $request, CreateGuestUserAction $createGuestUserAction): JsonResponse
    {
        $guest = $createGuestUserAction->execute();

        Auth::login($guest);

        // ログイン前のセッションIDを使い回されないよう、新しいIDに取り替える（セッション固定攻撃の対策）
        $request->session()->regenerate();

        return (new UserResource($guest))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
