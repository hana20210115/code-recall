<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/ai/cards/generate の入力チェック。
 *
 * 前後の空白は Laravel 標準の TrimStrings が取り除き、空欄は ConvertEmptyStringsToNull が null にする
 * （空白だけの入力も required で 422 になる）。
 */
class GenerateCardDraftRequest extends FormRequest
{
    /**
     * 元の文章の最大文字数（長すぎる文章を送られて Gemini の利用料がかさむのを防ぐ。カードのコード欄と同じ上限）
     */
    const MAX_INPUT_TEXT_LENGTH = 5000;

    /**
     * 自分の下書きを依頼するだけなので、ログイン済みなら誰でも送れる（回数制限は Action の中で確かめる）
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
            'input_text' => ['required', 'string', 'max:'.self::MAX_INPUT_TEXT_LENGTH],
        ];
    }
}
