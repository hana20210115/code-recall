<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/auth/login
 *
 * メールアドレスとパスワードでログインする。
 */
class LoginController extends Controller
{
    /**
     * ログイン失敗時のメッセージ。
     * 「メールアドレスが未登録」と「パスワード違い」を区別しないことで、登録済みのメールアドレスを他人に知られないようにする。
     */
    const FAILED_MESSAGE = 'メールアドレスまたはパスワードが正しくありません。';

    public function __invoke(LoginRequest $request): UserResource
    {
        $credentials = $request->validated();

        $succeeded = Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ]);

        if (! $succeeded) {
            // 画面のフォーム上部に出せるよう、422（email 項目のエラー）として返す
            throw ValidationException::withMessages([
                'email' => self::FAILED_MESSAGE,
            ]);
        }

        // ログイン前のセッションIDを使い回されないよう、新しいIDに取り替える（セッション固定攻撃の対策）
        $request->session()->regenerate();

        return new UserResource($request->user());
    }
}
