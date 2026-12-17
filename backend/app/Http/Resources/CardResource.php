<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * カードを API レスポンス用の JSON に整える。
 *
 * 一覧（GET /api/v1/cards）と詳細・作成・更新で同じ形を返す。
 * 一覧でもコード本体（code_example）を返すが、表に出さないのはフロント側で行う。
 * 持ち主の user_id は画面で使わないので返さない。
 */
class CardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            // 一覧に表示する4列
            'term' => $this->term,
            'plain_summary' => $this->plain_summary,
            'usage_context' => $this->usage_context,
            'pitfall' => $this->pitfall,

            // 詳細ドロワーで表示する項目
            'category' => $this->category,
            'code_example' => $this->code_example,
            'code_explanation' => $this->code_explanation,

            // 忘却曲線の状態（日時は ISO 8601 形式の文字列。まだ復習していなければ null）
            'review_stage' => $this->review_stage,
            'next_review_at' => $this->next_review_at?->toIso8601String(),
            'last_reviewed_at' => $this->last_reviewed_at?->toIso8601String(),

            // with('tags') や load('tags') で読み込んだときだけ入れる（読み込み忘れで N+1 が起きるのを防ぐ）
            'tags' => TagResource::collection($this->whenLoaded('tags')),

            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
