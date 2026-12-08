<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use OGame\Models\AdminAuditLog;
use OGame\Models\User;
use Throwable;

class Admin
{
    /** Substrings in input keys whose values must never be stored in the audit log. */
    private const array REDACTED_KEY_FRAGMENTS = ['token', 'password', 'secret', 'webhook', 'key'];

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @param string|null $guard
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string|null $guard = null)
    {
        $user = Auth::user();
        if ($user !== null && !$user->hasRole('admin')) {
            return redirect('/overview');
        }

        $response = $next($request);

        if ($user instanceof User && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $this->recordAudit($request, $user);
        }

        return $response;
    }

    private function recordAudit(Request $request, User $user): void
    {
        try {
            $routeName = $request->route()?->getName();
            $action = is_string($routeName) && $routeName !== '' ? $routeName : $request->path();

            AdminAuditLog::create([
                'user_id' => $user->id,
                'username' => mb_substr($user->username, 0, 64),
                'action' => mb_substr($action, 0, 120),
                'method' => mb_substr($request->method(), 0, 10),
                'path' => mb_substr('/' . ltrim($request->path(), '/'), 0, 255),
                'ip' => $request->ip(),
                'summary' => $this->buildSummary($request),
                'created_at' => Date::now(),
            ]);
        } catch (Throwable) {
            // Never break an admin request if audit logging fails (e.g. before migration runs).
        }
    }

    private function buildSummary(Request $request): string|null
    {
        $parts = [];
        foreach ($request->except(['_token', '_method']) as $key => $value) {
            $keyStr = (string)$key;
            if ($this->isSensitiveKey($keyStr)) {
                $parts[] = $keyStr . '=[redacted]';
                continue;
            }
            if (is_scalar($value)) {
                $parts[] = $keyStr . '=' . mb_substr((string)$value, 0, 80);
            } elseif (is_array($value)) {
                $parts[] = $keyStr . '=[' . count($value) . ' items]';
            }
        }

        if ($parts === []) {
            return null;
        }

        return mb_substr(implode(', ', $parts), 0, 1000);
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::REDACTED_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
