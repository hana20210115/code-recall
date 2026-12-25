<?php

namespace App\Http\Controllers\Review;

use App\Actions\ListTodayReviewsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Review\IndexTodayReviewRequest;
use App\Http\Resources\ReviewQuestionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/reviews/today
 *
 * ログイン中のユーザーの、復習期限が来たカードを問題の形で全件返す。
 */
class IndexTodayReviewController extends Controller
{
    public function __invoke(IndexTodayReviewRequest $request, ListTodayReviewsAction $listTodayReviewsAction): AnonymousResourceCollection
    {
        // mode が省略されたか空のときは null になるので、「用語から説明」にする
        $mode = $request->validated('mode') ?? IndexTodayReviewRequest::DEFAULT_MODE;

        $reviews = $listTodayReviewsAction->execute(
            user: $request->user(),
            mode: $mode,
        );

        return ReviewQuestionResource::collection($reviews);
    }
}
