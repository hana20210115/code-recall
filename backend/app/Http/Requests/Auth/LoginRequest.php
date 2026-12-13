<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/auth/login の入力チェック。
 *
 * ここでは「形として正しいか」だけを確かめる。
 * メールアドレスとパスワードの組み合わせが正しいかは LoginController で確かめる。
 */
class LoginRequest extends FormRequest
{
    /**
     * ログインは誰でも試せるので、常に許可する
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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
