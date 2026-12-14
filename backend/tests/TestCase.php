<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * 以降のリクエストを「SPA（フロントエンド）から送られたもの」として扱わせる。
     *
     * Sanctum は「許可したドメインからのリクエスト」にだけセッションを使わせる。
     * セッションが必要なテスト（ログイン・新規登録・ログアウトなど）の setUp() で呼ぶ。
     * 許可ドメイン（config/sanctum.php の stateful。例：localhost:5173）の先頭を、ブラウザと同じように Referer ヘッダーに付ける。
     */
    protected function withSpaReferer(): static
    {
        $frontendDomain = config('sanctum.stateful')[0];

        return $this->withHeader('Referer', 'http://'.$frontendDomain);
    }
}
