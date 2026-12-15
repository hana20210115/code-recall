<?php

namespace App\Http\Controllers\Card;

use App\Http\Controllers\Controller;
use App\Models\Card;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * DELETE /api/v1/cards/{card}
 *
 * カードを1件削除する（持ち主本人だけ。他人のカードは 403）。
 */
class DeleteCardController extends Controller
{
    public function __invoke(Card $card): Response
    {
        // 持ち主かどうかは CardPolicy の delete() で判定する（他人なら 403 を返して、ここで処理が止まる）
        Gate::authorize('delete', $card);

        // タグとの紐付け（card_tag）と復習履歴（review_logs）は、外部キーの CASCADE でデータベースが同時に消す。
        // タグそのものは消えずに残る。書き込みは DELETE 1回だけなのでトランザクションは不要。
        $card->delete();

        // 返す中身はないので、204 No Content を返す（画面側はキャッシュを取り直して最新を表示する）
        return response()->noContent();
    }
}
