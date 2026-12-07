<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use OGame\Exceptions\Handler;
use OGame\Services\DiscordNotifier;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Cloudflare / Docker trusted-proxy IP resolution and Discord exception alert context + deduplication.
 */
class TrustedProxyAndAlertTest extends IsolatedAccountTestCase
{
    private const string WEBHOOK = 'https://discord.com/api/webhooks/123456789/test-token';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_test/client-ip', function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'secure' => $request->isSecure(),
            ]);
        });
    }

    public function testCloudflareConnectingIpIsResolvedBehindTrustedDockerProxy(): void
    {
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
        ])->withHeaders([
            'CF-Connecting-IP' => '203.0.113.42',
            'X-Forwarded-For' => '198.51.100.99, 203.0.113.42',
            'X-Forwarded-Proto' => 'https',
        ])->getJson('/_test/client-ip');

        $response->assertOk()->assertJson([
            'ip' => '203.0.113.42',
            'secure' => true,
        ]);
    }

    public function testForwardedForWorksBehindTrustedProxyWithoutCloudflareHeader(): void
    {
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.5',
        ])->withHeaders([
            'X-Forwarded-For' => '198.51.100.77',
            'X-Forwarded-Proto' => 'https',
        ])->getJson('/_test/client-ip');

        $response->assertOk()->assertJson([
            'ip' => '198.51.100.77',
            'secure' => true,
        ]);
    }

    public function testUntrustedPublicClientCannotSpoofForwardedOrCloudflareHeaders(): void
    {
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.10',
        ])->withHeaders([
            'CF-Connecting-IP' => '203.0.113.42',
            'X-Forwarded-For' => '203.0.113.42',
            'X-Forwarded-Proto' => 'https',
        ])->getJson('/_test/client-ip');

        $response->assertOk()->assertJson([
            'ip' => '198.51.100.10',
            'secure' => false,
        ]);
    }

    public function testDiscordExceptionAlertIncludesContextAndDeduplicatesWithinWindow(): void
    {
        Cache::flush();
        Http::fake();
        resolve(SettingsService::class)->set(DiscordNotifier::SETTING_KEY, self::WEBHOOK);

        $request = Request::create('/overview?secret=ignored', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.55']);
        $request->setUserResolver(fn () => auth()->user());

        $handler = resolve(Handler::class);
        $exception = new RuntimeException('boom-test-exception');

        // First occurrence posts to Discord with full context (and omits query string).
        $handler->render($request, $exception);
        // Second identical occurrence within the 10-minute window is suppressed.
        $handler->render($request, $exception);

        Http::assertSentCount(1);
        Http::assertSent(function ($sent): bool {
            $content = (string)($sent->data()['content'] ?? '');

            return str_contains($content, 'RuntimeException')
                && str_contains($content, 'boom-test-exception')
                && str_contains($content, 'GET /overview')
                && !str_contains($content, 'secret=ignored')
                && str_contains($content, '203.0.113.55');
        });
    }
}
