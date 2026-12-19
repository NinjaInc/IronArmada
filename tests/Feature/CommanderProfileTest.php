<?php

namespace Tests\Feature;

use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\BattleReport;
use OGame\Models\ImportExportOffer;
use OGame\Models\User;
use OGame\Models\UserDirective;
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

        // Public profile route for another player loads and never exposes their planet coordinates.
        $publicResp = $this->get('/profile/' . $opponent->id);
        $publicResp->assertStatus(200);
        $publicResp->assertSee('RivalAdmiral');
        $publicResp->assertDontSee('[1:12:4]');
    }
}
