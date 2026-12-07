<?php

namespace Tests\Feature\Mobile;

use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamChatTest extends TestCase
{
    use RefreshDatabase;

    private User $leader;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leader = User::factory()->create(['role' => 'leader', 'name' => 'القائد']);
        $this->member = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $this->leader->id]);
    }

    public function test_member_sends_and_leader_sees_unread(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->postJson("/api/chat/{$this->leader->id}/messages", ['body' => '  مرحبا يا قائد  '])
            ->assertCreated()
            ->assertJson(['body' => 'مرحبا يا قائد', 'mine' => true, 'senderId' => (string) $this->member->id]);

        $list = $this->actingAs($this->leader, 'sanctum')->getJson('/api/chat/conversations')->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertSame((string) $this->member->id, $list[0]['userId']);
        $this->assertSame(1, $list[0]['unreadCount']);
        $this->assertSame('مرحبا يا قائد', $list[0]['lastMessage']['body']);
        $this->assertFalse($list[0]['lastMessage']['mine']);
    }

    public function test_member_conversation_list_is_their_leader(): void
    {
        $list = $this->actingAs($this->member, 'sanctum')->getJson('/api/chat/conversations')->assertOk()->json();
        $this->assertSame([[
            'userId' => (string) $this->leader->id, 'name' => 'القائد', 'isLeader' => true, 'unreadCount' => 0, 'lastMessage' => null,
        ]], $list);
    }

    public function test_messages_and_mark_read(): void
    {
        TeamMessage::create(['sender_id' => $this->leader->id, 'recipient_id' => $this->member->id, 'body' => 'أهلاً']);
        $msgs = $this->actingAs($this->member, 'sanctum')->getJson("/api/chat/{$this->leader->id}/messages")->assertOk()->json();
        $this->assertSame('أهلاً', $msgs[0]['body']);
        $this->assertNull($msgs[0]['readAt']);

        $this->postJson("/api/chat/{$this->leader->id}/read")->assertNoContent();
        $this->assertNotNull(TeamMessage::first()->read_at);
    }

    public function test_messages_paginate_with_before(): void
    {
        foreach (range(1, 55) as $i) {
            TeamMessage::create(['sender_id' => $this->leader->id, 'recipient_id' => $this->member->id, 'body' => "m$i"]);
        }
        $page = $this->actingAs($this->member, 'sanctum')->getJson("/api/chat/{$this->leader->id}/messages")->json();
        $this->assertCount(50, $page);
        $this->assertSame('m6', $page[0]['body']);
        $this->assertSame('m55', $page[49]['body']);

        $older = $this->getJson("/api/chat/{$this->leader->id}/messages?before={$page[0]['id']}")->json();
        $this->assertSame(['m1', 'm2', 'm3', 'm4', 'm5'], array_column($older, 'body'));
    }

    public function test_outsiders_are_forbidden(): void
    {
        $otherLeader = User::factory()->create(['role' => 'leader']);
        $peer = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $this->leader->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        TeamMessage::create(['sender_id' => $this->leader->id, 'recipient_id' => $this->member->id, 'body' => 'سري']);

        $this->actingAs($otherLeader, 'sanctum')->getJson("/api/chat/{$this->member->id}/messages")->assertForbidden();
        $this->actingAs($peer, 'sanctum')->postJson("/api/chat/{$this->member->id}/messages", ['body' => 'x'])->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson("/api/chat/{$this->member->id}/messages")->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson("/api/chat/{$this->leader->id}/messages")->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/chat/conversations')->assertOk()->assertExactJson([]);
        $this->actingAs($this->member, 'sanctum')->getJson('/api/chat/abc/messages')->assertForbidden();
    }

    public function test_moved_member_loses_old_thread(): void
    {
        TeamMessage::create(['sender_id' => $this->leader->id, 'recipient_id' => $this->member->id, 'body' => 'قديم']);
        $newLeader = User::factory()->create(['role' => 'leader']);
        $this->member->update(['sponsor_id' => $newLeader->id]);

        $this->actingAs($this->leader, 'sanctum')->getJson("/api/chat/{$this->member->id}/messages")->assertForbidden();
        $this->actingAs($newLeader, 'sanctum')->getJson("/api/chat/{$this->member->id}/messages")->assertOk()->assertExactJson([]);
    }

    public function test_body_validation(): void
    {
        $this->actingAs($this->member, 'sanctum');
        $this->postJson("/api/chat/{$this->leader->id}/messages", ['body' => '   '])->assertUnprocessable();
        $this->postJson("/api/chat/{$this->leader->id}/messages", ['body' => str_repeat('a', 2001)])->assertUnprocessable();
    }

    public function test_send_is_throttled(): void
    {
        $this->actingAs($this->member, 'sanctum');
        foreach (range(1, 30) as $i) {
            $this->postJson("/api/chat/{$this->leader->id}/messages", ['body' => "m$i"])->assertCreated();
        }
        $this->postJson("/api/chat/{$this->leader->id}/messages", ['body' => 'x'])->assertStatus(429);
    }

    public function test_unauthenticated_is_401(): void
    {
        $this->getJson('/api/chat/conversations')->assertUnauthorized();
    }

    public function test_account_deletion_removes_messages(): void
    {
        TeamMessage::create(['sender_id' => $this->member->id, 'recipient_id' => $this->leader->id, 'body' => 'x']);
        $this->actingAs($this->member, 'sanctum')->deleteJson('/api/account', ['password' => 'password'])->assertNoContent();
        $this->assertSame(0, TeamMessage::count());
    }
}
