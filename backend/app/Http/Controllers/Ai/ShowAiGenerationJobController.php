<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Http\Resources\AiGenerationJobResource;
use App\Models\AiGenerationJob;
use Illuminate\Support\Facades\Gate;

/**
 * GET /api/v1/ai/cards/jobs/{jobId}
 *
 * AI 下書き生成ジョブの状態を返す（画面が完了を待つためのポーリング用。依頼した本人だけ。他人のジョブは 403）。
 * 記録を読むだけなので、AI の利用回数は数えない。
 */
class ShowAiGenerationJobController extends Controller
{
    public function __invoke(AiGenerationJob $aiGenerationJob): AiGenerationJobResource
    {
        // 依頼した本人かどうかは AiGenerationJobPolicy の view() で判定する（他人なら 403 を返して、ここで処理が止まる）
        Gate::authorize('view', $aiGenerationJob);

        return new AiGenerationJobResource($aiGenerationJob);
    }
}
