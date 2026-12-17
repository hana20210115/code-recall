<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * 忘却曲線（固定5ステップ）で、次のステージと次回復習日を計算する。
 *
 * ルールの正本は docs/requirements.md §3.5 の表。DB には触らず、計算だけを行う。
 */
class SpacedRepetitionService
{
    /**
     * AI採点の3段階評価（完璧／微妙／忘れた）
     */
    const RATING_PERFECT = 'perfect';

    const RATING_PARTIAL = 'partial';

    const RATING_FORGOT = 'forgot';

    /**
     * いちばん上のステージ（定着済）
     */
    const MAX_STAGE = 5;

    /**
     * 新しく作ったカードの、次回復習までの日数
     */
    const FIRST_REVIEW_INTERVAL_DAYS = 1;

    /**
     * perfect のときの次回復習までの日数（キーは「採点前の今のステージ」。§3.5 の表の行の順）
     */
    const PERFECT_INTERVAL_DAYS = [
        0 => 3,
        1 => 7,
        2 => 14,
        3 => 30,
        4 => 30,
        5 => 30,
    ];

    /**
     * partial のときの次回復習までの日数（キーは「採点前の今のステージ」）
     * Stage 5 だけは +14日に縮める（定着済でもあやふやなら、少し早めに出し直す）
     */
    const PARTIAL_INTERVAL_DAYS = [
        0 => 1,
        1 => 3,
        2 => 7,
        3 => 14,
        4 => 30,
        5 => 14,
    ];

    /**
     * forgot のときの次回復習までの日数（どのステージからでも Stage 0 に戻す）
     */
    const FORGOT_INTERVAL_DAYS = 1;

    /**
     * 新しく作ったカードの次回復習日（作った時刻の1日後）を返す。
     *
     * @param  CarbonInterface  $createdAt  カードを作った時刻
     */
    public function firstReviewAt(CarbonInterface $createdAt): CarbonImmutable
    {
        // 呼び出し元の時刻を書き換えないよう、複製（Immutable）にしてから日数を足す
        return $createdAt->toImmutable()->addDays(self::FIRST_REVIEW_INTERVAL_DAYS);
    }

    /**
     * 採点結果から、次のステージと次回復習日を計算する。
     *
     * @param  int  $currentStage  採点前の今のステージ（0〜5）
     * @param  string  $rating  AI採点の評価（perfect / partial / forgot）
     * @param  CarbonInterface  $reviewedAt  復習した時刻（ここから日数を数える）
     * @return array{stage: int, next_review_at: CarbonImmutable}
     *
     * @throws InvalidArgumentException ステージが0〜5の外、または評価が3種類のどれでもないとき
     */
    public function calculateNext(int $currentStage, string $rating, CarbonInterface $reviewedAt): array
    {
        if ($currentStage < 0 || $currentStage > self::MAX_STAGE) {
            throw new InvalidArgumentException("ステージは0〜5で指定してください（受け取った値：{$currentStage}）");
        }

        if ($rating === self::RATING_PERFECT) {
            // 1つ上のステージへ。ただし Stage 5 より上はないので 5 のまま
            $nextStage = min($currentStage + 1, self::MAX_STAGE);
            $intervalDays = self::PERFECT_INTERVAL_DAYS[$currentStage];
        } elseif ($rating === self::RATING_PARTIAL) {
            $nextStage = $currentStage;
            $intervalDays = self::PARTIAL_INTERVAL_DAYS[$currentStage];
        } elseif ($rating === self::RATING_FORGOT) {
            $nextStage = 0;
            $intervalDays = self::FORGOT_INTERVAL_DAYS;
        } else {
            throw new InvalidArgumentException("評価は perfect / partial / forgot のどれかで指定してください（受け取った値：{$rating}）");
        }

        return [
            'stage' => $nextStage,
            // 呼び出し元の時刻を書き換えないよう、複製（Immutable）にしてから日数を足す
            'next_review_at' => $reviewedAt->toImmutable()->addDays($intervalDays),
        ];
    }
}
