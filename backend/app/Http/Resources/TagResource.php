<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * タグを API レスポンス用の JSON に整える。
 *
 * カードの中に入れて返すとき（CardResource の tags）と、タグ一覧（GET /api/v1/tags）の両方で使う。
 */
class TagResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            // withCount('cards') で数えたときだけ入れる（カードの中のタグには付けない）
            'cards_count' => $this->whenCounted('cards'),
        ];
    }
}
