<?php

namespace Tests\Feature\Team;

use App\Models\TeamConversation;
use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamConversationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversation_links_two_participants_and_holds_messages(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);

        $conversation = TeamConversation::create([
            'participant_a_id' => $leader->id,
            'participant_b_id' => $member->id,
        ]);

        $this->assertSame((string) $leader->id, (string) $conversation->participant_a_id);
        $this->assertSame((string) $member->id, (string) $conversation->participant_b_id);
        $this->assertSame((string) $member->id, $conversation->otherParticipantId($leader->id));
        $this->assertSame((string) $leader->id, $conversation->otherParticipantId($member->id));
        $this->assertNull($conversation->otherParticipantId(User::factory()->create()->id));

        $message = TeamMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $leader->id,
            'body' => 'مرحباً',
        ]);

        $this->assertCount(1, $conversation->fresh()->messages);
        $this->assertSame((string) $leader->id, (string) $message->sender->id);
        $this->assertSame('مرحباً', $message->body);
    }

    public function test_other_participant_id_returns_null_for_non_participant(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);

        $conversation = TeamConversation::create([
            'participant_a_id' => $leader->id,
            'participant_b_id' => $member->id,
        ]);

        $this->assertNull($conversation->otherParticipantId(99999));
    }
}
