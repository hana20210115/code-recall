<?php

namespace App\Http\Controllers\Card;

use App\Http\Controllers\Controller;
use App\Http\Resources\CardResource;
use App\Models\Card;
use Illuminate\Support\Facades\Gate;

/**
 * GET /api/v1/cards/{card}
 *
 * カード1件の詳細を、付いているタグと一緒に返す（持ち主本人だけ。他人のカードは 403）。
 */
class ShowCardController extends Controller
{
    public function __invoke(Card $card): CardResource
    {
        // 持ち主かどうかは CardPolicy の view() で判定する（他人なら 403 を返して、ここで処理が止まる）
        Gate::authorize('view', $card);

        // タグを読み込んでから返す（CardResource は読み込み済みのときだけ tags を入れるため）
        $card->load('tags');

        return new CardResource($card);
    }
}
