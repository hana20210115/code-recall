<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 表示名の最大文字数を設計書どおり 100 文字にする
            $table->string('name', 100)->change();

            // ゲスト体験用アカウントかどうかの判定フラグ
            $table->boolean('is_guest')->default(false)->index()->after('password');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_guest']);
            $table->dropColumn('is_guest');

            $table->string('name')->change();
        });
    }
};
