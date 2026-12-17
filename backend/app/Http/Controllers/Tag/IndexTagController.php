<?php

namespace App\Http\Controllers\Tag;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/tags
 *
 * ログイン中のユーザーのタグを、紐付いているカードの数（cards_count）と一緒に名前順で返す。
 * タグの数は多くならない想定なので、ページ分けせずに全件を返す。
 */
class IndexTagController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        // withCount('cards')：タグごとのカード数を、サブクエリでまとめて数える（タグごとに SQL が増えない）
        $tags = $request->user()->tags()
            ->withCount('cards')
            ->orderBy('name')
            ->get();

        return TagResource::collection($tags);
    }
}
