<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/auth/register
 *
 * ユーザーを新規登録し（初期プリセット12件つき）、そのままログイン状態にする。
 */
class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, RegisterUserAction $registerUserAction): JsonResponse
    {
        $validated = $request->validated();

        $user = $registerUserAction->execute(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
        );

        Auth::login($user);

        // ログイン前のセッションIDを使い回されないよう、新しいIDに取り替える（セッション固定攻撃の対策）
        $request->session()->regenerate();

        return (new UserResource($user))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
