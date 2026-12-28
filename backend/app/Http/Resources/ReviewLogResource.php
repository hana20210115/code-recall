<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 復習履歴1件を API レスポンス用の JSON に整える（GET /api/v1/reviews/logs）。
 *
 * $this->card を使うので、呼び出し元で必ず with('card:id,term') を付けておくこと（付け忘れると N+1 問題になる）。
 */
class ReviewLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'question_mode' => $this->question_mode,
            'user_answer' => $this->user_answer,
            'ai_rating' => $this->ai_rating,
            'ai_feedback' => $this->ai_feedback,
            'stage_before' => $this->stage_before,
            'stage_after' => $this->stage_after,
            'reviewed_at' => $this->reviewed_at->toIso8601String(),
            // カードを消すと履歴も一緒に消えるので、card が空になることはない
            'card' => [
                'id' => $this->card->id,
                'term' => $this->card->term,
            ],
        ];
    }
}
