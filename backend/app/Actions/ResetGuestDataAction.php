<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ゲスト自身のカード・タグ・復習履歴を、ゲストログイン直後の状態（プリセット12件・うち3件が今日の復習）へ戻す。
 *
 * AI利用記録（ai_usage_logs）は消さない。消すと、初期化をくり返して「1日3回」の制限をすり抜けられてしまうため。
 */
class ResetGuestDataAction
{
    public function __construct(
        private SeedPresetCardsAction $seedPresetCardsAction
    ) {}

    /**
     * @param  User  $guest  初期化するゲストユーザー（ゲストかどうかは呼び出し元で確認済みであること）
     */
    public function execute(User $guest): void
    {
        DB::transaction(function () use ($guest) {
            $guest->reviewLogs()->delete();

            // カード・タグを消すと、両者をつなぐ card_tag の行も外部キーの CASCADE で一緒に消える
            $guest->cards()->delete();
            $guest->tags()->delete();

            // ゲストログイン直後と同じ件数を「今日の復習」にするため、CreateGuestUserAction と同じ定数を使う
            $this->seedPresetCardsAction->execute($guest, dueCount: CreateGuestUserAction::DUE_COUNT);
        });
    }
}
