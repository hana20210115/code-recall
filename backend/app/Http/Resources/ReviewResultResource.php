<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 採点結果を API レスポンス用の JSON に整える（POST /api/v1/reviews/{card}/submit）。
 *
 * 中身は SubmitReviewAction が返す ReviewLog で、更新後のカードが card に付いている。
 */
class ReviewResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ai_rating' => $this->ai_rating,
            'ai_feedback' => $this->ai_feedback,
            'stage_before' => $this->stage_before,
            'stage_after' => $this->stage_after,
            'next_review_at' => $this->card->next_review_at->toIso8601String(),
            // 回答が終わったので、正解（一言訳・使う場面・コードの解説など）もここで見せる
            'card' => new CardResource($this->card),
        ];
    }
}
