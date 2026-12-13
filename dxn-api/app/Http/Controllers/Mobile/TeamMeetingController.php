<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\TeamMeeting;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamMeetingController extends Controller
{
    /** Video extensions accepted for an uploaded meeting recording. */
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm', 'm4v', 'mkv', '3gp'];

    /** Meetings of the current user's team: own meetings for leaders, their sponsor's for members. */
    public function index(Request $request): JsonResponse
    {
        $leaderId = $this->teamLeaderId($request->user());
        if ($leaderId === null) {
            return response()->json([]);
        }

        $meetings = TeamMeeting::where('leader_id', $leaderId)
            ->orderByDesc('scheduled_at')
            ->limit(50)
            ->get();

        return response()->json($meetings->map(fn (TeamMeeting $m) => $this->serialize($m))->all());
    }

    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireLeader($request)) {
            return $response;
        }

        $this->acceptCamelCase($request);
        $data = $request->validate($this->rules(false), [], $this->attributes());

        $meeting = TeamMeeting::create($data + ['leader_id' => $request->user()->id]);

        return response()->json($this->serialize($meeting), 201);
    }

    public function update(Request $request, string $id, MediaService $media): JsonResponse
    {
        if ($response = $this->requireLeader($request)) {
            return $response;
        }

        $meeting = $this->ownMeeting($request, $id);
        $this->acceptCamelCase($request);
        $data = $request->validate($this->rules(true), [], $this->attributes());
        if (array_key_exists('recording_url', $data) && $data['recording_url'] !== $meeting->recording_url) {
            $this->deleteRecordingFile($meeting, $media);
        }
        $meeting->update($data);

        return response()->json($this->serialize($meeting));
    }

    public function destroy(Request $request, string $id, MediaService $media): JsonResponse
    {
        if ($response = $this->requireLeader($request)) {
            return $response;
        }

        $meeting = $this->ownMeeting($request, $id);
        $this->deleteRecordingFile($meeting, $media);
        $meeting->delete();

        return response()->json(['message' => 'تم حذف الاجتماع']);
    }

    /** Attach an uploaded recording file (the leader's own meeting only). */
    public function uploadRecording(Request $request, string $id, MediaService $media): JsonResponse
    {
        if ($response = $this->requireLeader($request)) {
            return $response;
        }

        $meeting = $this->ownMeeting($request, $id);

        $request->validate(['file' => 'required|file']);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::VIDEO_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'ملف التسجيل يجب أن يكون فيديو (mp4، mov، webm…).',
            ]);
        }

        $this->deleteRecordingFile($meeting, $media);
        $path = $file->storeAs('media/recordings', Str::random(40).'.'.$extension, 'public');
        $meeting->update(['recording_url' => Storage::disk('public')->url($path)]);

        return response()->json($this->serialize($meeting));
    }

    /** @return array<string, mixed> */
    private function serialize(TeamMeeting $meeting): array
    {
        return [
            'id' => (string) $meeting->id,
            'title' => $meeting->title,
            'scheduledAt' => $meeting->scheduled_at->toIso8601String(),
            'meetUrl' => $meeting->meet_url,
            'recordingUrl' => $meeting->recording_url,
            'status' => $meeting->status,
        ];
    }

    private function teamLeaderId(User $user): ?int
    {
        return $user->role === 'leader' ? $user->id : $user->sponsor_id;
    }

    private function requireLeader(Request $request): ?JsonResponse
    {
        if ($request->user()->role !== 'leader') {
            return response()->json(['message' => 'إدارة الاجتماعات متاحة لقائد الفريق فقط'], 403);
        }

        return null;
    }

    private function ownMeeting(Request $request, string $id): TeamMeeting
    {
        return TeamMeeting::where('leader_id', $request->user()->id)->findOrFail($id);
    }

    private function deleteRecordingFile(TeamMeeting $meeting, MediaService $media): void
    {
        $path = $meeting->recording_url ? $media->pathFromUrl($meeting->recording_url) : null;
        // Only files uploaded through uploadRecording live here; never touch lesson media.
        if ($path && str_starts_with($path, 'media/recordings/') && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** The app sends camelCase (project convention); map it onto the snake_case columns. */
    private function acceptCamelCase(Request $request): void
    {
        foreach (['scheduledAt' => 'scheduled_at', 'meetUrl' => 'meet_url', 'recordingUrl' => 'recording_url'] as $camel => $snake) {
            if ($request->has($camel) && ! $request->has($snake)) {
                $request->merge([$snake => $request->input($camel)]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function rules(bool $partial): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:255'],
            'scheduled_at' => [$required, 'date'],
            'meet_url' => [$required, 'url', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                $host = strtolower(parse_url((string) $value, PHP_URL_HOST) ?? '');
                if ($host !== 'meet.google.com') {
                    $fail('رابط الاجتماع يجب أن يكون رابط Google Meet صحيحاً (meet.google.com).');
                }
            }],
            // External links only: our own /storage/ URLs are set by uploadRecording,
            // and accepting them here would let a leader delete other files.
            'recording_url' => ['nullable', 'url', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if (app(MediaService::class)->pathFromUrl((string) $value) !== null || str_contains((string) $value, '/storage/')) {
                    $fail('رابط التسجيل يجب أن يكون رابطاً خارجياً (مثل Google Drive).');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return [
            'title' => 'عنوان الاجتماع',
            'scheduled_at' => 'موعد الاجتماع',
            'meet_url' => 'رابط الاجتماع',
            'recording_url' => 'رابط التسجيل',
        ];
    }
}
