<?php

namespace App\Services;

use App\Models\Card;
use InvalidArgumentException;
use RuntimeException;

/**
 * Gemini API とやりとりするクライアントの「約束」（どんなメソッドがあるか）だけを決める。
 *
 * 本物の実装は GeminiClient（ステップ6・7）。テストではこのインターフェースを偽物（モック）に差し替え、
 * 実際の Gemini API へ通信しないようにする（CLAUDE.md §4）。
 */
interface GeminiClientInterface
{
    /**
     * ユーザーが貼ったドキュメントやエラー文から、カードの下書きを作る（PR #5 の GenerateCardDraftJob から呼ぶ）。
     *
     * @param  string  $inputText  ユーザーが入力した元の文章（ドキュメントの抜粋・エラー文・調べたい用語など）
     * @return array{
     *     term: string,
     *     plain_summary: string,
     *     usage_context: string,
     *     pitfall: string|null,
     *     category: string,
     *     code_example: string|null,
     *     code_explanation: string|null,
     *     suggested_tags: array<int, string>
     * } docs/api.md 3.10 の draft と同じ形。category は laravel / php / react / typescript / sql / git / design / other のどれか
     *
     * @throws RuntimeException API キーが未設定・通信の失敗・返ってきた JSON の形がおかしいとき
     */
    public function generateCardDraft(string $inputText): array;

    /**
     * カードの正解データと照らし合わせて、ユーザーの記述回答を採点する（PR #6 の採点 API から呼ぶ）。
     *
     * @param  Card  $card  出題したカード（用語・一言訳・使う場面・コードなどを正解データとして使う）
     * @param  string  $questionMode  出題モード（term_to_explain：用語から説明 / code_to_explain：コード読解）
     * @param  string  $userAnswer  ユーザーが記述した回答
     * @return array{
     *     ai_rating: string,
     *     ai_feedback: string
     * } ai_rating は perfect / partial / forgot のどれか（SpacedRepetitionService::RATING_* と同じ値）
     *
     * @throws InvalidArgumentException 出題モードが2種類以外、またはコードがないカードを code_to_explain で採点しようとしたとき（通信はしない）
     * @throws RuntimeException API キーが未設定・通信の失敗・返ってきた JSON の形がおかしいとき
     */
    public function gradeAnswer(Card $card, string $questionMode, string $userAnswer): array;
}
