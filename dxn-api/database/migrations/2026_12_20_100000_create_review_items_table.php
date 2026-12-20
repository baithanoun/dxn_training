<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('game_rounds')->cascadeOnDelete();
            $table->unsignedInteger('error_count')->default(1);
            $table->unsignedTinyInteger('box')->default(0);
            // Null once the question is mastered.
            $table->dateTime('next_review_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'round_id']);
            $table->index(['user_id', 'next_review_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_items');
    }
};
