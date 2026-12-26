<?php

namespace Tests\Feature;

use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\SimulatorFleetPresetService;
use OGame\Services\UserPreferencesService;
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

    public function testSimulatorFleetPresetsSaveOverwriteLoadDeleteAndUserIsolation(): void
    {
        // 1. Validation rejects empty name, empty ships, and unknown-only ships
        $this->postJson(route('simulator.presets.save'), [
            'name' => '   ',
            'units' => ['cruiser' => 20],
        ])->assertStatus(422)->assertJsonPath('status', 'error');

        $this->postJson(route('simulator.presets.save'), [
            'name' => 'Empty Fleet',
            'units' => ['cruiser' => 0],
        ])->assertStatus(422)->assertJsonPath('status', 'error');

        $this->postJson(route('simulator.presets.save'), [
            'name' => 'Invalid Ships',
            'units' => ['fake_ship_xyz' => 100],
        ])->assertStatus(422)->assertJsonPath('status', 'error');

        // 2. Save first preset ("Fast Farm") — ignores bogus ship keys
        $save1 = $this->postJson(route('simulator.presets.save'), [
            'name' => 'Fast Farm',
            'units' => [
                'large_cargo' => 40,
                'cruiser' => 25,
                'not_a_real_ship' => 99,
            ],
        ]);
        $save1->assertStatus(200);
        $save1->assertJsonPath('status', 'success');
        $save1->assertJsonPath('preset.name', 'Fast Farm');
        $save1->assertJsonPath('preset.total_ships', 65);
        $save1->assertJsonPath('preset.units', ['large_cargo' => 40, 'cruiser' => 25]);
        $fastFarmId = (string)$save1->json('preset.id');
        $this->assertNotEmpty($fastFarmId);

        // 3. Saving with matching name (case-insensitive) overwrites in place & preserves ID
        $overwrite = $this->postJson(route('simulator.presets.save'), [
            'name' => 'fast farm',
            'units' => [
                'large_cargo' => 50,
                'pathfinder' => 10,
            ],
        ]);
        $overwrite->assertStatus(200);
        $overwrite->assertJsonPath('preset.id', $fastFarmId);
        $overwrite->assertJsonPath('preset.total_ships', 60);
        $this->assertCount(1, $overwrite->json('presets'));

        // 4. Save second preset ("Alpha Strike Wing")
        $save2 = $this->postJson(route('simulator.presets.save'), [
            'name' => 'Alpha Strike Wing',
            'units' => ['deathstar' => 5],
        ]);
        $save2->assertStatus(200);
        $alphaWingId = (string)$save2->json('preset.id');
        $this->assertCount(2, $save2->json('presets'));

        // 5. Saving standard Options preferences preserves simulator fleet presets
        $viewer = User::findOrFail($this->currentUserId);
        UserPreferencesService::saveFromRequest($viewer, [
            'activate_autofocus' => 1,
            'eventsShow' => 2,
        ]);
        $viewer->refresh();
        $storedPresets = resolve(SimulatorFleetPresetService::class)->listForUser($viewer);
        $this->assertCount(2, $storedPresets);

        // 6. GET /simulator renders both saved presets + stationed planet fleet count & 1-click Planet Fleet & Run
        $this->planetAddUnit('cruiser', 12);
        $this->planetAddUnit('battle_ship', 8);
        app()->forgetInstance(PlayerService::class);
        $this->actingAs($viewer);

        $simPage = $this->get(route('simulator.index'));
        $simPage->assertStatus(200);
        $simPage->assertSee('id="iaSimPresetsBar"', false);
        $simPage->assertSee('2/' . SimulatorFleetPresetService::MAX_PRESETS, false);
        $simPage->assertSee('fast farm', false);
        $simPage->assertSee('Alpha Strike Wing', false);
        $simPage->assertSee('js-sim-preset-load', false);
        $simPage->assertSee('js-sim-preset-run', false);
        $simPage->assertSee('js-sim-preset-delete', false);
        $simPage->assertSee(__('t_ingame.simulator.load_planet_count', ['count' => '20']), false);
        $simPage->assertSee('id="iaSimLoadPlanetRunBtn"', false);

        // 7. Another user cannot see or delete our presets
        $otherPlanet = $this->createForeignPlanet();
        $otherPlayer = $otherPlanet->getPlayer();
        $this->assertNotNull($otherPlayer);
        app()->forgetInstance(PlayerService::class);
        $this->actingAs(User::findOrFail($otherPlayer->getId()));

        $this->deleteJson(route('simulator.presets.delete', ['presetId' => $alphaWingId]))
            ->assertStatus(404);
        $otherSimPage = $this->get(route('simulator.index'));
        $otherSimPage->assertStatus(200);
        $otherSimPage->assertSee('0/' . SimulatorFleetPresetService::MAX_PRESETS, false);
        $otherSimPage->assertDontSee('Alpha Strike Wing', false);
        $otherSimPage->assertDontSee($alphaWingId, false);

        // 8. Original commander deletes "Alpha Strike Wing" and verifies max presets limit enforcement
        app()->forgetInstance(PlayerService::class);
        $this->actingAs(User::findOrFail($this->currentUserId));

        $delRes = $this->deleteJson(route('simulator.presets.delete', ['presetId' => $alphaWingId]));
        $delRes->assertStatus(200);
        $delRes->assertJsonPath('status', 'success');
        $this->assertCount(1, $delRes->json('presets'));

        // Deleting already-deleted preset returns 404
        $this->deleteJson(route('simulator.presets.delete', ['presetId' => $alphaWingId]))
            ->assertStatus(404);

        // Fill up to MAX_PRESETS and verify the next unique preset is rejected with 422
        for ($i = 2; $i <= SimulatorFleetPresetService::MAX_PRESETS; $i++) {
            $this->postJson(route('simulator.presets.save'), [
                'name' => 'Fleet #' . $i,
                'units' => ['light_fighter' => $i * 10],
            ])->assertStatus(200);
        }

        $this->postJson(route('simulator.presets.save'), [
            'name' => 'Overflow Fleet',
            'units' => ['light_fighter' => 100],
        ])->assertStatus(422)->assertJsonPath('status', 'error');
    }

    public function testSimulatorLaunchThisFleetDispatchUrlCarriesAllShipsAndCoordsToFleetDispatch(): void
    {
        // 1. Simulator page exposes Dispatch This Fleet toolbar button and OGame ship IDs (202..219)
        $page = $this->get(route('simulator.index'));
        $page->assertStatus(200);
        $page->assertSee('id="iaSimDispatchFleetBtn"', false);
        $page->assertSee('data-ship-id="202"', false);
        $page->assertSee('data-ship-id="203"', false);
        $page->assertSee('data-ship-id="206"', false);
        $page->assertSee('data-ship-id="207"', false);
        $page->assertSee('data-ship-id="219"', false);

        // 2. Running simulation with multi-ship fleet + Moon target coordinates returns complete launch_dispatch_url
        $runWithCoords = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_units' => [
                'large_cargo' => 15,
                'light_fighter' => 50,
                'cruiser' => 20,
                'battle_ship' => 10,
                'pathfinder' => 5,
            ],
            'defender_is_moon' => true,
            'defender_ships' => ['light_fighter' => 5],
            'defender_defenses' => [],
            'target_galaxy' => 2,
            'target_system' => 77,
            'target_position' => 9,
        ]);

        $runWithCoords->assertStatus(200);
        $launchUrl = (string)$runWithCoords->json('result.launch_dispatch_url');
        $this->assertNotEmpty($launchUrl);
        $this->assertStringContainsString('galaxy=2', $launchUrl);
        $this->assertStringContainsString('system=77', $launchUrl);
        $this->assertStringContainsString('position=9', $launchUrl);
        $this->assertStringContainsString('type=3', $launchUrl);
        $this->assertStringContainsString('mission=1', $launchUrl);
        $this->assertStringContainsString('am203=15', $launchUrl);
        $this->assertStringContainsString('am204=50', $launchUrl);
        $this->assertStringContainsString('am206=20', $launchUrl);
        $this->assertStringContainsString('am207=10', $launchUrl);
        $this->assertStringContainsString('am219=5', $launchUrl);

        // 3. Navigating to launch_dispatch_url on /fleet pre-selects all stationed ships (clamping to stationed amounts)
        $this->planetAddUnit('large_cargo', 20);
        $this->planetAddUnit('light_fighter', 40); // less than 50 -> clamped to 40
        $this->planetAddUnit('cruiser', 25);
        $this->planetAddUnit('battle_ship', 10);
        $this->planetAddUnit('pathfinder', 8);

        $fleetRes = $this->get($launchUrl);
        $fleetRes->assertStatus(200);
        $fleetRes->assertSee('"id":203,"number":15', false);
        $fleetRes->assertSee('"id":204,"number":40', false);
        $fleetRes->assertSee('"id":206,"number":20', false);
        $fleetRes->assertSee('"id":207,"number":10', false);
        $fleetRes->assertSee('"id":219,"number":5', false);

        // 4. Running simulation WITHOUT target coordinates returns ships-only launch_dispatch_url
        $runNoCoords = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_units' => [
                'cruiser' => 12,
                'large_cargo' => 6,
            ],
            'defender_ships' => [],
            'defender_defenses' => [],
        ]);

        $runNoCoords->assertStatus(200);
        $shipsOnlyUrl = (string)$runNoCoords->json('result.launch_dispatch_url');
        $this->assertNotEmpty($shipsOnlyUrl);
        $this->assertStringContainsString('am203=6', $shipsOnlyUrl);
        $this->assertStringContainsString('am206=12', $shipsOnlyUrl);
        $this->assertStringNotContainsString('galaxy=', $shipsOnlyUrl);
        $this->assertStringNotContainsString('mission=', $shipsOnlyUrl);
    }

    public function testSimulatorComputesFuelProfitScenarioSummaryAndRendersComparePanel(): void
    {
        // 1. Simulator page renders Scenario Comparison & Quick Round Diff panel & controls
        $page = $this->get(route('simulator.index'));
        $page->assertStatus(200);
        $page->assertSee('id="iaSimComparePanel"', false);
        $page->assertSee('id="iaSimCompareTable"', false);
        $page->assertSee('id="iaSimRoundDiffDetails"', false);
        $page->assertSee('id="iaSimRoundDiffTable"', false);
        $page->assertSee('id="iaSimRestoreBaselineBtn"', false);
        $page->assertSee('id="iaSimPromoteBaselineBtn"', false);
        $page->assertSee('id="iaSimClearCompareBtn"', false);
        $page->assertSee('id="iaSimSavedScenariosList"', false);
        $page->assertSee(__('t_ingame.simulator.compare_title'));

        // Ensure target coordinates differ from origin planet so flight distance > 0
        $originCoords = $this->planetService->getPlanetCoordinates();
        $targetSystem = $originCoords->system === 250 ? 251 : 250;

        // 2. Baseline run WITH target coordinates computes exact attack + recycler fuel & fuel-adjusted profit
        $baselineRes = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_weapon' => 8,
            'attacker_shield' => 7,
            'attacker_armor' => 9,
            'attacker_hyperspace' => 4,
            'attacker_units' => [
                'battle_ship' => 15,
                'large_cargo' => 5,
            ],
            'defender_weapon' => 4,
            'defender_shield' => 4,
            'defender_armor' => 4,
            'defender_metal' => 150000,
            'defender_crystal' => 80000,
            'defender_deuterium' => 20000,
            'defender_ships' => ['light_fighter' => 40],
            'defender_defenses' => ['rocket_launcher' => 20],
            'target_galaxy' => $originCoords->galaxy,
            'target_system' => $targetSystem,
            'target_position' => 7,
        ]);

        $baselineRes->assertStatus(200);
        $base = $baselineRes->json('result');

        $this->assertTrue($base['fuel']['estimated']);
        $this->assertSame($originCoords->asString(), $base['fuel']['origin_coords']);
        $this->assertSame($originCoords->galaxy . ':' . $targetSystem . ':7', $base['fuel']['target_coords']);
        $this->assertGreaterThan(0, $base['fuel']['attack']);
        $this->assertGreaterThan(0, $base['fuel']['recycler']);
        $this->assertSame($base['fuel']['attack'] + $base['fuel']['recycler'], $base['fuel']['total']);
        $this->assertGreaterThan(0, $base['fuel']['flight_duration_seconds']);

        $this->assertSame(
            $base['profit']['without_debris'] - $base['fuel']['attack'],
            $base['profit']['without_debris_after_fuel']
        );
        $this->assertSame(
            $base['profit']['with_debris'] - $base['fuel']['total'],
            $base['profit']['with_debris_after_fuel']
        );

        $this->assertSame(20, $base['input_summary']['attacker_total_ships']);
        $this->assertSame(['battle_ship' => 15, 'large_cargo' => 5], $base['input_summary']['attacker_units']);
        $this->assertSame(8, $base['input_summary']['attacker_tech']['weapon']);
        $this->assertSame(7, $base['input_summary']['attacker_tech']['shield']);
        $this->assertSame(9, $base['input_summary']['attacker_tech']['armor']);
        $this->assertSame(4, $base['input_summary']['attacker_tech']['hyperspace']);

        // 3. Tweaked run with larger fleet & higher weapon tech reflects higher attack fuel & updated summary
        $tweakedRes = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_weapon' => 10,
            'attacker_shield' => 7,
            'attacker_armor' => 9,
            'attacker_hyperspace' => 4,
            'attacker_units' => [
                'battle_ship' => 30,
                'large_cargo' => 5,
            ],
            'defender_weapon' => 4,
            'defender_shield' => 4,
            'defender_armor' => 4,
            'defender_metal' => 150000,
            'defender_crystal' => 80000,
            'defender_deuterium' => 20000,
            'defender_ships' => ['light_fighter' => 40],
            'defender_defenses' => ['rocket_launcher' => 20],
            'target_galaxy' => $originCoords->galaxy,
            'target_system' => $targetSystem,
            'target_position' => 7,
        ]);

        $tweakedRes->assertStatus(200);
        $tweaked = $tweakedRes->json('result');
        $this->assertGreaterThan($base['fuel']['attack'], $tweaked['fuel']['attack']);
        $this->assertSame(35, $tweaked['input_summary']['attacker_total_ships']);
        $this->assertSame(10, $tweaked['input_summary']['attacker_tech']['weapon']);
        $this->assertSame(
            $tweaked['profit']['with_debris'] - $tweaked['fuel']['total'],
            $tweaked['profit']['with_debris_after_fuel']
        );

        // 4. Run WITHOUT target coordinates leaves fuel unestimated (0) and preserves base profit
        $noCoordsRes = $this->postJson('/simulator/run', [
            'iterations' => 1,
            'attacker_units' => ['battle_ship' => 15],
            'defender_ships' => ['light_fighter' => 10],
            'defender_defenses' => [],
        ]);

        $noCoordsRes->assertStatus(200);
        $noCoords = $noCoordsRes->json('result');
        $this->assertFalse($noCoords['fuel']['estimated']);
        $this->assertSame(0, $noCoords['fuel']['attack']);
        $this->assertSame(0, $noCoords['fuel']['recycler']);
        $this->assertSame(0, $noCoords['fuel']['total']);
        $this->assertNull($noCoords['fuel']['flight_duration_seconds']);
        $this->assertNull($noCoords['input_summary']['target_coords']);
        $this->assertSame($noCoords['profit']['without_debris'], $noCoords['profit']['without_debris_after_fuel']);
        $this->assertSame($noCoords['profit']['with_debris'], $noCoords['profit']['with_debris_after_fuel']);
    }
}
