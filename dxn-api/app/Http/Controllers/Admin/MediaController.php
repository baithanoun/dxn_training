<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardMedia;
use App\Models\LessonCard;
use App\Models\Level;
use App\Services\MediaService;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    /** File extension => media type. Detection is extension-based because
     *  content sniffing reports DOCX as application/zip and some MP3s as
     *  application/octet-stream. */
    private const EXTENSIONS = [
        'jpg' => CardMedia::TYPE_IMAGE, 'jpeg' => CardMedia::TYPE_IMAGE,
        'png' => CardMedia::TYPE_IMAGE, 'gif' => CardMedia::TYPE_IMAGE,
        'webp' => CardMedia::TYPE_IMAGE, 'avif' => CardMedia::TYPE_IMAGE,
        'mp4' => CardMedia::TYPE_VIDEO, 'mov' => CardMedia::TYPE_VIDEO,
        'webm' => CardMedia::TYPE_VIDEO, 'm4v' => CardMedia::TYPE_VIDEO,
        'mkv' => CardMedia::TYPE_VIDEO, '3gp' => CardMedia::TYPE_VIDEO,
        'mp3' => CardMedia::TYPE_AUDIO, 'wav' => CardMedia::TYPE_AUDIO,
        'ogg' => CardMedia::TYPE_AUDIO, 'm4a' => CardMedia::TYPE_AUDIO,
        'aac' => CardMedia::TYPE_AUDIO, 'flac' => CardMedia::TYPE_AUDIO,
        'opus' => CardMedia::TYPE_AUDIO,
        'pdf' => CardMedia::TYPE_PDF,
        'doc' => CardMedia::TYPE_WORD, 'docx' => CardMedia::TYPE_WORD,
    ];

    /** Per-type size ceiling in KB; types absent here are intentionally uncapped. */
    private const SIZE_LIMITS_KB = [
        CardMedia::TYPE_PDF => 20480,
        CardMedia::TYPE_WORD => 20480,
    ];

    private const TYPE_LABELS = [
        CardMedia::TYPE_IMAGE => 'صورة',
        CardMedia::TYPE_VIDEO => 'فيديو',
        CardMedia::TYPE_AUDIO => 'ملف صوتي',
        CardMedia::TYPE_PDF => 'PDF',
        CardMedia::TYPE_WORD => 'مستند Word',
    ];

    public function store(Request $request): JsonResponse
    {
        if (! config('media.uploads_enabled', true)) {
            return response()->json(['message' => 'رفع الصور غير مفعّل على هذا الخادم'], 503);
        }

        $validated = $request->validate([
            'file' => 'required|file',
            'card_id' => ['sometimes', 'required', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! self::cardInCurrentTenant($value)) {
                    $fail('البطاقة غير موجودة.');
                }
            }],
            'type' => 'sometimes|required|in:image,video,audio,pdf,word',
        ]);

        $file = $validated['file'];
        $extension = strtolower($file->getClientOriginalExtension());
        $typeByExtension = self::EXTENSIONS[$extension] ?? null;
        if ($typeByExtension === null) {
            throw ValidationException::withMessages([
                'file' => 'نوع الملف غير مدعوم. الأنواع المسموحة: صور، فيديو، صوت، PDF، Word.',
            ]);
        }

        $type = $validated['type'] ?? $typeByExtension;
        if ($type !== $typeByExtension) {
            throw ValidationException::withMessages([
                'file' => 'نوع الملف لا يطابق نوع الوسيلة المحدد ('.self::TYPE_LABELS[$type].').',
            ]);
        }

        // Cross-check the sniffed MIME family when sniffing is informative.
        // DOCX sniffed as application/zip and undetectable MP3s as
        // application/octet-stream are accepted (extension already vetted).
        $mime = $file->getMimeType() ?: '';
        foreach (['image', 'video', 'audio'] as $family) {
            if (str_starts_with($mime, $family.'/') && $type !== $family) {
                throw ValidationException::withMessages([
                    'file' => 'الملف المرفق ليس '.self::TYPE_LABELS[$type].'.',
                ]);
            }
        }
        if ($mime === 'application/pdf' && $type !== CardMedia::TYPE_PDF) {
            throw ValidationException::withMessages([
                'file' => 'الملف المرفق ليس '.self::TYPE_LABELS[$type].'.',
            ]);
        }
        if ($type === CardMedia::TYPE_PDF && $mime !== '' && $mime !== 'application/pdf' && $mime !== 'application/octet-stream') {
            throw ValidationException::withMessages(['file' => 'الملف المرفق ليس PDF']);
        }

        $limitKb = self::SIZE_LIMITS_KB[$type] ?? null;
        if ($limitKb !== null && $file->getSize() > $limitKb * 1024) {
            throw ValidationException::withMessages([
                'file' => 'حجم '.self::TYPE_LABELS[$type].' يتجاوز '.intdiv($limitKb, 1024).' ميجابايت',
            ]);
        }

        // Store with the vetted extension (sniffed mime would name DOCX files .zip).
        $path = $file->storeAs('media/'.app(CurrentTenant::class)->idOrDefault(), Str::random(40).'.'.$extension, 'public');
        $url = Storage::disk('public')->url($path);

        // If card_id provided, attach media to the card
        if (isset($validated['card_id'])) {
            $orderIndex = CardMedia::where('card_id', $validated['card_id'])->max('order_index') ?? 0;
            $media = CardMedia::create([
                'card_id' => $validated['card_id'],
                'type' => $type,
                'url' => $url,
                'order_index' => $orderIndex + 1,
            ]);

            return response()->json([
                'id' => (string) $media->id,
                'url' => $url,
                'type' => $media->type,
                'orderIndex' => $media->order_index,
                'cardId' => (string) $media->card_id,
            ], 201);
        }

        return response()->json([
            'url' => $url,
            'type' => $type,
        ], 201);
    }

    public function destroy(Request $request, string $id, MediaService $media): JsonResponse
    {
        $item = CardMedia::findOrFail($id);
        abort_unless(self::cardInCurrentTenant($item->card_id), 404);
        $url = $item->url;
        $item->delete();

        // Delete the underlying file only when nothing else references it.
        $referenced = CardMedia::where('url', $url)->exists()
            || LessonCard::where('media_url', $url)->exists();
        $path = $media->pathFromUrl($url);
        if (! $referenced && $path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return response()->json(['message' => 'تم حذف الوسيلة'], 200);
    }

    /** CardMedia/LessonCard carry no tenant_id: a card is ours when its level is visible through the tenant scope. */
    private static function cardInCurrentTenant(mixed $cardId): bool
    {
        $levelId = LessonCard::whereKey($cardId)->value('level_id');

        return $levelId !== null && Level::whereKey($levelId)->exists();
    }
}
