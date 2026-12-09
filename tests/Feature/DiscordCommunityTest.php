<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use OGame\Models\Auction;
use OGame\Models\BattleReport;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\DiscordCommunityService;
use OGame\Services\DiscordNotifier;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Discord Hall of Fame battle announcements and the weekly universe digest.
 */
class DiscordCommunityTest extends IsolatedAccountTestCase
{
    private const WEBHOOK = 'https://discord.com/api/webhooks/1234567890/abcdefghijklmnopqrstuvwxyz';

    public function testHallOfFameBattlePostsToDiscordWhenAboveThreshold(): void
    {
        Http::fake([self::WEBHOOK => Http::response('', 204)]);
        $settings = resolve(SettingsService::class);
        $settings->set(DiscordNotifier::SETTING_KEY, self::WEBHOOK);
        $settings->set(DiscordCommunityService::HOF_ENABLED_KEY, 1);
        $settings->set(DiscordCommunityService::HOF_MIN_LOSS_KEY, 500000);

        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 42;
        $report->planet_position = 7;
        $report->planet_type = 1;
        $report->general = ['moon_created' => true];
        $report->attacker = ['player_id' => $this->currentUserId, 'resource_loss' => 250000];
        $report->defender = ['player_id' => $this->currentUserId, 'resource_loss' => 450000];
        $report->loot = ['percentage' => 50, 'metal' => 100000, 'crystal' => 50000, 'deuterium' => 25000];
        $report->debris = ['metal' => 150000, 'crystal' => 60000, 'deuterium' => 0];

        $posted = resolve(DiscordCommunityService::class)->announceBattleIfHallOfFame(
            $report,
            'CommanderAlpha',
            'CommanderBeta',
            true,
        );

        $this->assertTrue($posted);
        Http::assertSent(function (HttpRequest $request): bool {
            $content = (string)($request->data()['content'] ?? '');

            return $request->url() === self::WEBHOOK
                && str_contains($content, 'Hall of Fame Battle')
                && str_contains($content, '[1:42:7]')
                && str_contains($content, 'CommanderAlpha')
                && str_contains($content, 'CommanderBeta')
                && str_contains($content, '700,000')
                && str_contains($content, 'new moon formed');
        });
    }

    public function testHallOfFameSkipsSmallBattlesBotOnlyBattlesAndWhenDisabled(): void
    {
        Http::fake([self::WEBHOOK => Http::response('', 204)]);
        $settings = resolve(SettingsService::class);
        $settings->set(DiscordNotifier::SETTING_KEY, self::WEBHOOK);
        $settings->set(DiscordCommunityService::HOF_MIN_LOSS_KEY, 500000);

        $service = resolve(DiscordCommunityService::class);

        // 1. Below threshold
        $smallReport = new BattleReport();
        $smallReport->planet_galaxy = 1;
        $smallReport->planet_system = 1;
        $smallReport->planet_position = 1;
        $smallReport->attacker = ['resource_loss' => 10000];
        $smallReport->defender = ['resource_loss' => 20000];
        $this->assertFalse($service->announceBattleIfHallOfFame($smallReport, 'A', 'B', true));

        // 2. Above threshold, but bot-vs-bot (involvesHuman = false)
        $bigReport = new BattleReport();
        $bigReport->planet_galaxy = 1;
        $bigReport->planet_system = 1;
        $bigReport->planet_position = 2;
        $bigReport->attacker = ['resource_loss' => 600000];
        $bigReport->defender = ['resource_loss' => 400000];
        $this->assertFalse($service->announceBattleIfHallOfFame($bigReport, 'BotA', 'BotB', false));

        // 3. Disabled setting
        $settings->set(DiscordCommunityService::HOF_ENABLED_KEY, 0);
        $this->assertFalse($service->announceBattleIfHallOfFame($bigReport, 'HumanA', 'HumanB', true));

        Http::assertNothingSent();
    }

    public function testWeeklyDigestCommandSendsLeaderboardBattlesAndAuctions(): void
    {
        Http::fake([self::WEBHOOK => Http::response('', 204)]);
        $settings = resolve(SettingsService::class);
        $settings->set(DiscordNotifier::SETTING_KEY, self::WEBHOOK);
        $settings->set(DiscordCommunityService::WEEKLY_DIGEST_ENABLED_KEY, 1);

        $user = User::findOrFail($this->currentUserId);
        Highscore::updateOrCreate(
            ['player_id' => $user->id],
            [
                'general' => 12345,
                'economy' => 8000,
                'research' => 2000,
                'military' => 2345,
                'general_rank' => 1,
                'economy_rank' => 1,
                'research_rank' => 1,
                'military_rank' => 1,
            ]
        );

        $battle = new BattleReport();
        $battle->planet_galaxy = 2;
        $battle->planet_system = 100;
        $battle->planet_position = 8;
        $battle->planet_type = 1;
        $battle->planet_user_id = $user->id;
        $battle->attacker = ['player_id' => $user->id, 'resource_loss' => 300000];
        $battle->defender = ['player_id' => $user->id, 'resource_loss' => 500000];
        $battle->rounds = [];
        $battle->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $battle->debris = ['metal' => 0, 'crystal' => 0];
        $battle->repaired_defenses = [];
        $battle->save();

        $now = (int)Date::now()->timestamp;
        Auction::create([
            'auction_date' => Date::now()->format('Y-m-d'),
            'status' => Auction::STATUS_SETTLED,
            'lot_key' => 'metal_crate',
            'lot_payload' => ['metal' => 50000],
            'starting_bid' => 100,
            'min_increment_abs' => 50,
            'min_increment_pct' => 5,
            'current_bid' => 2500,
            'leader_user_id' => $user->id,
            'bid_count' => 3,
            'starts_at' => $now - 3600,
            'ends_at' => $now - 60,
            'original_ends_at' => $now - 60,
            'extension_count' => 0,
            'final_call_sent' => true,
            'settled_at' => $now - 30,
            'winner_user_id' => $user->id,
            'final_price' => 2500,
        ]);

        $this->assertSame(0, Artisan::call('ogamex:discord:weekly-digest'));

        Http::assertSent(function (HttpRequest $request) use ($user): bool {
            $content = (string)($request->data()['content'] ?? '');

            return $request->url() === self::WEBHOOK
                && str_contains($content, 'Weekly Universe Digest')
                && str_contains($content, $user->username)
                && str_contains($content, '12,345')
                && str_contains($content, '[2:100:8]')
                && str_contains($content, '800,000')
                && str_contains($content, '2,500 DM');
        });
    }

    public function testWeeklyDigestRespectsDisableSwitchUnlessForced(): void
    {
        Http::fake([self::WEBHOOK => Http::response('', 204)]);
        $settings = resolve(SettingsService::class);
        $settings->set(DiscordNotifier::SETTING_KEY, self::WEBHOOK);
        $settings->set(DiscordCommunityService::WEEKLY_DIGEST_ENABLED_KEY, 0);

        $this->assertSame(0, Artisan::call('ogamex:discord:weekly-digest'));
        Http::assertNothingSent();

        $this->assertSame(0, Artisan::call('ogamex:discord:weekly-digest', ['--force' => true]));
        Http::assertSentCount(1);
    }
}
