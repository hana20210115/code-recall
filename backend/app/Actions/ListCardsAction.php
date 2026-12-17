<?php

namespace App\Actions;

use App\Models\Card;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * ログイン中のユーザーのカードを、検索条件で絞り込んでページ単位で取り出す。
 *
 * かみ砕き表の一覧（S-03）で使う。タグは with('tags') でまとめて読み込み、N+1 問題を防ぐ。
 */
class ListCardsAction
{
    /**
     * @param  User  $user  一覧を見るユーザー（このユーザーのカードだけを対象にする）
     * @param  array{q?: string|null, category?: string|null, tag_id?: int|string|null, stage?: int|string|null}  $filters  検索条件（IndexCardRequest の validated()。省略された条件は無いか null）
     * @param  int  $perPage  1ページあたりの件数
     * @return LengthAwarePaginator<int, Card>
     */
    public function execute(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        // $user->cards() から始めるので、必ず「自分のカード」(user_id = ログイン中のユーザー) に絞られる
        $query = $user->cards()->with('tags');

        // 各条件は isset() で「送られていて null でないか」を確かめる。
        // if ($filters['stage']) と書くと、stage=0 が「偽」と判定されてステージ0で絞り込めなくなるため。
        if (isset($filters['q'])) {
            // LIKE では % と _ が「何でも一致」の記号になるので、前に \ を付けてただの文字として検索する
            // （\ 自体も記号なので、最初に \\ にしておく）
            $escapedKeyword = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']);
            $pattern = '%'.$escapedKeyword.'%';

            // orWhere は必ず where(function ...) でくくる。
            // くくらないと「user_id = 1 AND term LIKE ... OR plain_summary LIKE ...」となり、他人のカードまで出てしまう。
            $query->where(function (Builder $keywordQuery) use ($pattern) {
                $keywordQuery->where('term', 'like', $pattern)
                    ->orWhere('plain_summary', 'like', $pattern)
                    ->orWhere('usage_context', 'like', $pattern);
            });
        }

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (isset($filters['tag_id'])) {
            // 指定したタグが付いているカードだけに絞る（他人のタグ ID なら、自分のカードには付いていないので0件になる）
            $query->whereHas('tags', function (Builder $tagQuery) use ($filters) {
                $tagQuery->where('tags.id', $filters['tag_id']);
            });
        }

        if (isset($filters['stage'])) {
            $query->where('review_stage', $filters['stage']);
        }

        // 新しく作ったカードが先頭に来るようにする。
        // withQueryString()：次ページなどのリンクに、今の検索条件（?q=...&category=...）を引き継ぐ
        return $query->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
