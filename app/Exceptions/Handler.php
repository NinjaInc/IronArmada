<?php

namespace OGame\Exceptions;

use Exception;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use OGame\Models\User;
use OGame\Services\DiscordNotifier;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Handler extends ExceptionHandler
{
    /** Suppress identical exception alerts for this many seconds to avoid flooding Discord. */
    private const int DEDUPE_TTL_SECONDS = 600;

    private static string|null $cachedCommitSha = null;

    /**
     * Taps into the render function allowing us to send to discord.
     *
     * @param  Request  $request
     *
     * @throws Throwable
     */
    public function render($request, Exception|Throwable $e): Response
    {
        $this->sendToDiscord($e, $request);

        return parent::render($request, $e);
    }

    /**
     * Send error to Discord, if webhook setup, with request context and deduplication.
     */
    protected function sendToDiscord(Throwable $e, Request|null $request = null): void
    {
        $webhook = DiscordNotifier::webhookUrl();
        if ($webhook === '' || !$this->shouldReport($e)) {
            return;
        }

        $suppressed = $this->checkDeduplication($e);
        if ($suppressed === null) {
            return;
        }

        $message = $this->formatDiscordMessage($e, $request, $suppressed);

        try {
            resolve(DiscordNotifier::class)->send($message);
        } catch (Throwable) {
            // never let alerting break error rendering
        }
    }

    /**
     * Deduplicate identical exceptions (same class, file, line) for DEDUPE_TTL_SECONDS.
     *
     * Returns null when the alert should be suppressed, or the count of repeats suppressed since
     * the previous alert when it should be sent.
     */
    private function checkDeduplication(Throwable $e): int|null
    {
        $fingerprint = sha1($e::class . '|' . $e->getFile() . '|' . $e->getLine());
        $lockKey = 'discord_exception_alert:' . $fingerprint;
        $countKey = $lockKey . ':suppressed';

        try {
            if (!Cache::add($lockKey, 1, self::DEDUPE_TTL_SECONDS)) {
                $current = (int)Cache::get($countKey, 0);
                Cache::put($countKey, $current + 1, self::DEDUPE_TTL_SECONDS * 2);

                return null;
            }

            $suppressed = (int)Cache::get($countKey, 0);
            Cache::forget($countKey);

            return $suppressed;
        } catch (Throwable) {
            // If cache is unavailable, still allow the alert through.
            return 0;
        }
    }

    /**
     * Format a compact, Discord-safe exception summary with request, user, IP, and commit context.
     */
    private function formatDiscordMessage(Throwable $e, Request|null $request, int $suppressed): string
    {
        $stackTrace = explode("\n", $e->getTraceAsString());
        $limitedStackTrace = implode("\n", array_slice($stackTrace, 0, 3));

        $lines = [
            'Class: ' . $e::class,
            'Message: ' . $e->getMessage(),
            sprintf('File: %s (Line: %d)', $e->getFile(), $e->getLine()),
        ];

        if ($request !== null) {
            $user = $request->user();
            $userLabel = $user instanceof User
                ? '#' . $user->id . ' ' . $user->username
                : 'guest';
            $lines[] = sprintf('Request: %s /%s', $request->method(), ltrim($request->path(), '/'));
            $lines[] = sprintf('User: %s | IP: %s', $userLabel, $request->ip() ?? 'unknown');
        }

        $sha = $this->resolveCommitSha();
        if ($sha !== '') {
            $lines[] = 'Commit: ' . $sha;
        }

        $lines[] = "Stack Trace:\n" . $limitedStackTrace;

        $header = sprintf('🚨 **Exception in %s environment**', app()->environment());
        if ($suppressed > 0) {
            $header .= sprintf(' (+%d suppressed in previous window)', $suppressed);
        }

        $body = mb_substr(implode("\n", $lines), 0, 1750);

        return $header . "\n```\n" . $body . "\n```";
    }

    /**
     * Read the short git commit SHA from .git/HEAD without spawning a subprocess.
     */
    private function resolveCommitSha(): string
    {
        if (self::$cachedCommitSha !== null) {
            return self::$cachedCommitSha;
        }

        $sha = '';
        try {
            $headPath = base_path('.git/HEAD');
            if (is_file($headPath)) {
                $head = trim((string)file_get_contents($headPath));
                if (str_starts_with($head, 'ref: ')) {
                    $refPath = base_path('.git/' . trim(substr($head, 5)));
                    if (is_file($refPath)) {
                        $sha = substr(trim((string)file_get_contents($refPath)), 0, 7);
                    }
                } elseif ($head !== '') {
                    $sha = substr($head, 0, 7);
                }
            }
        } catch (Throwable) {
            $sha = '';
        }

        return self::$cachedCommitSha = $sha;
    }
}
