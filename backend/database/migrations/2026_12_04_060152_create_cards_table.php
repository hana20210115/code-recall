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
        Schema::create('cards', function (Blueprint $table) {
            $table->id();

            // 所有ユーザー（ユーザー削除時はカードも一緒に削除）
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // 一覧に表示する4列
            $table->string('term', 120);
            $table->string('plain_summary', 255);
            $table->text('usage_context');
            $table->text('pitfall')->nullable();

            $table->string('category', 50)->default('other')->index();

            // 詳細ドロワーで表示するコードと解説
            $table->text('code_example')->nullable();
            $table->text('code_explanation')->nullable();

            // 忘却曲線の状態
            $table->unsignedTinyInteger('review_stage')->default(0)->index();
            $table->timestamp('next_review_at')->index();
            $table->timestamp('last_reviewed_at')->nullable();

            $table->timestamps();

            // 今日の復習キュー抽出・カテゴリ絞り込みを高速化する複合インデックス
            $table->index(['user_id', 'next_review_at']);
            $table->index(['user_id', 'category']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
