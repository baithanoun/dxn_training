<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Only actions by this tenant's users (the actor relation is tenant-scoped).
        $query = AuditLog::query()->whereHas('actor')->with('actor:id,name');

        if ($actorId = $request->input('actorId')) {
            $query->where('actor_id', $actorId);
        }
        if ($path = $request->input('path')) {
            $query->where('path', 'like', '%'.$path.'%');
        }

        $perPage = min((int) $request->input('perPage', 50), 100);
        $page = (int) $request->input('page', 1);
        $paginator = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        $data = collect($paginator->items())->map(fn (AuditLog $log): array => [
            'id' => (string) $log->id,
            'actorId' => $log->actor_id === null ? null : (string) $log->actor_id,
            'actorName' => $log->actor?->name,
            'method' => $log->method,
            'path' => $log->path,
            'route' => $log->route,
            'targetId' => $log->target_id,
            'payload' => $log->payload,
            'status' => $log->status,
            'ip' => $log->ip,
            'createdAt' => $log->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'lastPage' => $paginator->lastPage(),
            ],
        ]);
    }
}
