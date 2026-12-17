<?php

namespace App\Http\Controllers\Tag;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * DELETE /api/v1/tags/{tag}
 *
 * タグを1つ削除する（持ち主本人だけ。他人のタグは 403）。
 */
class DeleteTagController extends Controller
{
    public function __invoke(Tag $tag): Response
    {
        // 持ち主かどうかは TagPolicy の delete() で判定する（他人なら 403 を返して、ここで処理が止まる）
        Gate::authorize('delete', $tag);

        // カードとの紐付け（card_tag）は、外部キーの CASCADE でデータベースが同時に消す。
        // カードそのものは消えずに残る。書き込みは DELETE 1回だけなのでトランザクションは不要。
        $tag->delete();

        // 返す中身はないので、204 No Content を返す（画面側はタグ一覧とカード一覧のキャッシュを取り直す）
        return response()->noContent();
    }
}
