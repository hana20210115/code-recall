<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;

/**
 * カードに付いているタグを、受け取ったタグ名の一覧と同じ状態にそろえる。
 *
 * カードの作成（CreateCardAction）と更新（UpdateCardAction）の2箇所から呼び出す。
 * 中でトランザクションを張らないので、必ず呼び出し側の DB::transaction() の中で呼ぶこと。
 */
class SyncCardTagsAction
{
    /**
     * @param  User  $user  カードの持ち主（タグもこのユーザーのものだけを使う・作る）
     * @param  Card  $card  タグを付けるカード
     * @param  array<int, string>  $tagNames  付けたいタグ名の一覧（空配列ならタグをすべて外す）
     */
    public function execute(User $user, Card $card, array $tagNames): void
    {
        // 同じユーザーに同じ名前のタグがあれば再利用し、なければ作る
        $tagIds = [];
        foreach ($tagNames as $tagName) {
            $tag = $user->tags()->firstOrCreate(['name' => $tagName]);
            $tagIds[] = $tag->id;
        }

        // 全角・半角の違いなどで同じタグが2回見つかることがあるため、ID の重複を取り除く
        // （重複したまま sync すると、中間テーブルに同じ行を2回入れようとしてエラーになる）
        $tagIds = array_unique($tagIds);

        // 一覧にないタグは外し、新しいタグは付ける
        $card->tags()->sync($tagIds);
    }
}
