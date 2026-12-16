<?php

namespace App\Http\Controllers\Card;

use App\Actions\ListCardsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Card\IndexCardRequest;
use App\Http\Resources\CardResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/cards
 *
 * ログイン中のユーザーのカード一覧を、検索・絞り込みしてページ単位で返す。
 */
class IndexCardController extends Controller
{
    public function __invoke(IndexCardRequest $request, ListCardsAction $listCardsAction): AnonymousResourceCollection
    {
        // per_page が省略されたときは、決められた件数（20件）にする
        $perPage = $request->validated('per_page') ?? IndexCardRequest::DEFAULT_PER_PAGE;

        $cards = $listCardsAction->execute(
            user: $request->user(),
            filters: $request->validated(),
            perPage: (int) $perPage,
        );

        // ページ分けした結果を渡すと、data・links・meta の形の JSON になる
        return CardResource::collection($cards);
    }
}
