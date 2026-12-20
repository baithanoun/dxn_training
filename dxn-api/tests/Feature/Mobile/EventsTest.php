<?php

namespace Tests\Feature\Mobile;

use App\Models\AnalyticsEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventsTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['role' => 'trainee']);
    }

    public function test_accepts_allowed_events_202(): void
    {
        $user = $this->user();

        $this->actingAs($user, 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'app_opened'],
            ['eventName' => 'question_answered', 'payload' => ['roundId' => 1, 'correct' => true]],
        ]])->assertStatus(202)->assertJsonPath('accepted', 2);

        $this->assertSame(2, AnalyticsEvent::where('user_id', $user->id)->count());
        $this->assertSame(1, AnalyticsEvent::where('user_id', $user->id)->where('event_name', 'app_opened')->count());
        // MySQL stores JSON columns normalized, so object key order is not preserved.
        $this->assertEquals(
            ['roundId' => 1, 'correct' => true],
            AnalyticsEvent::where('event_name', 'question_answered')->firstOrFail()->payload
        );
    }

    public function test_rejects_unknown_event_422(): void
    {
        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'not_an_event'],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.eventName');
    }

    public function test_rejects_more_than_100(): void
    {
        $events = array_fill(0, 101, ['eventName' => 'app_opened']);

        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => $events])
            ->assertStatus(422)->assertJsonValidationErrors('events');
    }

    public function test_client_cannot_send_level_completed(): void
    {
        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'level_completed'],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.eventName');
    }

    public function test_rejects_unknown_payload_keys_422(): void
    {
        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'question_answered', 'payload' => ['roundId' => 1, 'evil' => 'x']],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.payload');
    }

    public function test_rejects_non_scalar_payload_values_422(): void
    {
        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'question_answered', 'payload' => ['roundId' => ['nested' => true]]],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.payload.roundId');
    }

    public function test_rejects_oversized_payload_strings_422(): void
    {
        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'question_answered', 'payload' => ['roundId' => str_repeat('x', 501)]],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.payload.roundId');
    }

    public function test_rejects_too_many_payload_keys_422(): void
    {
        $payload = [];
        for ($i = 0; $i < 11; $i++) {
            $payload['key'.$i] = $i;
        }

        $this->actingAs($this->user(), 'sanctum')->postJson('/api/events', ['events' => [
            ['eventName' => 'question_answered', 'payload' => $payload],
        ]])->assertStatus(422)->assertJsonValidationErrors('events.0.payload');
    }
}
