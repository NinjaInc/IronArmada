<?php

namespace Tests\Feature;

use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\BattleReport;
use OGame\Models\Highscore;
use OGame\Models\ImportExportOffer;
use OGame\Models\User;
use OGame\Models\UserAchievement;
use OGame\Models\UserDirective;
use OGame\Services\AchievementService;
use Tests\IsolatedAccountTestCase;

class CommanderProfileTest extends IsolatedAccountTestCase
{
    public function testSelfAndPublicCommanderProfileAggregatesCareerStats(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        $alliance = Alliance::create([
            'alliance_tag' => 'CMD',
            'alliance_name' => 'Command Fleet',
            'founder_user_id' => $user->id,
            'alliance_class' => AllianceClass::WARRIORS->value,
        ]);
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $user->id,
            'joined_at' => now(),
        ]);
        User::where('id', $user->id)->update(['alliance_id' => $alliance->id]);

        $opponent = User::factory()->create(['username' => 'RivalAdmiral']);

        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 12;
        $report->planet_position = 4;
        $report->planet_type = 1;
        $report->planet_user_id = $opponent->id;
        $report->general = ['moon_created' => true, 'moon_chance' => 20];
        $report->attacker = ['player_id' => $user->id, 'resource_loss' => 100000, 'units' => ['battle_ship' => 50]];
        $report->defender = ['player_id' => $opponent->id, 'resource_loss' => 750000, 'units' => ['cruiser' => 30]];
        $report->loot = ['metal' => 120000, 'crystal' => 60000, 'deuterium' => 20000];
        $report->debris = ['metal' => 150000, 'crystal' => 100000, 'deuterium' => 0];
        $report->rounds = [['attacker_ships' => ['battle_ship' => 45], 'defender_ships' => []]];
        $report->save();

        UserDirective::create([
            'user_id' => $user->id,
            'directive_key' => 'daily_build',
            'period_key' => '2026-12-19',
            'period_start' => time(),
            'baseline' => 0,
            'claimed' => true,
        ]);

        ImportExportOffer::create([
            'user_id' => $user->id,
            'offer_date' => '2026-12-19',
            'tier' => ImportExportOffer::TIER_GOLD,
            'cost_units' => 100000,
            'reward_type' => ImportExportOffer::REWARD_DARK_MATTER,
            'reward_payload' => ['dark_matter' => 15000],
            'status' => ImportExportOffer::STATUS_CLAIMED,
        ]);

        $resp = $this->get('/profile');
        $resp->assertStatus(200);
        $resp->assertSee($user->username);
        $resp->assertSee('[CMD]');
        $resp->assertSee('General');
        $resp->assertSee('750,000'); // enemy destroyed
        $resp->assertSee('200,000'); // loot plundered
        $resp->assertSee('RivalAdmiral');
        $resp->assertSee('/hall-of-fame/' . $report->id, false);
        $resp->assertSee(__('t_ingame.medals.title'));
        $resp->assertSee(__('t_ingame.medals.first_blood_name'));

        // Public profile route for another player loads, never exposes their planet coordinates,
        // and never shows medal claim controls for another commander.
        $publicResp = $this->get('/profile/' . $opponent->id);
        $publicResp->assertStatus(200);
        $publicResp->assertSee('RivalAdmiral');
        $publicResp->assertDontSee('[1:12:4]');
        $publicResp->assertDontSee(route('profile.medals.claim'), false);
    }

    public function testServiceMedalsUnlockPersistAndClaimDarkMatterOnce(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $initialDm = (int)$user->dark_matter;
        $opponent = User::factory()->create(['username' => 'TargetBaron']);

        // Create conditions that unlock First Blood, Lunar Architect, and Deep Space Explorer.
        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 20;
        $report->planet_position = 6;
        $report->planet_type = 1;
        $report->planet_user_id = $opponent->id;
        $report->general = ['moon_created' => true, 'moon_chance' => 20];
        $report->attacker = ['player_id' => $user->id, 'resource_loss' => 10000, 'units' => ['cruiser' => 25]];
        $report->defender = ['player_id' => $opponent->id, 'resource_loss' => 250000, 'units' => ['light_fighter' => 40]];
        $report->loot = ['metal' => 50000, 'crystal' => 25000, 'deuterium' => 5000];
        $report->debris = ['metal' => 50000, 'crystal' => 20000, 'deuterium' => 0];
        $report->rounds = [['attacker_ships' => ['cruiser' => 24], 'defender_ships' => []]];
        $report->save();

        $this->playerSetResearchLevel('astrophysics', 5);

        // Visiting own profile syncs and persists unlocked medals.
        $resp = $this->get('/profile');
        $resp->assertStatus(200);
        $resp->assertSee(route('profile.medals.claim'), false);
        $resp->assertSee(route('profile.medals.claim_all'), false);

        $this->assertDatabaseHas('user_achievements', [
            'user_id' => $user->id,
            'achievement_key' => 'first_blood',
        ]);
        $this->assertDatabaseHas('user_achievements', [
            'user_id' => $user->id,
            'achievement_key' => 'lunar_architect',
        ]);
        $this->assertDatabaseHas('user_achievements', [
            'user_id' => $user->id,
            'achievement_key' => 'deep_space_explorer',
        ]);

        // Claiming a locked medal fails cleanly without granting Dark Matter.
        $this->post(route('profile.medals.claim'), ['achievement_key' => 'galactic_scourge'])
            ->assertRedirect(route('profile.self'))
            ->assertSessionHas('error');
        $this->assertEquals($initialDm, (int)User::where('id', $user->id)->value('dark_matter'));

        // Claim a single unlocked medal (First Blood = 500 DM).
        $firstBloodDm = AchievementService::DEFINITIONS['first_blood']['reward_dm'];
        $this->post(route('profile.medals.claim'), ['achievement_key' => 'first_blood'])
            ->assertRedirect(route('profile.self'))
            ->assertSessionHas('success');
        $this->assertEquals($initialDm + $firstBloodDm, (int)User::where('id', $user->id)->value('dark_matter'));

        // Attempting to claim the same medal twice is rejected.
        $this->post(route('profile.medals.claim'), ['achievement_key' => 'first_blood'])
            ->assertRedirect(route('profile.self'))
            ->assertSessionHas('error');
        $this->assertEquals($initialDm + $firstBloodDm, (int)User::where('id', $user->id)->value('dark_matter'));

        // Claim all remaining unlocked medals in one atomic request.
        $unclaimedKeys = UserAchievement::where('user_id', $user->id)
            ->whereNull('reward_claimed_at')
            ->pluck('achievement_key')
            ->all();
        $expectedRemainingDm = 0;
        foreach ($unclaimedKeys as $key) {
            $expectedRemainingDm += AchievementService::DEFINITIONS[$key]['reward_dm'];
        }
        $this->assertGreaterThan(0, $expectedRemainingDm);

        $this->post(route('profile.medals.claim_all'))
            ->assertRedirect(route('profile.self'))
            ->assertSessionHas('success');
        $this->assertEquals($initialDm + $firstBloodDm + $expectedRemainingDm, (int)User::where('id', $user->id)->value('dark_matter'));

        // Calling Claim All again with nothing left returns an error flash.
        $this->post(route('profile.medals.claim_all'))
            ->assertRedirect(route('profile.self'))
            ->assertSessionHas('error');
    }

    public function testClickableCommanderProfileLinksRenderAcrossGameViews(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $coords = $this->planetService->getPlanetCoordinates();

        // Ensure current user has a highscore record so the Highscore table renders them.
        Highscore::updateOrCreate(
            ['player_id' => $user->id],
            [
                'general' => 5000,
                'general_rank' => 1,
                'economy' => 2500,
                'economy_rank' => 1,
                'research' => 1500,
                'research_rank' => 1,
                'military' => 1000,
                'military_rank' => 1,
            ],
        );

        $expectedProfileUrl = route('profile.show', ['userId' => $user->id]);

        // 1. Highscore AJAX player list links player name to Commander Profile.
        $hsResp = $this->post(route('highscore.ajax'), ['category' => 1, 'type' => 0, 'page' => 1]);
        $hsResp->assertStatus(200);
        $hsResp->assertSee($expectedProfileUrl, false);

        // 2. Galaxy AJAX response includes profile link in player tooltip actions.
        $galaxyResp = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);
        $galaxyResp->assertStatus(200);
        $galaxyContent = $galaxyResp->json('system.galaxyContent');
        $this->assertIsArray($galaxyContent);
        $foundProfileAction = false;
        foreach ($galaxyContent as $row) {
            if (($row['player']['playerId'] ?? null) === $user->id) {
                $this->assertSame($expectedProfileUrl, $row['player']['actions']['profile']['link'] ?? null);
                $foundProfileAction = true;
            }
        }
        $this->assertTrue($foundProfileAction, 'Expected Galaxy AJAX payload to contain profile action for planet owner.');

        // 3. Alliance overview member list links member usernames to Commander Profile.
        $alliance = Alliance::create([
            'alliance_tag' => 'PRFL',
            'alliance_name' => 'Profile Alliance',
            'founder_user_id' => $user->id,
        ]);
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $user->id,
            'joined_at' => now(),
        ]);
        User::where('id', $user->id)->update(['alliance_id' => $alliance->id]);

        $allyResp = $this->get(route('alliance.ajax.overview'));
        $allyResp->assertStatus(200);
        $allyHtml = (string)($allyResp->json('content')['alliance/alliance_overview'] ?? '');
        $this->assertStringContainsString($expectedProfileUrl, $allyHtml);

        // 4. Hall of Fame index and detail views link combatants to Commander Profile.
        $rival = User::factory()->create(['username' => 'HoFRival']);
        $rivalProfileUrl = route('profile.show', ['userId' => $rival->id]);

        $report = new BattleReport();
        $report->planet_galaxy = $coords->galaxy;
        $report->planet_system = $coords->system;
        $report->planet_position = $coords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $rival->id;
        $report->general = ['moon_created' => false, 'moon_chance' => 0];
        $report->attacker = ['player_id' => $user->id, 'resource_loss' => 500000, 'units' => ['battle_ship' => 40]];
        $report->defender = ['player_id' => $rival->id, 'resource_loss' => 900000, 'units' => ['cruiser' => 60]];
        $report->loot = ['metal' => 10000, 'crystal' => 10000, 'deuterium' => 0];
        $report->debris = ['metal' => 200000, 'crystal' => 100000, 'deuterium' => 0];
        $report->rounds = [];
        $report->save();

        $this->get(route('halloffame.index'))
            ->assertStatus(200)
            ->assertSee($expectedProfileUrl, false)
            ->assertSee($rivalProfileUrl, false);

        $this->get(route('halloffame.show', ['battleReportId' => $report->id]))
            ->assertStatus(200)
            ->assertSee($expectedProfileUrl, false)
            ->assertSee($rivalProfileUrl, false);
    }
}
