<?php

namespace App\Http\Controllers\Card;

use App\Actions\UpdateCardAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Card\SaveCardRequest;
use App\Http\Resources\CardResource;
use App\Models\Card;
use Illuminate\Support\Facades\Gate;

/**
 * PUT /api/v1/cards/{card}
 *
 * カードの内容とタグを書き換えて返す（持ち主本人だけ。他人のカードは 403）。
 */
class UpdateCardController extends Controller
{
    public function __invoke(SaveCardRequest $request, Card $card, UpdateCardAction $updateCardAction): CardResource
    {
        // 持ち主かどうかは CardPolicy の update() で判定する（他人なら 403 を返して、ここで処理が止まる）
        // ※ 入力チェック（SaveCardRequest）はこれより先に動くので、他人のカードでも入力が不正なら 422 が先に返る
        Gate::authorize('update', $card);

        // カードの項目（入力ルールにない user_id や review_stage は validated に入らないので、ここで混ざることはない）
        $cardData = $request->safe()->except('tags');

        // "tags": null が送られたときは validated() が null を返すので、空配列にそろえる
        $tagNames = $request->validated('tags') ?? [];

        $card = $updateCardAction->execute(
            user: $request->user(),
            card: $card,
            cardData: $cardData,
            tagNames: $tagNames,
        );

        return new CardResource($card);
    }
}
