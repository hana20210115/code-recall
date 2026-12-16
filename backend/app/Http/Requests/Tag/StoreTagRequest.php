<?php

namespace App\Http\Requests\Tag;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/tags の入力チェック。
 *
 * タグ名は docs/database.md（tags テーブル）に合わせ、同じユーザーの中で重複させない。
 * 前後の空白は Laravel 標準の TrimStrings が取り除き、空欄は ConvertEmptyStringsToNull が null にする。
 */
class StoreTagRequest extends FormRequest
{
    /**
     * タグ名の最大文字数（tags.name は VARCHAR(50)。カード作成・更新時の tags.* と同じ）
     */
    const MAX_NAME_LENGTH = 50;

    /**
     * 自分のタグを作るだけなので、ログイン済みなら誰でも送れる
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
            'name' => [
                'required',
                'string',
                'max:'.self::MAX_NAME_LENGTH,
                // tags テーブルの name が、このユーザーのタグの中にまだないこと（他人のタグとは重なってもよい）。
                // MySQL は大文字小文字を区別しないので、Laravel があれば laravel も重複になる
                Rule::unique('tags', 'name')->where('user_id', $this->user()->id),
            ],
        ];
    }
}
