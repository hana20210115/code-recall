<?php

namespace App\Http\Controllers\Review;

use App\Actions\SubmitReviewAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Review\SubmitReviewRequest;
use App\Http\Resources\ReviewResultResource;
use App\Models\Card;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/reviews/{card}/submit
 *
 * 記述回答を AI で採点し、結果と正解を返す（持ち主本人だけ。他人のカードは 403）。
 * 期限前・コードなし（422）、ゲストの回数超過（429）、採点の失敗（503）は Action の中で判定する。
 */
class SubmitReviewController extends Controller
{
    public function __invoke(SubmitReviewRequest $request, Card $card, SubmitReviewAction $submitReviewAction): JsonResponse
    {
        // 持ち主かどうかは CardPolicy の review() で判定する（他人なら 403 を返して、ここで処理が止まる）
        Gate::authorize('review', $card);

        $reviewLog = $submitReviewAction->execute(
            user: $request->user(),
            card: $card,
            questionMode: $request->validated('question_mode'),
            userAnswer: $request->validated('user_answer'),
        );

        // 作ったばかりの ReviewLog を渡すと Laravel が自動で 201 にするが、
        // この API は「採点結果を返す」ものなので 200 を明示する
        return (new ReviewResultResource($reviewLog))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }
}
