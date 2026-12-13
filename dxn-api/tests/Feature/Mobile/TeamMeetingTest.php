<?php

namespace Tests\Feature\Mobile;

use App\Models\TeamMeeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamMeetingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function leader(): User
    {
        return User::factory()->create(['role' => 'leader']);
    }

    private function memberOf(User $leader): User
    {
        return User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'اجتماع الفريق الأسبوعي',
            'scheduled_at' => now()->addDay()->startOfHour()->toIso8601String(),
            'meet_url' => 'https://meet.google.com/abc-defg-hij',
        ];
    }

    public function test_guest_is_unauthorized(): void
    {
        $this->getJson('/api/team/meetings')->assertStatus(401);
    }

    public function test_leader_creates_meeting_and_member_sees_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00'));
        $leader = $this->leader();
        $member = $this->memberOf($leader);

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/meetings', $this->payload(['scheduled_at' => '2026-12-20T12:00:00+00:00']))
            ->assertCreated()
            ->assertJsonPath('title', 'اجتماع الفريق الأسبوعي')
            ->assertJsonPath('meetUrl', 'https://meet.google.com/abc-defg-hij')
            ->assertJsonPath('status', 'upcoming')
            ->assertJsonPath('recordingUrl', null);

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/team/meetings')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.title', 'اجتماع الفريق الأسبوعي');
    }

    public function test_member_sees_only_own_leaders_meetings(): void
    {
        $leaderA = $this->leader();
        $leaderB = $this->leader();
        $member = $this->memberOf($leaderA);

        TeamMeeting::create([
            'leader_id' => $leaderB->id,
            'title' => 'اجتماع فريق آخر',
            'scheduled_at' => now()->addDay(),
            'meet_url' => 'https://meet.google.com/xyz-abc-def',
        ]);

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/team/meetings')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_trainee_cannot_create_meeting(): void
    {
        $leader = $this->leader();
        $member = $this->memberOf($leader);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/team/meetings', $this->payload())
            ->assertStatus(403);
    }

    public function test_non_meet_url_is_rejected(): void
    {
        $leader = $this->leader();

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/meetings', $this->payload(['meet_url' => 'https://zoom.us/j/123']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('meet_url');
    }

    public function test_leader_updates_recording_link_and_deletes_own_meeting(): void
    {
        $leader = $this->leader();
        $meeting = TeamMeeting::create([
            'leader_id' => $leader->id,
            'title' => 'اجتماع',
            'scheduled_at' => now()->subDay(),
            'meet_url' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $this->actingAs($leader, 'sanctum')
            ->putJson("/api/team/meetings/{$meeting->id}", [
                'recording_url' => 'https://drive.google.com/file/d/xyz/view',
            ])->assertOk()
            ->assertJsonPath('recordingUrl', 'https://drive.google.com/file/d/xyz/view')
            ->assertJsonPath('status', 'ended');

        $this->actingAs($leader, 'sanctum')
            ->deleteJson("/api/team/meetings/{$meeting->id}")
            ->assertOk();

        $this->assertDatabaseMissing('team_meetings', ['id' => $meeting->id]);
    }

    public function test_other_leader_cannot_update_or_delete(): void
    {
        $owner = $this->leader();
        $other = $this->leader();
        $meeting = TeamMeeting::create([
            'leader_id' => $owner->id,
            'title' => 'اجتماعي',
            'scheduled_at' => now()->addDay(),
            'meet_url' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $this->actingAs($other, 'sanctum')
            ->putJson("/api/team/meetings/{$meeting->id}", ['title' => 'مخترق'])
            ->assertStatus(404);

        $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/team/meetings/{$meeting->id}")
            ->assertStatus(404);
    }

    public function test_live_status_within_window(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 12:05:00'));
        $leader = $this->leader();

        $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/meetings', $this->payload(['scheduled_at' => '2026-12-13T12:00:00+00:00']))
            ->assertCreated()
            ->assertJsonPath('status', 'live');
    }

    public function test_leader_uploads_recording_file(): void
    {
        Storage::fake('public');
        $leader = $this->leader();
        $meeting = TeamMeeting::create([
            'leader_id' => $leader->id,
            'title' => 'اجتماع',
            'scheduled_at' => now()->subHour(),
            'meet_url' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $response = $this->actingAs($leader, 'sanctum')
            ->post("/api/team/meetings/{$meeting->id}/recording", [
                'file' => UploadedFile::fake()->create('rec.mp4', 100, 'video/mp4'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertStringEndsWith('.mp4', $response->json('recordingUrl'));
        $this->assertStringContainsString('/storage/media/recordings/', $response->json('recordingUrl'));
    }

    public function test_member_cannot_upload_recording(): void
    {
        Storage::fake('public');
        $leader = $this->leader();
        $member = $this->memberOf($leader);
        $meeting = TeamMeeting::create([
            'leader_id' => $leader->id,
            'title' => 'اجتماع',
            'scheduled_at' => now()->subHour(),
            'meet_url' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $this->actingAs($member, 'sanctum')
            ->post("/api/team/meetings/{$meeting->id}/recording", [
                'file' => UploadedFile::fake()->create('rec.mp4', 100, 'video/mp4'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_leader_cannot_point_recording_at_stored_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('media/lesson.jpg', 'x');
        $leader = $this->leader();
        $meeting = TeamMeeting::create($this->payload() + ['leader_id' => $leader->id]);

        $this->actingAs($leader, 'sanctum')
            ->putJson("/api/team/meetings/{$meeting->id}", ['recording_url' => url('/storage/media/lesson.jpg')])
            ->assertStatus(422)->assertJsonValidationErrors('recording_url');
        $this->actingAs($leader, 'sanctum')->deleteJson("/api/team/meetings/{$meeting->id}")->assertOk();

        Storage::disk('public')->assertExists('media/lesson.jpg');
    }

    public function test_replacing_uploaded_recording_with_link_deletes_file(): void
    {
        Storage::fake('public');
        $leader = $this->leader();
        $meeting = TeamMeeting::create($this->payload() + ['leader_id' => $leader->id]);

        $url = $this->actingAs($leader, 'sanctum')
            ->post("/api/team/meetings/{$meeting->id}/recording", [
                'file' => UploadedFile::fake()->create('rec.mp4', 100, 'video/mp4'),
            ], ['Accept' => 'application/json'])
            ->assertOk()->json('recordingUrl');
        $path = substr($url, strpos($url, '/storage/') + 9);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($leader, 'sanctum')
            ->putJson("/api/team/meetings/{$meeting->id}", ['recording_url' => 'https://drive.google.com/file/d/abc/view'])
            ->assertOk()->assertJsonPath('recordingUrl', 'https://drive.google.com/file/d/abc/view');
        Storage::disk('public')->assertMissing($path);
    }

    public function test_app_camel_case_payload_creates_and_updates_meeting(): void
    {
        $leader = $this->leader();
        $id = $this->actingAs($leader, 'sanctum')
            ->postJson('/api/team/meetings', [
                'title' => 'Weekly',
                'scheduledAt' => '2026-12-20T16:00:00Z',
                'meetUrl' => 'https://meet.google.com/abc-defg-hij',
            ])
            ->assertCreated()
            ->assertJsonPath('scheduledAt', '2026-12-20T16:00:00+00:00')
            ->json('id');

        $this->actingAs($leader, 'sanctum')
            ->putJson("/api/team/meetings/{$id}", ['recordingUrl' => 'https://drive.google.com/file/d/abc/view'])
            ->assertOk()->assertJsonPath('recordingUrl', 'https://drive.google.com/file/d/abc/view');
    }
}
