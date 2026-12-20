<?php

namespace Tests\Feature\Team;

use App\Models\TeamConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_admin_cannot_start_team_conversations(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'trainee']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/team/conversations', ['participant_id' => $member->id])
            ->assertForbidden();
        $this->actingAs($member, 'sanctum')
            ->postJson('/api/team/conversations', ['participantId' => $admin->id])
            ->assertForbidden();

        $this->assertSame(0, TeamConversation::count());
    }

    public function test_list_shows_team_threads_with_real_unread_count_and_mark_read(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);

        $id = $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.participantId', (string) $leader->id)
            ->json('0.id');

        foreach (['a', 'b', 'c'] as $body) {
            $this->actingAs($leader, 'sanctum')->postJson("/api/team/conversations/{$id}/messages", ['body' => $body])->assertCreated();
        }
        $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertJsonPath('0.unreadCount', 3)->assertJsonPath('0.lastMessage', 'c');

        $this->actingAs($member, 'sanctum')->postJson("/api/team/conversations/{$id}/read")->assertNoContent();
        $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')->assertJsonPath('0.unreadCount', 0);
        $this->actingAs($leader, 'sanctum')->postJson("/api/team/conversations/{$id}/read")->assertNoContent();
    }

    public function test_last_message_is_the_newest_even_when_timestamps_tie(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);

        $id = (int) $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertOk()->assertJsonCount(1)->json('0.id');

        // Messages sent within the same second share created_at; the newest must win.
        $timestamp = now()->startOfSecond();
        foreach (['first', 'second'] as $body) {
            DB::table('team_messages')->insert([
                'conversation_id' => $id,
                'sender_id' => $leader->id,
                'body' => $body,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertJsonPath('0.lastMessage', 'second');
    }

    public function test_app_camel_case_participant_id_starts_conversation(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/team/conversations', ['participantId' => (string) $leader->id])
            ->assertCreated()->assertJsonPath('participantId', (string) $leader->id);
    }

    public function test_legacy_direct_chat_messages_are_imported(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);
        Schema::create('team_messages_legacy', function ($t) {
            $t->id();
            $t->unsignedBigInteger('sender_id')->nullable();
            $t->unsignedBigInteger('recipient_id')->nullable();
            $t->text('body');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        DB::table('team_messages_legacy')->insert([
            ['sender_id' => $member->id, 'recipient_id' => $leader->id, 'body' => 'قديمة 1', 'read_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['sender_id' => $leader->id, 'recipient_id' => $member->id, 'body' => 'قديمة 2', 'read_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        (require database_path('migrations/2026_12_13_100000_import_legacy_team_messages.php'))->up();

        $this->assertSame(1, TeamConversation::count());
        $this->actingAs($member, 'sanctum')->getJson('/api/team/conversations')
            ->assertJsonPath('0.unreadCount', 1)->assertJsonPath('0.lastMessage', 'قديمة 2');
    }
}
