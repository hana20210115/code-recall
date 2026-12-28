<?php

namespace App\Actions;

use App\Models\ReviewLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * ログイン中のユーザーの復習履歴を、新しい順にページ単位で取り出す。
 */
class ListReviewLogsAction
{
    /**
     * @param  User  $user  履歴を見るユーザー（このユーザーの履歴だけを対象にする）
     * @param  int  $perPage  1ページあたりの件数
     * @return LengthAwarePaginator<int, ReviewLog>
     */
    public function execute(User $user, int $perPage): LengthAwarePaginator
    {
        // カードは画面に出す用語だけ分かればよいので、id と term だけをまとめて読み込む（N+1 問題も防ぐ）。
        // id は履歴とカードを結び付けるのに必要なので、省略できない
        return $user->reviewLogs()
            ->with('card:id,term')
            ->orderByDesc('reviewed_at')
            // 復習した日時が同じ履歴でも、ページをまたいで順番が変わらないようにする
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
