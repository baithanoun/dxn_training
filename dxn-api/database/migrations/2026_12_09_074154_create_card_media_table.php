<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained('lesson_cards')->cascadeOnDelete();
            $table->string('type')->index(); // 'image' or 'video'
            $table->string('url');
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();

            $table->index(['card_id', 'order_index']);
        });

        // Backfill: existing cards carry a single legacy media_url image.
        DB::statement("INSERT INTO card_media (card_id, type, url, order_index, created_at, updated_at) SELECT id, 'image', media_url, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM lesson_cards WHERE media_url IS NOT NULL AND media_url <> ''");
    }

    public function down(): void
    {
        Schema::dropIfExists('card_media');
    }
};
