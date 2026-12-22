<?php

namespace Tests\Feature;

use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

class CombatSimulatorTest extends IsolatedAccountTestCase
{
    public function testSimulatorPageLoadsWithPlayerTechDefaults(): void
    {
        $this->playerSetResearchLevel('weapon_technology', 8);
        $this->playerSetResearchLevel('shielding_technology', 7);
        $this->playerSetResearchLevel('armor_technology', 9);
        $this->playerSetResearchLevel('hyperspace_technology', 5);

        $response = $this->get('/simulator');

        $response->assertStatus(200);
        $response->assertSee('Combat Simulator');
        $response->assertSee('value="8"', false);
        $response->assertSee('value="7"', false);
        $response->assertSee('value="9"', false);
    }

    public function testSimulatorRequiresAtLeastOneAttackerShip(): void
    {
        $response = $this->postJson('/simulator/run', [
            'attacker_units' => [],
            'defender_ships' => ['light_fighter' => 10],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'error');
    }

    public function testSimulatorRunsBattleAndDoesNotMutatePlanetState(): void
    {
        $metalBefore = $this->planetService->metal()->get();

        $response = $this->postJson('/simulator/run', [
            'iterations' => 2,
            'attacker_weapon' => 10,
            'attacker_shield' => 10,
            'attacker_armor' => 10,
            'attacker_hyperspace' => 5,
            'attacker_units' => [
                'battle_ship' => 25,
                'large_cargo' => 10,
            ],
            'defender_weapon' => 2,
            'defender_shield' => 2,
            'defender_armor' => 2,
            'defender_metal' => 100000,
            'defender_crystal' => 60000,
            'defender_deuterium' => 20000,
            'defender_ships' => [
                'light_fighter' => 10,
            ],
            'defender_defenses' => [
                'rocket_launcher' => 15,
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('result.iterations', 2);
        $response->assertJsonPath('result.outcomes.attacker_win_pct', 100);

        $result = $response->json('result');
        $this->assertGreaterThan(0, $result['loot']['total']);
        $this->assertGreaterThan(0, $result['debris']['total']);
        $this->assertGreaterThanOrEqual(1, $result['debris']['recyclers_needed']);
        $this->assertNotEmpty($result['attacker_breakdown']);
        $this->assertNotEmpty($result['defender_breakdown']);
        $this->assertNotEmpty($result['sample_rounds']);

        // Confirm real planet state was untouched.
        $this->planetService->reloadPlanet();
        $this->assertEquals($metalBefore, $this->planetService->metal()->get());
    }

    public function testSimulatorPrefillsOwnedEspionageReport(): void
    {
        $targetUser = User::factory()->create(['username' => 'SimTargetCmdr']);

        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 42;
        $report->planet_position = 7;
        $report->planet_type = 1;
        $report->planet_user_id = $targetUser->id;
        $report->player_info = ['player_name' => $targetUser->username];
        $report->resources = ['metal' => 123456, 'crystal' => 65432, 'deuterium' => 11111, 'energy' => 500];
        $report->ships = ['cruiser' => 14];
        $report->defense = ['plasma_turret' => 4];
        $report->research = ['weapon_technology' => 11, 'shielding_technology' => 10, 'armor_technology' => 12];
        $report->save();

        $msg = new Message();
        $msg->user_id = $this->currentUserId;
        $msg->key = 'espionage_report';
        $msg->espionage_report_id = $report->id;
        $msg->save();

        $response = $this->get('/simulator?espionage_report=' . $report->id);

        $response->assertStatus(200);
        $response->assertSee('SimTargetCmdr [1:42:7]');
        $response->assertSee('value="123456"', false);
        $response->assertSee('value="14"', false);
        $response->assertSee('value="4"', false);
        $response->assertSee('value="11"', false);
    }

    public function testSimulatorDoesNotLeakOtherPlayersEspionageReport(): void
    {
        $otherPlayer = User::factory()->create(['username' => 'SecretSpyOwner']);
        $targetUser = User::factory()->create(['username' => 'SecretTarget']);

        $report = new EspionageReport();
        $report->planet_galaxy = 2;
        $report->planet_system = 99;
        $report->planet_position = 5;
        $report->planet_type = 1;
        $report->planet_user_id = $targetUser->id;
        $report->player_info = ['player_name' => $targetUser->username];
        $report->resources = ['metal' => 987654, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->ships = ['deathstar' => 7];
        $report->save();

        $msg = new Message();
        $msg->user_id = $otherPlayer->id;
        $msg->key = 'espionage_report';
        $msg->espionage_report_id = $report->id;
        $msg->save();

        $response = $this->get('/simulator?espionage_report=' . $report->id);

        $response->assertStatus(200);
        $response->assertDontSee('SecretTarget');
        $response->assertDontSee('value="987654"', false);
    }

    public function testSimulatorReturnsRecyclerDispatchShortcutForDebrisAndPrefillsFleetDispatch(): void
    {
        // 1. Battle with debris > 0 and target coordinates (even on a Moon -> debris target type is ALWAYS 2!)
        $withCoords = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_weapon' => 10,
            'attacker_shield' => 10,
            'attacker_armor' => 10,
            'attacker_hyperspace' => 0,
            'attacker_units' => ['battle_ship' => 30],
            'defender_weapon' => 0,
            'defender_shield' => 0,
            'defender_armor' => 0,
            'defender_is_moon' => true,
            'defender_metal' => 50000,
            'defender_crystal' => 50000,
            'defender_deuterium' => 0,
            'defender_ships' => ['light_fighter' => 40],
            'defender_defenses' => [],
            'target_galaxy' => 2,
            'target_system' => 115,
            'target_position' => 8,
        ]);

        $withCoords->assertStatus(200);
        $debris = $withCoords->json('result.debris');
        $this->assertGreaterThan(0, $debris['total']);
        $this->assertGreaterThanOrEqual(1, $debris['recyclers_needed']);
        $this->assertNotNull($debris['recycle_dispatch_url']);

        $recycleUrl = (string)$debris['recycle_dispatch_url'];
        $this->assertStringContainsString('galaxy=2', $recycleUrl);
        $this->assertStringContainsString('system=115', $recycleUrl);
        $this->assertStringContainsString('position=8', $recycleUrl);
        $this->assertStringContainsString('type=2', $recycleUrl);
        $this->assertStringContainsString('mission=8', $recycleUrl);
        $this->assertStringContainsString('am209=' . $debris['recyclers_needed'], $recycleUrl);

        // 2. Navigating to the returned URL on /fleet with stationed Recyclers pre-selects exact am209 count
        $this->planetAddUnit('recycler', $debris['recyclers_needed'] + 5);
        $fleetRes = $this->get($recycleUrl);
        $fleetRes->assertStatus(200);
        $fleetRes->assertSee('"id":209,"number":' . $debris['recyclers_needed'], false);

        // 3. Battle with debris > 0 but WITHOUT target coordinates -> recycle_dispatch_url is null
        $noCoords = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_units' => ['battle_ship' => 30],
            'defender_ships' => ['light_fighter' => 40],
            'defender_defenses' => [],
        ]);
        $noCoords->assertStatus(200);
        $this->assertGreaterThan(0, $noCoords->json('result.debris.total'));
        $this->assertNull($noCoords->json('result.debris.recycle_dispatch_url'));

        // 4. Battle with ZERO debris (undefended planet) WITH coordinates -> recycle_dispatch_url is null
        $noDebris = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_units' => ['large_cargo' => 5],
            'defender_ships' => [],
            'defender_defenses' => [],
            'target_galaxy' => 2,
            'target_system' => 115,
            'target_position' => 8,
        ]);
        $noDebris->assertStatus(200);
        $this->assertSame(0, $noDebris->json('result.debris.total'));
        $this->assertNull($noDebris->json('result.debris.recycle_dispatch_url'));
    }
}
