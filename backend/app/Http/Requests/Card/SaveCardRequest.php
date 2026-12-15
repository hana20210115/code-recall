<?php

namespace App\Http\Requests\Card;

use App\Models\Card;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/cards（作成）と PUT /api/v1/cards/{card}（更新）で共用する入力チェック。
 *
 * 項目は docs/screens.md（S-04）、文字数は docs/database.md（cards テーブル）に合わせる。
 * 前後の空白は Laravel 標準の TrimStrings が取り除き、空欄は ConvertEmptyStringsToNull が null にする。
 */
class SaveCardRequest extends FormRequest
{
    /**
     * 使う場面・よくある罠の最大文字数（DB は TEXT。一覧のセルで読める長さに抑える）
     */
    const MAX_TEXT_LENGTH = 1000;

    /**
     * 実際のコード・行ごとの解説の最大文字数（DB は TEXT。1文字4バイトでも TEXT の上限 約64KB に収まる）
     */
    const MAX_CODE_LENGTH = 5000;

    /**
     * 1枚のカードに付けられるタグの最大数
     */
    const MAX_TAGS = 10;

    /**
     * タグ名の最大文字数（tags.name は VARCHAR(50)。POST /api/v1/tags と同じ）
     */
    const MAX_TAG_NAME_LENGTH = 50;

    /**
     * ログイン済みなら誰でも送れる。更新時に「持ち主かどうか」は Controller の Gate::authorize で確かめる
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
            'term' => ['required', 'string', 'max:120'],
            'plain_summary' => ['required', 'string', 'max:255'],
            'usage_context' => ['required', 'string', 'max:'.self::MAX_TEXT_LENGTH],
            'pitfall' => ['nullable', 'string', 'max:'.self::MAX_TEXT_LENGTH],
            // Rule::in：決められた8種類（Card::CATEGORIES）のどれかであること
            'category' => ['required', 'string', Rule::in(Card::CATEGORIES)],
            'code_example' => ['nullable', 'string', 'max:'.self::MAX_CODE_LENGTH],
            'code_explanation' => ['nullable', 'string', 'max:'.self::MAX_CODE_LENGTH],

            // タグなしのカードも作れるよう、省略・null・空配列 [] を許可する
            'tags' => ['nullable', 'array', 'max:'.self::MAX_TAGS],
            // tags.*：配列の中身1つずつに対するルール。
            // distinct:ignore_case：MySQL は大文字小文字を区別せず同じタグ名とみなすため、["Laravel", "laravel"] も重複扱いにする
            'tags.*' => ['required', 'string', 'max:'.self::MAX_TAG_NAME_LENGTH, 'distinct:ignore_case'],
        ];
    }
}
