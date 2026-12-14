<?php

namespace App\Http\Controllers\Guest;

use App\Actions\ResetGuestDataAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/v1/guest/reset
 *
 * ログイン中のゲスト自身のデータを初期状態へ戻す（ゲスト専用。通常ユーザーは 403）。
 */
class ResetGuestDataController extends Controller
{
    /**
     * 通常ユーザーが呼んだときのメッセージ
     */
    const NOT_GUEST_MESSAGE = 'デモデータの初期化は、ゲストユーザーのみ利用できます。';

    public function __invoke(Request $request, ResetGuestDataAction $resetGuestDataAction): Response
    {
        $user = $request->user();

        // 通常ユーザーのカードを消してしまわないよう、ゲスト以外はここで止める
        abort_unless($user->is_guest, Response::HTTP_FORBIDDEN, self::NOT_GUEST_MESSAGE);

        $resetGuestDataAction->execute($user);

        // 返す中身はないので、204 No Content を返す（画面側はキャッシュを取り直して最新を表示する）
        return response()->noContent();
    }
}
