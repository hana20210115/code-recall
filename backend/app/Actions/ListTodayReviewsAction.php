<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;
use App\Services\GeminiClient;
use Illuminate\Support\Arr;

/**
 * ログイン中のユーザーの「今日の復習」（期限が来たカード）を取り出し、1枚ごとに出題モードを決める。
 */
class ListTodayReviewsAction
{
    /**
     * 「ランダム」の指定。出題を頼むときだけの値で、カードごとに残り2つのモードのどちらかへ決め直す
     * （review_logs.question_mode には保存しない）
     */
    const MODE_RANDOM = 'random';

    /**
     * @param  User  $user  復習するユーザー（このユーザーのカードだけを対象にする）
     * @param  string  $mode  選ばれたモード（term_to_explain / code_to_explain / random。値のチェックは FormRequest で行う）
     * @return array<int, array{card: Card, question_mode: string}> 期限の古い順
     */
    public function execute(User $user, string $mode): array
    {
        // 期限が同じ時刻のカード（プリセットなど）でも順番が毎回変わらないよう、最後に id でも並べる
        $cards = $user->cards()
            ->due()
            ->orderBy('next_review_at')
            ->orderBy('id')
            ->get();

        $reviews = [];
        foreach ($cards as $card) {
            // $card->question_mode に入れると、cards に無い列として save() で SQL エラーになるため、配列で並べて返す
            $reviews[] = [
                'card' => $card,
                'question_mode' => $this->decideQuestionMode($card, $mode),
            ];
        }

        return $reviews;
    }

    /**
     * カード1枚の出題モード（term_to_explain か code_to_explain）を決める
     */
    private function decideQuestionMode(Card $card, string $mode): string
    {
        // コードがないカードはコード読解で出題できないので、どのモードを選んでも「用語から説明」にする
        if (! $card->hasCodeExample()) {
            return GeminiClient::MODE_TERM_TO_EXPLAIN;
        }

        if ($mode === self::MODE_RANDOM) {
            return Arr::random([GeminiClient::MODE_TERM_TO_EXPLAIN, GeminiClient::MODE_CODE_TO_EXPLAIN]);
        }

        return $mode;
    }
}
