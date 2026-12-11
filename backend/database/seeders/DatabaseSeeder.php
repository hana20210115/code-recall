<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // ゲストはゲストログインのたびに CreateGuestUserAction で作られるため、
        // 初期データとして作るユーザーはいない（Test User は推測可能な認証情報になるので作らない）
    }
}
