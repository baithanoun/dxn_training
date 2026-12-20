<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SectionImportRequest;
use App\Models\Section;
use App\Services\ContentCopier;
use Illuminate\Http\JsonResponse;

/** Moves whole sections as JSON files: export, import, and the ready-made files in resources/templates. */
class SectionTransferController extends Controller
{
    public function __construct(private ContentCopier $copier) {}

    public function export(string $id): JsonResponse
    {
        return response()->json($this->copier->export(Section::findOrFail($id)));
    }

    public function import(SectionImportRequest $request): JsonResponse
    {
        return $this->created($request->validated('section'));
    }

    public function templates(): JsonResponse
    {
        return response()->json(array_map(function (string $file) {
            $section = self::read($file)['section'];

            return [
                'id' => basename($file, '.json'),
                'title' => $section['title'],
                'description' => $section['description'] ?? '',
                'levels' => array_sum(array_map(fn ($s) => count($s['levels']), $section['skills'])),
            ];
        }, self::files()));
    }

    public function useTemplate(string $id): JsonResponse
    {
        // Matching against the real list keeps the id from ever becoming a path.
        $file = collect(self::files())->first(fn (string $f) => basename($f, '.json') === $id);
        abort_if($file === null, 404);

        return $this->created(self::read($file)['section']);
    }

    private function created(array $data): JsonResponse
    {
        $result = $this->copier->import($data);

        return response()->json([
            'sectionId' => (string) $result['section']->id,
            'title' => $result['section']->title,
            'skippedMedia' => $result['skippedMedia'],
        ], 201);
    }

    /** @return list<string> */
    private static function files(): array
    {
        return glob(resource_path('templates/*.json')) ?: [];
    }

    private static function read(string $file): array
    {
        return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
