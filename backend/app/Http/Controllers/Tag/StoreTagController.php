<?php

namespace App\Http\Controllers\Tag;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tag\StoreTagRequest;
use App\Http\Resources\TagResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/tags
 *
 * ログイン中のユーザーのタグを新しく作って返す。
 */
class StoreTagController extends Controller
{
    public function __invoke(StoreTagRequest $request): JsonResponse
    {
        // $request->user()->tags() から作るので、user_id にはログイン中のユーザーが自動で入る
        $tag = $request->user()->tags()->create([
            'name' => $request->validated('name'),
        ]);

        // 一覧（GET /tags）とレスポンスの形をそろえるため、カード数（作ったばかりなので 0）も数えて返す
        $tag->loadCount('cards');

        return (new TagResource($tag))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
