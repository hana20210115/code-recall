<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;
use App\Services\SpacedRepetitionService;
use Illuminate\Support\Facades\DB;

/**
 * カードを新しく作り、タグを付ける。
 *
 * カードだけ保存されてタグが付かない、という中途半端な状態を残さないよう、1つのトランザクションで行う。
 */
class CreateCardAction
{
    public function __construct(
        private SyncCardTagsAction $syncCardTagsAction,
        private SpacedRepetitionService $spacedRepetitionService,
    ) {}

    /**
     * @param  User  $user  カードを作るユーザー（持ち主になる）
     * @param  array<string, mixed>  $cardData  カードの7項目（term, plain_summary, usage_context, pitfall, category, code_example, code_explanation）
     * @param  array<int, string>  $tagNames  付けるタグ名の一覧（タグなしなら空配列）
     */
    public function execute(User $user, array $cardData, array $tagNames): Card
    {
        $card = DB::transaction(function () use ($user, $cardData, $tagNames) {
            // 忘却曲線の状態は入力では受け取らず、ここで決める。
            // ステージは0から始め、次回復習日（今から1日後）は SpacedRepetitionService で計算する
            $cardData['review_stage'] = 0;
            $cardData['next_review_at'] = $this->spacedRepetitionService->firstReviewAt(now());

            $card = $user->cards()->create($cardData);

            $this->syncCardTagsAction->execute($user, $card, $tagNames);

            return $card;
        });

        // レスポンスでタグも返せるよう、読み込んでから返す
        return $card->load('tags');
    }
}
