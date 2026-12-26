<?php

namespace App\Http\Requests\Review;

use App\Services\GeminiClient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/reviews/{card}/submit の入力チェック。
 *
 * 前後の空白は Laravel 標準の TrimStrings が取り除き、空欄は ConvertEmptyStringsToNull が null にする
 * （空白だけの回答も required で 422 になる）。
 */
class SubmitReviewRequest extends FormRequest
{
    /**
     * 回答の最大文字数（長すぎる文章を送られて Gemini の利用料がかさむのを防ぐ）
     */
    const MAX_USER_ANSWER_LENGTH = 2000;

    /**
     * カードの持ち主かどうかは Controller の Gate::authorize で確かめる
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
            // random は出題を頼むときだけの値。回答では、実際に出題されたモードを送る
            'question_mode' => ['required', 'string', Rule::in([
                GeminiClient::MODE_TERM_TO_EXPLAIN,
                GeminiClient::MODE_CODE_TO_EXPLAIN,
            ])],
            'user_answer' => ['required', 'string', 'max:'.self::MAX_USER_ANSWER_LENGTH],
        ];
    }
}
