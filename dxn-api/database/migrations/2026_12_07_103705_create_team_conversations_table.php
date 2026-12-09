<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_a_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('participant_b_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Prohibit duplicate threads between the same pair (order-independent).
            $table->unique(['participant_a_id', 'participant_b_id']);
            $table->index('participant_a_id');
            $table->index('participant_b_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_conversations');
    }
};
