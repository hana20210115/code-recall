<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 初期プリセットカード（database/data/preset_cards.json）を、指定したユーザーのカード・タグとして登録する。
 *
 * 新規登録・ゲスト Seeder・ゲストリセットの3箇所から共通で呼び出す。
 * 既存のカードは削除しないので、作り直す場合は呼び出し側で先に削除しておくこと。
 */
class SeedPresetCardsAction
{
    /**
     * @param  User  $user  カードを登録するユーザー
     * @param  int  $dueCount  先頭から何件を「復習期限が来ている状態」にするか（ゲスト用）
     */
    public function execute(User $user, int $dueCount = 0): void
    {
        $presetCards = $this->loadPresetCards();

        DB::transaction(function () use ($user, $dueCount, $presetCards) {
            foreach ($presetCards as $index => $presetCard) {
                // 先頭から $dueCount 件だけ期限切れ（1日前）、残りは翌日を次回復習日にする
                if ($index < $dueCount) {
                    $nextReviewAt = now()->subDay();
                } else {
                    $nextReviewAt = now()->addDay();
                }

                $card = $user->cards()->create([
                    'term' => $presetCard['term'],
                    'plain_summary' => $presetCard['plain_summary'],
                    'usage_context' => $presetCard['usage_context'],
                    'pitfall' => $presetCard['pitfall'],
                    'category' => $presetCard['category'],
                    'code_example' => $presetCard['code_example'],
                    'code_explanation' => $presetCard['code_explanation'],
                    'review_stage' => 0,
                    'next_review_at' => $nextReviewAt,
                ]);

                // 同じユーザーに同じ名前のタグがあれば再利用し、なければ作る
                $tagIds = [];
                foreach ($presetCard['tags'] as $tagName) {
                    $tag = $user->tags()->firstOrCreate(['name' => $tagName]);
                    $tagIds[] = $tag->id;
                }

                $card->tags()->attach($tagIds);
            }
        });
    }

    /**
     * プリセット JSON を読み込んで配列にする（壊れていれば例外を投げる）
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadPresetCards(): array
    {
        $json = file_get_contents(database_path('data/preset_cards.json'));

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
