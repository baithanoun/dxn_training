<?php

namespace Tests\Feature\Team;

use App\Models\TeamConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamConversationControllerTest extends TestCase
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

    public function test_index_returns_empty_for_user_without_conversations(): void
    {
        $leader = $this->leader();

        $this->actingAs($leader, 'sanctum')
            ->getJson('/api/team/conversations')
            ->assertOk()
            ->assertJson([]);
    }

    public function test_leader_can_start_conversation_with_member(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $member->id])
            ->assertCreated()
            ->assertJsonPath('participantId', (string) $member->id);

        $this->assertSame(1, TeamConversation::count());
    }

    public function test_member_can_start_conversation_with_leader(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $leader->id])
            ->assertCreated();

        $this->assertSame(1, TeamConversation::count());
    }

    public function test_members_of_same_leader_can_converse(): void
    {
        $leader = $this->leader();
        $member1 = $this->member($leader);
        $member2 = $this->member($leader);

        $this->actingAs($member1, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $member2->id])
            ->assertCreated();

        $this->assertSame(1, TeamConversation::count());
    }

    public function test_unrelated_users_cannot_converse(): void
    {
        $leader = $this->leader();
        $stranger = User::factory()->create(['role' => 'trainee']); // different sponsor

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $stranger->id])
            ->assertStatus(403);

        $this->assertSame(0, TeamConversation::count());
    }

    public function test_starting_conversation_with_self_is_rejected(): void
    {
        $leader = $this->leader();

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $leader->id])
            ->assertStatus(403);
    }

    public function test_duplicate_start_returns_existing_conversation(): void
    {
        $leader = $this->leader();
        $member = $this->member($leader);

        $first = $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $member->id])
            ->assertCreated()->json('id');

        $second = $this->actingAs($member, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $leader->id])
            ->assertOk()->json('id');

        $this->assertSame($first, $second);
        $this->assertSame(1, TeamConversation::count());
    }

    public function test_participant_id_is_required(): void
    {
        $leader = $this->leader();

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/conversations', [])
            ->assertStatus(422);
    }

    public function test_admin_can_converse_with_any_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'trainee']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $member->id])
            ->assertCreated();

        $this->assertSame(1, TeamConversation::count());
    }
}
