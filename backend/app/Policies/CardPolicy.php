<?php

namespace App\Policies;

use App\Models\Card;
use App\Models\User;

/**
 * カードを操作してよいかを判定する。
 *
 * どの操作も「カードの持ち主本人だけ」に許可する（他人のカードは 403 にする）。
 * Controller から Gate::authorize('view', $card) のように呼び出す。
 * 一覧・新規作成は「自分のカード」しか扱わないので、ここでは判定しない。
 */
class CardPolicy
{
    /**
     * カードの詳細を見てよいか
     */
    public function view(User $user, Card $card): bool
    {
        return $user->id === $card->user_id;
    }

    /**
     * カードを更新してよいか
     */
    public function update(User $user, Card $card): bool
    {
        return $user->id === $card->user_id;
    }

    /**
     * カードを削除してよいか
     */
    public function delete(User $user, Card $card): bool
    {
        return $user->id === $card->user_id;
    }

    /**
     * カードの復習に回答してよいか
     */
    public function review(User $user, Card $card): bool
    {
        return $user->id === $card->user_id;
    }
}
