<?php

namespace App\Http\Requests\Card;

use App\Models\Card;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/cards の検索条件（クエリ文字列）の入力チェック。
 *
 * 項目は docs/api.md（2.3）と docs/screens.md（S-03）に合わせる。
 * どの条件も省略でき、?stage= のような空の値は ConvertEmptyStringsToNull が null にするので「絞り込みなし」になる。
 */
class IndexCardRequest extends FormRequest
{
    /**
     * キーワードの最大文字数
     */
    const MAX_KEYWORD_LENGTH = 100;

    /**
     * per_page を省略したときの1ページあたりの件数
     */
    const DEFAULT_PER_PAGE = 20;

    /**
     * 1ページあたりの最大件数（一度に大量のカードを取り出されないようにする）
     */
    const MAX_PER_PAGE = 50;

    /**
     * 自分のカードしか検索しないので、ログイン済みなら誰でも送れる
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
            'q' => ['nullable', 'string', 'max:'.self::MAX_KEYWORD_LENGTH],
            'category' => ['nullable', 'string', Rule::in(Card::CATEGORIES)],
            // 存在しない ID や他人のタグの ID はエラーにせず、検索結果が0件になる
            'tag_id' => ['nullable', 'integer'],
            // 忘却曲線のステージは 0〜5 の6段階
            'stage' => ['nullable', 'integer', 'between:0,5'],
            'per_page' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            // page は paginate() が自動で読むが、文字列や0以下を弾くためにチェックだけしておく
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
