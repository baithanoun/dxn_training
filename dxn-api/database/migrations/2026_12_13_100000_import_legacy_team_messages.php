<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Copy 1.2.3 direct-chat messages (team_messages_legacy) into conversations. The legacy table is kept. */
    public function up(): void
    {
        if (! Schema::hasTable('team_messages_legacy')) {
            return;
        }

        DB::table('team_messages_legacy')->whereNotNull('sender_id')->whereNotNull('recipient_id')
            ->orderBy('id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    [$a, $b] = $row->sender_id < $row->recipient_id
                        ? [$row->sender_id, $row->recipient_id]
                        : [$row->recipient_id, $row->sender_id];
                    $conversationId = DB::table('team_conversations')
                        ->where('participant_a_id', $a)->where('participant_b_id', $b)->value('id')
                        ?? DB::table('team_conversations')->insertGetId([
                            'participant_a_id' => $a, 'participant_b_id' => $b,
                            'created_at' => $row->created_at, 'updated_at' => $row->created_at,
                        ]);
                    DB::table('team_messages')->insert([
                        'conversation_id' => $conversationId,
                        'sender_id' => $row->sender_id,
                        'body' => $row->body,
                        'read_at' => $row->read_at,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Imported rows are indistinguishable from new ones; nothing to undo safely.
    }
};
