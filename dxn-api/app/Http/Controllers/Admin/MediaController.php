<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardMedia;
use App\Models\LessonCard;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (! config('media.uploads_enabled', true)) {
            return response()->json(['message' => 'رفع الصور غير مفعّل على هذا الخادم'], 503);
        }

        $validated = $request->validate([
            // 50 MB ceiling here; images get the stricter 5 MB check below.
            'file' => 'required|file|max:51200',
            'card_id' => 'sometimes|required|exists:lesson_cards,id',
            'type' => 'sometimes|required|in:image,video',
        ]);

        $file = $validated['file'];
        $mime = $file->getMimeType();

        // Determine type: from request or auto-detect from MIME
        $type = $validated['type'] ?? (str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : null));
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'نوع الملف غير مدعوم. يرجى رفع صورة أو فيديو.']);
        }

        // Validate MIME matches declared type, and keep images at 5 MB while
        // allowing videos up to the 50 MB validation ceiling above.
        if ($type === 'image' && ! str_starts_with($mime, 'image/')) {
            throw ValidationException::withMessages(['file' => 'الملف المرفق ليس صورة']);
        }
        if ($type === 'image' && $file->getSize() > 5120 * 1024) {
            throw ValidationException::withMessages(['file' => 'حجم الصورة يتجاوز 5 ميجابايت']);
        }
        if ($type === 'video' && ! str_starts_with($mime, 'video/')) {
            throw ValidationException::withMessages(['file' => 'الملف المرفق ليس فيديو']);
        }

        $path = $file->store('media', 'public');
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
}
