<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/reviews/logs のクエリ文字列（ページ分けの条件）の入力チェック。
 *
 * どちらも省略でき、?per_page= のような空の値は ConvertEmptyStringsToNull が null にするので、省略と同じ扱いになる。
 */
class IndexReviewLogRequest extends FormRequest
{
    /**
     * per_page を省略したときの1ページあたりの件数
     */
    const DEFAULT_PER_PAGE = 20;

    /**
     * 1ページあたりの最大件数（一度に大量の履歴を取り出されないようにする）
     */
    const MAX_PER_PAGE = 50;

    /**
     * 自分の履歴しか取り出さないので、ログイン済みなら誰でも送れる
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            // page は paginate() が自動で読むが、文字列や0以下を弾くためにチェックだけしておく
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
