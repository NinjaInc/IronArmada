<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\SettingsService;
use OGame\Services\UniverseEventService;
use Tests\IsolatedAccountTestCase;

class UniverseEventsTest extends IsolatedAccountTestCase
{
    public function testAdminCanActivateAnnounceAndStopUniverseEvent(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        $adminUser = User::findOrFail($this->currentUserId);
        $adminUser->assignRole('admin');

        $settings = app(SettingsService::class);
        $settings->set('discord_webhook_url', 'https://discord.com/api/webhooks/123456/testtoken');

        $this->get('/admin/events')
            ->assertStatus(200)
            ->assertSee('Universe Events');

        $this->post('/admin/events', [
            'enabled' => '1',
            'title' => 'Weekend Armada Surge',
            'duration_hours' => 48,
            'expedition_mult' => 2,
            'debris_bonus_pct' => 20,
            'directive_mult' => 2,
            'announce_discord' => '1',
        ])->assertRedirect(route('admin.events.index'));

        $eventService = app(UniverseEventService::class);
        $this->assertTrue($eventService->isActive());
        $this->assertEquals(2.0, $eventService->getExpeditionMultiplier());
        $this->assertEquals(20, $eventService->getDebrisBonusPercentage());
        $this->assertEquals(2.0, $eventService->getDirectiveRewardMultiplier());

        // HUD banner shows on normal in-game pages while event is active.
        $this->get('/overview')
            ->assertStatus(200)
            ->assertSee('Weekend Armada Surge')
            ->assertSee('2x Expedition Finds')
            ->assertSee('+20% Debris Field')
            ->assertSee('2x Directives DM');

        // Discord announcement was posted.
        Http::assertSent(static function ($request): bool {
            return str_contains((string)$request['content'], 'Weekend Armada Surge');
        });

        // Directive DM rewards are doubled while active.
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $directives = app(DirectiveService::class)->forPlayer($player);
        $this->assertNotEmpty($directives);
        $dailyBuild = collect($directives)->firstWhere('key', 'daily_build');
        $this->assertNotNull($dailyBuild);
        $this->assertEquals(DirectiveService::DEFINITIONS['daily_build']['reward'] * 2, $dailyBuild['reward']);

        // Stopping the event immediately disables bonuses and hides the HUD banner.
        $this->post('/admin/events/stop')->assertRedirect(route('admin.events.index'));
        $this->assertFalse($eventService->isActive());
        $this->assertEquals(1.0, $eventService->getExpeditionMultiplier());
        $this->assertEquals(0, $eventService->getDebrisBonusPercentage());

        $this->get('/overview')
            ->assertStatus(200)
            ->assertDontSee('ia-universe-event-banner');
    }

    public function testExpiredUniverseEventAutomaticallyDeactivates(): void
    {
        $settings = app(SettingsService::class);
        $settings->set(UniverseEventService::KEY_ENABLED, '1');
        $settings->set(UniverseEventService::KEY_TITLE, 'Expired Surge');
        $settings->set(UniverseEventService::KEY_ENDS_AT, (int)now()->subHour()->timestamp);
        $settings->set(UniverseEventService::KEY_EXPEDITION_MULT, '2');

        $eventService = app(UniverseEventService::class);
        $this->assertFalse($eventService->isActive());
        $this->assertNull($eventService->getActiveSummary());
        $this->assertEquals(1.0, $eventService->getExpeditionMultiplier());
    }
}
