<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Support\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    private const ALLOWED = ['app_opened', 'level_started', 'question_answered', 'share_achievement', 'certificate_downloaded'];

    /** Keys the mobile client is allowed to send inside a payload. */
    private const ALLOWED_PAYLOAD_KEYS = ['roundId', 'optionId', 'correct', 'timeMs'];

    private const MAX_PAYLOAD_KEYS = 10;

    private const MAX_PAYLOAD_STRING = 500;

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'events' => 'required|array|min:1|max:100',
            'events.*.eventName' => 'required|string|in:'.implode(',', self::ALLOWED),
            'events.*.levelId' => ['nullable', 'integer', Rule::exists('levels', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            'events.*.payload' => 'nullable|array|max:'.self::MAX_PAYLOAD_KEYS,
            'events.*.deviceInfo' => 'nullable|string|max:500',
            'events.*.occurredAt' => 'nullable|date',
        ]);

        foreach ($data['events'] as $index => $event) {
            $this->validatePayload($event['payload'] ?? [], $index);
        }

        $user = $request->user();
        $count = 0;
        foreach ($data['events'] as $e) {
            $payload = $e['payload'] ?? null;
            if (! empty($e['occurredAt'])) {
                $payload = is_array($payload) ? $payload : [];
                $payload['occurredAt'] = $e['occurredAt'];
            }

            AnalyticsEvent::create([
                'user_id' => $user->id,
                'event_name' => $e['eventName'],
                'level_id' => $e['levelId'] ?? null,
                'payload' => $payload,
                'device_info' => $e['deviceInfo'] ?? null,
                'created_at' => now(),
            ]);
            $count++;
        }

        return response()->json(['accepted' => $count], 202);
    }

    /**
     * Reject unknown keys and non-scalar/oversized values so a client cannot store
     * arbitrary blobs in analytics_events.
     *
     * @param  array<string, mixed>  $payload
     */
    private function validatePayload(array $payload, int $index): void
    {
        $unknown = array_diff(array_keys($payload), self::ALLOWED_PAYLOAD_KEYS);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                "events.{$index}.payload" => ['Unknown payload key(s): '.implode(', ', $unknown)],
            ]);
        }

        foreach ($payload as $key => $value) {
            if ($value !== null && ! is_scalar($value)) {
                throw ValidationException::withMessages([
                    "events.{$index}.payload.{$key}" => ['Payload values must be scalars.'],
                ]);
            }

            if (is_string($value) && mb_strlen($value) > self::MAX_PAYLOAD_STRING) {
                throw ValidationException::withMessages([
                    "events.{$index}.payload.{$key}" => ['Payload value is too long (max '.self::MAX_PAYLOAD_STRING.' characters).'],
                ]);
            }
        }
    }
}
