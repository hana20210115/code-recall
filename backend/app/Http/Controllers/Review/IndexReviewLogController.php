<?php

namespace App\Http\Controllers\Review;

use App\Actions\ListReviewLogsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Review\IndexReviewLogRequest;
use App\Http\Resources\ReviewLogResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/reviews/logs
 *
 * ログイン中のユーザーの復習履歴を、新しい順にページ単位で返す。
 */
class IndexReviewLogController extends Controller
{
    public function __invoke(IndexReviewLogRequest $request, ListReviewLogsAction $listReviewLogsAction): AnonymousResourceCollection
    {
        // per_page が省略されたときは、決められた件数（20件）にする
        $perPage = $request->validated('per_page') ?? IndexReviewLogRequest::DEFAULT_PER_PAGE;

        $reviewLogs = $listReviewLogsAction->execute(
            user: $request->user(),
            perPage: (int) $perPage,
        );

        // ページ分けした結果を渡すと、data・links・meta の形の JSON になる
        return ReviewLogResource::collection($reviewLogs);
    }
}
