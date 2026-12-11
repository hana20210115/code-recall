<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ゲストログインのたびに、訪問者専用のゲストユーザーを1人作成する。
 *
 * 作成したゲストには初期プリセット12件を投入し、先頭3件を復習期限到来状態にする。
 * 他の訪問者とはカード・復習履歴・AI利用回数を共有しない。
 */
class CreateGuestUserAction
{
    /**
     * ゲストの表示名
     */
    const GUEST_NAME = 'ゲストユーザー';

    /**
     * 復習期限到来状態にするプリセットの件数
     */
    const DUE_COUNT = 3;

    public function __construct(
        private SeedPresetCardsAction $seedPresetCardsAction
    ) {}

    /**
     * ゲストユーザーを作成し、プリセットを投入して返す
     */
    public function execute(): User
    {
        return DB::transaction(function () {
            $user = User::create([
                'name' => self::GUEST_NAME,
                // email は UNIQUE なので、毎回ちがう UUID を入れる
                'email' => 'guest-'.Str::uuid().'@example.com',
                // ゲストはパスワードでログインしないため、誰にも分からない値にする（保存時に自動でハッシュ化される）
                'password' => Str::random(32),
                'is_guest' => true,
            ]);

            $this->seedPresetCardsAction->execute($user, self::DUE_COUNT);

            return $user;
        });
    }
}
