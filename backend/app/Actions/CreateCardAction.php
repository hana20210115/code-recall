<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * カードを新しく作り、タグを付ける。
 *
 * カードだけ保存されてタグが付かない、という中途半端な状態を残さないよう、1つのトランザクションで行う。
 */
class CreateCardAction
{
    /**
     * 新規作成したカードの、次回復習までの日数（docs/requirements.md §3.5 の「新規作成時：次回 +1日後」）
     * TODO: PR #4 で SpacedRepetitionService の計算に置き換える
     */
    const FIRST_REVIEW_INTERVAL_DAYS = 1;

    public function __construct(
        private SyncCardTagsAction $syncCardTagsAction,
    ) {}

    /**
     * @param  User  $user  カードを作るユーザー（持ち主になる）
     * @param  array<string, mixed>  $cardData  カードの7項目（term, plain_summary, usage_context, pitfall, category, code_example, code_explanation）
     * @param  array<int, string>  $tagNames  付けるタグ名の一覧（タグなしなら空配列）
     */
    public function execute(User $user, array $cardData, array $tagNames): Card
    {
        $card = DB::transaction(function () use ($user, $cardData, $tagNames) {
            // 忘却曲線の状態は入力では受け取らず、ここで「ステージ0・次回は1日後」に決める
            $cardData['review_stage'] = 0;
            $cardData['next_review_at'] = now()->addDays(self::FIRST_REVIEW_INTERVAL_DAYS);

            $card = $user->cards()->create($cardData);

            $this->syncCardTagsAction->execute($user, $card, $tagNames);

            return $card;
        });

        // レスポンスでタグも返せるよう、読み込んでから返す
        return $card->load('tags');
    }
}
