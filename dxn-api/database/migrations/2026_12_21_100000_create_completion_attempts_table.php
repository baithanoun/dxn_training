<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Answers sent by the app with the reply they got, so a resend gets the same reply instead of counting twice.
        Schema::create('completion_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('attempt_id', 64);
            $table->json('response')->nullable();
            $table->timestamp('created_at')->index();
            $table->unique(['user_id', 'attempt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('completion_attempts');
    }
};
