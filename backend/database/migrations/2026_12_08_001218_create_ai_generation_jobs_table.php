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
        Schema::create('ai_generation_jobs', function (Blueprint $table) {
            // ジョブID（推測されにくい UUID を主キーにする）
            $table->uuid('id')->primary();

            // 依頼したユーザー（ユーザー削除時はジョブも一緒に削除）
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // ユーザーが貼り付けた元のドキュメント・エラー文
            $table->text('input_text');

            // 処理状況：pending / processing / completed / failed
            $table->string('status', 20)->default('pending')->index();

            // AI が作った下書きカード（JSON）と、失敗時のエラー文
            $table->json('result_payload')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_generation_jobs');
    }
};
