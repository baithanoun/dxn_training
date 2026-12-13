<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Production still has the 1.2.3 direct-chat table (sender_id/recipient_id) under this
        // name. Keep its messages by renaming it instead of dropping it.
        if (Schema::hasTable('team_messages') && ! Schema::hasColumn('team_messages', 'conversation_id')) {
            Schema::rename('team_messages', 'team_messages_legacy');
            // MySQL keeps FK names across a rename; free them for the new table's constraints.
            Schema::table('team_messages_legacy', function (Blueprint $table) {
                $table->dropForeign('team_messages_sender_id_foreign');
                $table->dropForeign('team_messages_recipient_id_foreign');
            });
        }

        Schema::create('team_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('team_conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
            $table->index('sender_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_messages');
    }
};
