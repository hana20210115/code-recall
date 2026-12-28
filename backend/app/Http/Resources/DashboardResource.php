<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ダッシュボードの集計結果を API レスポンス用の JSON に整える（GET /api/v1/dashboard）。
 *
 * 中身（$this->resource）はモデルではなく、GetDashboardAction が返す配列。
 */
class DashboardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'due_count' => $this->resource['due_count'],
            'total_cards' => $this->resource['total_cards'],
            'stage_counts' => $this->resource['stage_counts'],
            // 復習履歴の一覧（GET /api/v1/reviews/logs）と同じ形で返す
            'recent_reviews' => ReviewLogResource::collection($this->resource['recent_reviews']),
            // ゲストは0以上の整数、通常ユーザーは制限がないので null
            'remaining_ai_uses' => $this->resource['remaining_ai_uses'],
        ];
    }
}
