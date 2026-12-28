<?php

namespace App\Http\Resources;

use App\Services\GeminiClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 今日の復習の問題1問を API レスポンス用の JSON に整える（GET /api/v1/reviews/today）。
 *
 * 中身（$this->resource）は Card モデルではなく、ListTodayReviewsAction が返す
 * ['card' => Card, 'question_mode' => '...'] の配列。
 * 正解（一言訳・使う場面など）は採点のあとに見せるので、ここでは返さない。
 */
class ReviewQuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = $this->resource['card'];
        $questionMode = $this->resource['question_mode'];

        // 問題として見せるほうだけに値を入れ、もう一方は null のまま返す（項目の数はいつも同じにする）
        $term = null;
        $codeExample = null;
        if ($questionMode === GeminiClient::MODE_CODE_TO_EXPLAIN) {
            $codeExample = $card->code_example;
        } else {
            $term = $card->term;
        }

        return [
            // カードの ID（回答の送信先 /reviews/{card}/submit に使う）
            'id' => $card->id,
            'question_mode' => $questionMode,
            'category' => $card->category,
            'review_stage' => $card->review_stage,
            'term' => $term,
            'code_example' => $codeExample,
        ];
    }
}
