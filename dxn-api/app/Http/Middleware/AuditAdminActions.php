<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records every mutating admin request (who, what, result, IP) so changes to users,
 * content and settings can be traced after the fact.
 */
class AuditAdminActions
{
    private const MAX_BYTES = 64 * 1024;

    private const MUTATING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** Request keys that must never be written to the audit trail. */
    private const REDACTED = ['password', 'password_confirmation', 'current_password', 'currentPassword', 'newPassword', 'manager_password', 'token'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $actor = $request->user();
        if ($actor === null || ! in_array($request->method(), self::MUTATING, true)) {
            return $response;
        }

        $route = $request->route();
        $parameters = $route?->parameters() ?? [];
        $targetId = null;
        foreach ($parameters as $value) {
            if (is_scalar($value)) {
                $targetId = mb_substr((string) $value, 0, 64);
                break;
            }
        }

        AuditLog::create([
            'actor_id' => $actor->id,
            'method' => $request->method(),
            'path' => mb_substr($request->path(), 0, 255),
            'route' => $route ? mb_substr($route->uri(), 0, 255) : null,
            'target_id' => $targetId,
            // A whole imported section would bloat the log; its size is enough.
            'payload' => strlen($request->getContent()) > self::MAX_BYTES
                ? ['omitted' => strlen($request->getContent()).' bytes']
                : $this->sanitize($request->all()),
            'status' => $response->getStatusCode(),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return $response;
    }

    /**
     * Keep only JSON-safe values: redact secrets, and replace uploaded files or other
     * objects with a placeholder so a media upload cannot break the audit write.
     */
    private function sanitize(mixed $value): mixed
    {
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $key => $item) {
                $clean[$key] = in_array($key, self::REDACTED, true) ? '[redacted]' : $this->sanitize($item);
            }

            return $clean;
        }

        if (is_string($value)) {
            return mb_substr($value, 0, 2000);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return is_object($value) ? '[object '.class_basename($value).']' : '['.gettype($value).']';
    }
}
