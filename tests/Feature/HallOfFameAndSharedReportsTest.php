<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for the in-game Hall of Fame leaderboard and signed shareable battle/espionage reports.
 */
class HallOfFameAndSharedReportsTest extends IsolatedAccountTestCase
{
    public function testHallOfFameListsBiggestBattlesAndDetailView(): void
    {
        $user = User::findOrFail($this->currentUserId);

        $bigBattle = new BattleReport();
        $bigBattle->planet_galaxy = 1;
        $bigBattle->planet_system = 55;
        $bigBattle->planet_position = 6;
        $bigBattle->planet_type = 1;
        $bigBattle->planet_user_id = $user->id;
        $bigBattle->general = ['moon_created' => true, 'moon_chance' => 20];
        $bigBattle->attacker = [
            'player_id' => $user->id,
            'resource_loss' => 400000,
            'units' => ['cruiser' => 30],
        ];
        $bigBattle->defender = [
            'player_id' => $user->id,
            'resource_loss' => 600000,
            'units' => ['light_fighter' => 100],
        ];
        $bigBattle->rounds = [['attacker_ships' => ['cruiser' => 15], 'defender_ships' => []]];
        $bigBattle->loot = ['percentage' => 50, 'metal' => 50000, 'crystal' => 25000, 'deuterium' => 10000];
        $bigBattle->debris = ['metal' => 180000, 'crystal' => 90000, 'deuterium' => 0];
        $bigBattle->repaired_defenses = [];
        $bigBattle->save();

        // Older battle (outside weekly scope)
        $oldBattle = new BattleReport();
        $oldBattle->planet_galaxy = 2;
        $oldBattle->planet_system = 99;
        $oldBattle->planet_position = 8;
        $oldBattle->planet_type = 1;
        $oldBattle->planet_user_id = $user->id;
        $oldBattle->attacker = ['player_id' => $user->id, 'resource_loss' => 100000, 'units' => []];
        $oldBattle->defender = ['player_id' => $user->id, 'resource_loss' => 50000, 'units' => []];
        $oldBattle->rounds = [];
        $oldBattle->loot = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $oldBattle->debris = ['metal' => 0, 'crystal' => 0];
        $oldBattle->repaired_defenses = [];
        $oldBattle->created_at = Date::now()->subDays(14);
        $oldBattle->save();

        // All-time lists both battles
        $allResponse = $this->get(route('halloffame.index'));
        $allResponse->assertStatus(200);
        $allResponse->assertSee('1,000,000');
        $allResponse->assertSee('[1:55:6]');
        $allResponse->assertSee('[2:99:8]');

        // Weekly lists only recent battle
        $weekResponse = $this->get(route('halloffame.index', ['scope' => 'week']));
        $weekResponse->assertStatus(200);
        $weekResponse->assertSee('[1:55:6]');
        $weekResponse->assertDontSee('[2:99:8]');

        // Detail view renders unit breakdown and signed share URL
        $detailResponse = $this->get(route('halloffame.show', ['battleReportId' => $bigBattle->id]));
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('1,000,000');
        $detailResponse->assertSee('Cruiser');
        $detailResponse->assertSee('/reports/battle/' . $bigBattle->id);
    }

    public function testSignedSharedBattleAndEspionageReportsWorkAndRejectTamperedLinks(): void
    {
        $user = User::findOrFail($this->currentUserId);

        $battle = new BattleReport();
        $battle->planet_galaxy = 3;
        $battle->planet_system = 12;
        $battle->planet_position = 4;
        $battle->planet_type = 1;
        $battle->planet_user_id = $user->id;
        $battle->attacker = ['player_id' => $user->id, 'resource_loss' => 120000, 'units' => ['cruiser' => 10]];
        $battle->defender = ['player_id' => $user->id, 'resource_loss' => 80000, 'units' => ['rocket_launcher' => 25]];
        $battle->rounds = [];
        $battle->loot = ['metal' => 10000, 'crystal' => 5000, 'deuterium' => 2000];
        $battle->debris = ['metal' => 30000, 'crystal' => 10000];
        $battle->repaired_defenses = [];
        $battle->save();

        $spy = new EspionageReport();
        $spy->planet_galaxy = 3;
        $spy->planet_system = 12;
        $spy->planet_position = 4;
        $spy->planet_type = 1;
        $spy->planet_user_id = $user->id;
        $spy->resources = ['metal' => 75000, 'crystal' => 40000, 'deuterium' => 15000, 'energy' => 1200];
        $spy->ships = ['small_cargo' => 12];
        $spy->defense = ['rocket_launcher' => 8];
        $spy->player_info = ['player_name' => $user->username];
        $spy->counter_espionage_chance = 5;
        $spy->save();

        // Unsigned / tampered URLs must be rejected (403).
        $this->get('/reports/battle/' . $battle->id)->assertStatus(403);
        $this->get('/reports/espionage/' . $spy->id)->assertStatus(403);

        // Signed URLs work even when logged out (e.g. opened from Discord).
        auth()->logout();

        $battleUrl = URL::signedRoute('reports.shared.battle', ['battleReport' => $battle->id]);
        $battleRes = $this->get($battleUrl);
        $battleRes->assertStatus(200);
        $battleRes->assertSee('[3:12:4]');
        $battleRes->assertSee('200,000');
        $battleRes->assertSee('Cruiser');

        $spyUrl = URL::signedRoute('reports.shared.espionage', ['espionageReport' => $spy->id]);
        $spyRes = $this->get($spyUrl);
        $spyRes->assertStatus(200);
        $spyRes->assertSee('[3:12:4]');
        $spyRes->assertSee('130,000');
        $spyRes->assertSee('Small Cargo');
    }
}
