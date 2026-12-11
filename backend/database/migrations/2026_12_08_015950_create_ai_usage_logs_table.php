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
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();

            // AI を使ったユーザー（ユーザー削除時は記録も一緒に削除）
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // 操作の種類：generate（下書き生成） / grade（回答採点）
            $table->string('action_type', 20);

            // 使った日時（記録は後から更新しないので updated_at は作らない）
            $table->timestamp('created_at')->useCurrent();

            // 「このユーザーが今日何回使ったか」を数えるための複合インデックス
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
