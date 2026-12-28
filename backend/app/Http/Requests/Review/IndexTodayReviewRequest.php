<?php

namespace App\Http\Requests\Review;

use App\Actions\ListTodayReviewsAction;
use App\Services\GeminiClient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/reviews/today のクエリ文字列（出題モード）の入力チェック。
 *
 * mode は省略でき、?mode= のような空の値は ConvertEmptyStringsToNull が null にするので、省略と同じ扱いになる。
 */
class IndexTodayReviewRequest extends FormRequest
{
    /**
     * mode を省略したときの出題モード（コードがないカードも含め、どのカードでも出題できるため）
     */
    const DEFAULT_MODE = GeminiClient::MODE_TERM_TO_EXPLAIN;

    /**
     * 自分のカードしか取り出さないので、ログイン済みなら誰でも送れる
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
            'mode' => ['nullable', 'string', Rule::in([
                GeminiClient::MODE_TERM_TO_EXPLAIN,
                GeminiClient::MODE_CODE_TO_EXPLAIN,
                ListTodayReviewsAction::MODE_RANDOM,
            ])],
        ];
    }
}
