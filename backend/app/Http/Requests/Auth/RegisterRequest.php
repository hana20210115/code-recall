<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * POST /api/v1/auth/register の入力チェック。
 *
 * 項目と文字数は docs/screens.md（S-01）と docs/database.md（users テーブル）に合わせる。
 */
class RegisterRequest extends FormRequest
{
    /**
     * 新規登録は誰でも行えるので、常に許可する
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
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // confirmed：同じ値の password_confirmation が送られているかを確かめる（画面の「パスワード確認」欄）
            // Password::defaults()：Laravel 標準のパスワード条件（8文字以上）
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
