<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 新規登録したユーザーを作成し、初期プリセット12件を投入する。
 *
 * ユーザー作成とプリセット投入を1つのトランザクションで行い、
 * 途中で失敗したら「カードのないユーザー」が残らないようにする。
 */
class RegisterUserAction
{
    public function __construct(
        private SeedPresetCardsAction $seedPresetCardsAction
    ) {}

    /**
     * @param  string  $name  表示名
     * @param  string  $email  メールアドレス
     * @param  string  $password  入力されたままのパスワード（保存時に User モデルが自動でハッシュ化する）
     */
    public function execute(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                // DB のデフォルト値（false）は作成直後のモデルには入らないため、返却する JSON 用に明示する
                'is_guest' => false,
            ]);

            // 通常ユーザーは「今日の復習」を0件で始める（全件の次回復習日を翌日にする）
            $this->seedPresetCardsAction->execute($user, dueCount: 0);

            return $user;
        });
    }
}
