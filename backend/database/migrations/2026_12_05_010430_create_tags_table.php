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
        Schema::create('tags', function (Blueprint $table) {
            $table->id();

            // 所有ユーザー（ユーザー削除時はタグも一緒に削除）
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name', 50);
            $table->timestamps();

            // 同じユーザー内でタグ名を重複させない
            $table->unique(['user_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
