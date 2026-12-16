<?php

namespace App\Http\Controllers\Card;

use App\Actions\CreateCardAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Card\SaveCardRequest;
use App\Http\Resources\CardResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/cards
 *
 * ログイン中のユーザーのカードを新しく作り、タグを付けて返す。
 */
class StoreCardController extends Controller
{
    public function __invoke(SaveCardRequest $request, CreateCardAction $createCardAction): JsonResponse
    {
        // カードの7項目（入力ルールにない user_id や review_stage は validated に入らないので、ここで混ざることはない）
        $cardData = $request->safe()->except('tags');

        // "tags": null が送られたときは validated() が null を返すので、空配列にそろえる
        $tagNames = $request->validated('tags') ?? [];

        $card = $createCardAction->execute(
            user: $request->user(),
            cardData: $cardData,
            tagNames: $tagNames,
        );

        return (new CardResource($card))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
