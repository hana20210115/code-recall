<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

/**
 * タグを操作してよいかを判定する。
 *
 * 「タグの持ち主本人だけ」に許可する（他人のタグは 403 にする）。
 * Controller から Gate::authorize('delete', $tag) のように呼び出す。
 * 一覧・新規作成は「自分のタグ」しか扱わないので、ここでは判定しない。
 */
class TagPolicy
{
    /**
     * タグを削除してよいか
     */
    public function delete(User $user, Tag $tag): bool
    {
        return $user->id === $tag->user_id;
    }
}
