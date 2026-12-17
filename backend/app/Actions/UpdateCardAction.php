<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * カードの内容を書き換え、タグを付け直す。
 *
 * 内容だけ変わってタグが古いまま、という中途半端な状態を残さないよう、1つのトランザクションで行う。
 * 忘却曲線の状態（review_stage・next_review_at・last_reviewed_at）は、ここでは変えない（変えるのは復習APIだけ）。
 */
class UpdateCardAction
{
    /**
     * 入力が省略されてもよい項目。
     * PUT は「全体の置き換え」として扱うため、送られなかった項目は null（空）にする。
     * （tags も省略されたら空配列＝すべて外す、なのでそれと動きをそろえる）
     */
    const OPTIONAL_FIELDS = ['pitfall', 'code_example', 'code_explanation'];

    public function __construct(
        private SyncCardTagsAction $syncCardTagsAction,
    ) {}

    /**
     * @param  User  $user  カードの持ち主（Controller の Gate::authorize で本人だと確認済み）
     * @param  Card  $card  書き換えるカード
     * @param  array<string, mixed>  $cardData  カードの項目（term, plain_summary, usage_context, pitfall, category, code_example, code_explanation）
     * @param  array<int, string>  $tagNames  付けるタグ名の一覧（空配列ならタグをすべて外す）
     */
    public function execute(User $user, Card $card, array $cardData, array $tagNames): Card
    {
        foreach (self::OPTIONAL_FIELDS as $field) {
            if (! array_key_exists($field, $cardData)) {
                $cardData[$field] = null;
            }
        }

        DB::transaction(function () use ($user, $card, $cardData, $tagNames) {
            $card->update($cardData);

            $this->syncCardTagsAction->execute($user, $card, $tagNames);
        });

        // レスポンスで新しいタグを返せるよう、読み込み直してから返す
        return $card->load('tags');
    }
}
