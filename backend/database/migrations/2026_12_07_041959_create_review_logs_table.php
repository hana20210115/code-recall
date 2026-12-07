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
        Schema::create('review_logs', function (Blueprint $table) {
            $table->id();

            // ユーザー・カードが削除されたら履歴も一緒に削除
            // （外部キーを付けると MySQL が user_id / card_id のインデックスを自動作成する）
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();

            // 出題形式と回答
            $table->string('question_mode', 30);
            $table->text('user_answer');

            // AI 採点結果
            $table->string('ai_rating', 20);
            $table->text('ai_feedback');

            // 復習前後の忘却曲線ステージ
            $table->unsignedTinyInteger('stage_before');
            $table->unsignedTinyInteger('stage_after');

            $table->timestamp('reviewed_at')->index();

            // 履歴は後から更新しないので updated_at は作らない
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('review_logs');
    }
};
