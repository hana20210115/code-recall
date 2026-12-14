<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * POST /api/v1/auth/logout
 *
 * ログアウトし、セッションを破棄する（未ログインはルートの auth:sanctum で 401 になる）。
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // auth:sanctum の「sanctum」ガードにはログアウト機能がないため、
        // 実際にセッションでログインを管理している「web」ガードを指定してログアウトする
        Auth::guard('web')->logout();

        // セッションの中身を捨てて、新しいセッションIDに取り替える
        $request->session()->invalidate();

        // 古い CSRF トークンを使い回されないよう、新しいトークンを作り直す
        $request->session()->regenerateToken();

        // 返す中身はないので、204 No Content を返す
        return response()->noContent();
    }
}
