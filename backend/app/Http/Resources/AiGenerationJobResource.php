<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AI 下書き生成ジョブの記録を API レスポンス用の JSON に整える（docs/api.md 3.9・3.10）。
 *
 * 受付（POST /api/v1/ai/cards/generate）とポーリング（GET /api/v1/ai/cards/jobs/{jobId}）で同じ形を返す。
 * 入力した文章（input_text）と持ち主の user_id は画面で使わないので返さない。
 */
class AiGenerationJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'job_id' => $this->id,
            // pending / processing / completed / failed
            'status' => $this->status,
            // completed のときだけ下書き（8項目）が入る。それ以外は null
            'draft' => $this->result_payload,
            // failed のときだけユーザー向けのメッセージが入る。それ以外は null
            'error_message' => $this->error_message,
        ];
    }
}
