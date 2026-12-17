<?php

namespace Tests\Feature\Team;

use App\Models\TeamConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamMessageControllerTest extends TestCase
{
    use RefreshDatabase;

    private function leader(): User
    {
        return User::factory()->create(['role' => 'leader']);
    }

    private function member(User $leader): User
    {
        return User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);
    }

    private function conversation(User $a, User $b): TeamConversation
    {
        return TeamConversation::create([
            'participant_a_id' => min($a->id, $b->id),
            'participant_b_id' => max($a->id, $b->id),
        ]);
    }

    public function test_leader_and_member_exchange_messages(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);
        $conversation = $this->conversation($leader, $member);

        $this->actingAs($leader, 'sanctum')
            ->postJson("/api/team/conversations/{$conversation->id}/messages", ['body' => 'مرحباً'])
            ->assertCreated();

        $this->actingAs($member, 'sanctum')
            ->getJson("/api/team/conversations/{$conversation->id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'مرحباً');
    }

    public function test_non_participant_cannot_read_messages(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);
        $stranger = User::factory()->create(['role' => 'trainee']);
        $conversation = $this->conversation($leader, $member);

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/team/conversations/{$conversation->id}/messages")
            ->assertStatus(403);
    }

    public function test_non_participant_cannot_send_messages(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);
        $stranger = User::factory()->create(['role' => 'trainee']);
        $conversation = $this->conversation($leader, $member);

        $this->actingAs($stranger, 'sanctum')
            ->postJson("/api/team/conversations/{$conversation->id}/messages", ['body' => 'x'])
            ->assertStatus(403);
    }

    public function test_message_body_is_required_and_limited(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);
        $conversation = $this->conversation($leader, $member);

        $this->actingAs($leader, 'sanctum')
            ->postJson("/api/team/conversations/{$conversation->id}/messages", [])
            ->assertStatus(422);

        $this->actingAs($leader, 'sanctum')
            ->postJson("/api/team/conversations/{$conversation->id}/messages", ['body' => str_repeat('x', 4001)])
            ->assertStatus(422);
    }

    public function test_index_returns_sender_info_and_created_at(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);
        $conversation = $this->conversation($leader, $member);

        $this->actingAs($leader, 'sanctum')
            ->postJson("/api/team/conversations/{$conversation->id}/messages", ['body' => 'رسالة تجريبية'])
            ->assertCreated();

        $response = $this->actingAs($member, 'sanctum')
            ->getJson("/api/team/conversations/{$conversation->id}/messages")
            ->assertOk();

        $response->assertJsonStructure(['data', 'meta']);
        $this->assertSame((string) $leader->id, $response->json('data.0.senderId'));
        $this->assertSame($leader->name, $response->json('data.0.senderName'));
        $this->assertArrayHasKey('createdAt', $response->json('data.0'));
        $this->assertArrayHasKey('readAt', $response->json('data.0'));
    }

    public function test_deleted_conversation_returns_404(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);

        $this->actingAs($leader, 'sanctum')
            ->getJson('/api/team/conversations/999999/messages')
            ->assertStatus(404);
    }

    public function test_member_who_moved_team_loses_old_thread(): void
    {
        $old = User::factory()->create(['role' => 'leader']);
        $new = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $old->id]);
        $id = $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')->json('0.id');

        $member->update(['sponsor_id' => $new->id]);

        $this->actingAs($member, 'sanctum')->postJson("/api/team/conversations/{$id}/messages", ['body' => 'x'])->assertForbidden();
        $this->actingAs($old, 'sanctum')->getJson("/api/team/conversations/{$id}/messages")->assertForbidden();
        $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertJsonCount(1)->assertJsonPath('0.participantId', (string) $new->id);
    }
}
