<?php

namespace App\Http\Controllers\Ai;

use App\Actions\StartCardDraftGenerationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\GenerateCardDraftRequest;
use App\Http\Resources\AiGenerationJobResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/ai/cards/generate
 *
 * AI 下書き生成を受け付け、Gemini の完了を待たずに 202 とジョブ ID を返す。
 * ゲストの回数上限を超えていれば、Action の中で 429 になる。
 */
class GenerateCardDraftController extends Controller
{
    public function __invoke(GenerateCardDraftRequest $request, StartCardDraftGenerationAction $startCardDraftGenerationAction): JsonResponse
    {
        $record = $startCardDraftGenerationAction->execute(
            user: $request->user(),
            inputText: $request->validated('input_text'),
        );

        // 202 Accepted：「受け付けたが、処理はまだ終わっていない」ことを表す
        return (new AiGenerationJobResource($record))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }
}
