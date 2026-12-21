<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use OGame\Enums\CharacterClass;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\DebrisField;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class FleetCalculatorTest extends IsolatedAccountTestCase
{
    public function testCalculatorPageRendersAndIsLinkedFromFleetAndEmpire(): void
    {
        $this->get(route('fleet.calculator.index'))
            ->assertStatus(200)
            ->assertSee(__('t_ingame.fleet_calc.title'))
            ->assertSee(__('t_ingame.fleet_calc.tab_flight'))
            ->assertSee(__('t_ingame.fleet_calc.tab_transport'))
            ->assertSee(__('t_ingame.fleet_calc.tab_consolidate'))
            ->assertSee(__('t_ingame.fleet_calc.tab_fleetsave'));

        $this->get(route('fleet.calculator.index', ['tab' => 'fleetsave']))
            ->assertStatus(200)
            ->assertSee(__('t_ingame.fleet_calc.fs_title'));

        $this->get(route('fleet.index'))
            ->assertStatus(200)
            ->assertSee(route('fleet.calculator.index'), false)
            ->assertSee(route('fleet.calculator.index', ['tab' => 'fleetsave']), false);

        $this->get(route('empire.index'))
            ->assertStatus(200)
            ->assertSee(route('fleet.calculator.index', ['tab' => 'consolidate']), false);
    }

    public function testFlightMatrixMatchesCoreFleetMissionServiceFormulas(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();
        $target = new Coordinate($coords->galaxy, min(499, $coords->system + 5), 7);

        $resp = $this->postJson(route('fleet.calculator.flight'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'target_type' => 1,
            'mission_type' => 1, // Attack
            'holding_hours' => 0,
            'ships' => [
                'cruiser' => 10,
                'large_cargo' => 5,
            ],
        ]);

        $resp->assertStatus(200);
        $resp->assertJsonPath('status', 'success');

        $result = $resp->json('result');
        $this->assertIsArray($result);
        $this->assertCount(10, $result['rows']); // Standard 100%..10% steps

        // Verify 100% row matches FleetMissionService directly.
        $fleetMissionService = resolve(FleetMissionService::class);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 10);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 5);
        $attackMission = GameMissionFactory::getMissionById(1, []);

        $expectedDuration = $fleetMissionService->calculateFleetMissionDuration($this->planetService, $target, $units, $attackMission, 10.0);
        $expectedFuel = (int)$fleetMissionService->calculateConsumption($this->planetService, $units, $target, 0, 10.0);
        $expectedDistance = $fleetMissionService->calculateFleetMissionDistance($this->planetService, $target);

        $this->assertSame($expectedDistance, $result['distance']);
        $this->assertSame(100, $result['rows'][0]['speed_percent']);
        $this->assertSame($expectedDuration, $result['rows'][0]['duration_seconds']);
        $this->assertSame($expectedFuel, $result['rows'][0]['fuel']);
        $this->assertStringContainsString('am206=10', (string)$result['dispatch_url']);
        $this->assertStringContainsString('am203=5', (string)$result['dispatch_url']);
        $this->assertStringContainsString('speed=100', (string)$result['rows'][0]['dispatch_url']);
        $this->assertStringContainsString('speed=50', (string)$result['rows'][5]['dispatch_url']);
        $this->assertStringContainsString('speed=10', (string)$result['rows'][9]['dispatch_url']);

        // General class gets 5% speed steps (20 rows: 100%..5%), each with its own ?speed= dispatch URL.
        $user = User::findOrFail($this->currentUserId);
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        $generalResp = $this->postJson(route('fleet.calculator.flight'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'target_type' => 1,
            'mission_type' => 1,
            'ships' => ['cruiser' => 5],
        ]);
        $generalResp->assertStatus(200);
        $generalRows = $generalResp->json('result.rows');
        $this->assertCount(20, $generalRows);
        $this->assertStringContainsString('speed=5', (string)$generalRows[19]['dispatch_url']);

        // Empty ship list returns 422 cleanly.
        $this->postJson(route('fleet.calculator.flight'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'mission_type' => 3,
            'ships' => [],
        ])->assertStatus(422);
    }

    public function testTransportPlannerAndEmpireConsolidatorComputeCargoMixAndDispatchUrls(): void
    {
        $this->planetAddUnit('large_cargo', 3);
        $this->planetAddUnit('small_cargo', 10);

        $secondPlanet = $this->secondPlanetService;
        $this->assertNotNull($secondPlanet);

        $secondPlanet->addResources(new Resources(100000, 50000, 20000, 0));
        $secondPlanet->addUnit('large_cargo', 10);
        $secondPlanet->save();

        $destCoords = $this->planetService->getPlanetCoordinates();

        // Transport planner calculates LC-only, SC-only, and optimal stationed mix at 60% speed.
        $tpResp = $this->postJson(route('fleet.calculator.transport'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $secondPlanet->getPlanetCoordinates()->galaxy,
            'system' => $secondPlanet->getPlanetCoordinates()->system,
            'position' => $secondPlanet->getPlanetCoordinates()->position,
            'target_type' => 1,
            'mission_type' => 3,
            'speed_percent' => 60,
            'metal' => 60000,
            'crystal' => 25000,
            'deuterium' => 5000,
        ]);
        $tpResp->assertStatus(200);
        $tp = $tpResp->json('result');

        $this->assertSame(90000, $tp['payload']['total']);
        $this->assertSame(60, $tp['speed_percent']);
        $this->assertSame(4, $tp['large_cargo']['needed']); // 90,000 / 25,000 = 4 LC
        $this->assertFalse($tp['large_cargo']['enough']); // only 3 stationed
        $this->assertSame(18, $tp['small_cargo']['needed']); // 90,000 / 5,000 = 18 SC
        $this->assertTrue($tp['available_mix']['can_cover_all']); // 3 LC (75k) + 3 SC (15k) = 90k
        $this->assertSame(3, $tp['available_mix']['large_cargo']);
        $this->assertSame(3, $tp['available_mix']['small_cargo']);
        $this->assertStringContainsString('mission=3', (string)$tp['available_mix']['dispatch_url']);
        $this->assertStringContainsString('metal=60000', (string)$tp['available_mix']['dispatch_url']);
        $this->assertStringContainsString('crystal=25000', (string)$tp['available_mix']['dispatch_url']);
        $this->assertStringContainsString('deuterium=5000', (string)$tp['available_mix']['dispatch_url']);
        $this->assertStringContainsString('speed=60', (string)$tp['available_mix']['dispatch_url']);
        $this->assertStringContainsString('speed=60', (string)$tp['large_cargo']['dispatch_url']);
        $this->assertStringContainsString('speed=60', (string)$tp['small_cargo']['dispatch_url']);
        $this->assertStringContainsString('metal=60000', (string)$tp['large_cargo']['dispatch_url']);
        $this->assertStringContainsString('crystal=25000', (string)$tp['small_cargo']['dispatch_url']);

        // Empire consolidation plan gathers from secondPlanet into home planet while respecting deuterium reserve.
        $coResp = $this->postJson(route('fleet.calculator.consolidate'), [
            'destination_planet_id' => $this->planetService->getPlanetId(),
            'reserve_deuterium' => 5000,
        ]);
        $coResp->assertStatus(200);
        $plan = $coResp->json('result');

        $this->assertSame($this->planetService->getPlanetId(), $plan['destination']['id']);
        $this->assertCount(1, $plan['rows']);
        $row = $plan['rows'][0];
        $this->assertSame($secondPlanet->getPlanetId(), $row['planet_id']);
        $this->assertGreaterThanOrEqual(15000, $row['deuterium']);
        $this->assertTrue($row['can_haul_all']);
        $dispatchUrl = (string)$row['dispatch_url'];
        $this->assertStringContainsString('cp=' . $secondPlanet->getPlanetId(), $dispatchUrl);
        $this->assertStringContainsString('galaxy=' . $destCoords->galaxy, $dispatchUrl);
        $this->assertStringContainsString('mission=3', $dispatchUrl);
        $this->assertStringContainsString('metal=' . $row['metal'], $dispatchUrl);
        $this->assertStringContainsString('crystal=' . $row['crystal'], $dispatchUrl);
        $this->assertStringContainsString('deuterium=' . $row['deuterium'], $dispatchUrl);

        // Following the Empire Consolidator 1-click Launch URL switches to the source colony and pre-fills Step 3 resources.
        $launchResp = $this->get($dispatchUrl);
        $launchResp->assertStatus(200);
        $launchResp->assertSee('var cargoMetal = ' . $row['metal'] . ';', false);
        $launchResp->assertSee('var cargoCrystal = ' . $row['crystal'] . ';', false);
        $launchResp->assertSee('var cargoDeuterium = ' . $row['deuterium'] . ';', false);
        $launchResp->assertSee('id="metal"', false);
        $launchResp->assertSee('value="' . $row['metal'] . '"', false);
        $launchResp->assertSee('value="' . $row['crystal'] . '"', false);
        $launchResp->assertSee('value="' . $row['deuterium'] . '"', false);
    }

    public function testFleetDispatchPrefillsAndClampsResourceQueryParams(): void
    {
        $this->planetAddResources(new Resources(40000, 18000, 7500, 0));

        // 1. Default without resource query params emits 0 for all cargo fields.
        $defaultResp = $this->get(route('fleet.index'));
        $defaultResp->assertStatus(200);
        $defaultResp->assertSee('var cargoMetal = 0;', false);
        $defaultResp->assertSee('var cargoCrystal = 0;', false);
        $defaultResp->assertSee('var cargoDeuterium = 0;', false);

        // 2. Exact valid amounts are pre-filled cleanly.
        $exactResp = $this->get(route('fleet.index', [
            'metal' => 12345,
            'crystal' => 6789,
            'deuterium' => 2500,
        ]));
        $exactResp->assertStatus(200);
        $exactResp->assertSee('var cargoMetal = 12345;', false);
        $exactResp->assertSee('var cargoCrystal = 6789;', false);
        $exactResp->assertSee('var cargoDeuterium = 2500;', false);

        // 3. Oversized and negative values are clamped safely to [0, current planet stock].
        $clampedResp = $this->get(route('fleet.index', [
            'metal' => 99999999,
            'crystal' => -5000,
            'deuterium' => 500000,
        ]));
        $clampedResp->assertStatus(200);
        $clampedResp->assertSee('var cargoCrystal = 0;', false);

        // Planet may tick slightly during request, so check clamped values match the live planet stock on page.
        $html = $clampedResp->getContent();
        $this->assertIsString($html);
        $this->assertMatchesRegularExpression('/var metalOnPlanet = (\d+);\s+var crystalOnPlanet = (\d+);\s+var deuteriumOnPlanet = (\d+);\s+var cargoMetal = \1;\s+var cargoCrystal = 0;\s+var cargoDeuterium = \3;/', $html);
    }

    public function testFleetDispatchPrefillsAndClampsSpeedQueryParam(): void
    {
        // 1. Default (no ?speed=) defaults to 10 (100%).
        $defaultResp = $this->get(route('fleet.index'));
        $defaultResp->assertStatus(200);
        $defaultResp->assertSee('var fleetSpeedValue = 10;', false);
        $defaultResp->assertSee('id="speedPercentage"', false);
        $defaultResp->assertSee('value="10" steps="10"', false);

        // 2. Standard class valid speed (?speed=50 -> 5 on slider).
        $fiftyResp = $this->get(route('fleet.index', ['speed' => 50]));
        $fiftyResp->assertStatus(200);
        $fiftyResp->assertSee('var fleetSpeedValue = 5;', false);
        $fiftyResp->assertSee('value="5" steps="10"', false);

        // 3. Standard class out-of-range / non-step values snap and clamp safely (5 -> 10% = 1; 150 -> 100% = 10; -20 -> default 10).
        $tooLowResp = $this->get(route('fleet.index', ['speed' => 5]));
        $tooLowResp->assertStatus(200);
        $tooLowResp->assertSee('var fleetSpeedValue = 1;', false);
        $tooLowResp->assertSee('value="1" steps="10"', false);

        $tooHighResp = $this->get(route('fleet.index', ['speed' => 150]));
        $tooHighResp->assertStatus(200);
        $tooHighResp->assertSee('var fleetSpeedValue = 10;', false);

        $negResp = $this->get(route('fleet.index', ['speed' => -20]));
        $negResp->assertStatus(200);
        $negResp->assertSee('var fleetSpeedValue = 10;', false);

        // 4. General class allows 5% steps (?speed=75 -> 7.5; ?speed=5 -> 0.5).
        $user = User::findOrFail($this->currentUserId);
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();
        app()->forgetInstance(PlayerService::class);
        $this->actingAs(User::findOrFail($user->id));

        $general75Resp = $this->get(route('fleet.index', ['speed' => 75]));
        $general75Resp->assertStatus(200);
        $general75Resp->assertSee('var fleetSpeedValue = 7.5;', false);
        $general75Resp->assertSee('value="7.5" steps="20"', false);

        $general5Resp = $this->get(route('fleet.index', ['speed' => 5]));
        $general5Resp->assertStatus(200);
        $general5Resp->assertSee('var fleetSpeedValue = 0.5;', false);
        $general5Resp->assertSee('value="0.5" steps="20"', false);
    }

    public function testFleetsavePlannerSolvesDeploymentAndPrefillsDispatch(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 1, 0, 0, 'UTC'));
        try {
            $this->planetAddResources(new Resources(50000, 25000, 15000, 0));
            $this->planetAddUnit('large_cargo', 6);

            $secondPlanet = $this->secondPlanetService;
            $this->assertNotNull($secondPlanet);

            $resp = $this->postJson(route('fleet.calculator.fleetsave'), [
                'origin_planet_id' => $this->planetService->getPlanetId(),
                'mode' => 'deployment',
                'target_mode' => 'auto',
                'time_mode' => 'duration',
                'duration_hours' => 4,
                'duration_minutes' => 0,
                'metal' => 40000,
                'crystal' => 20000,
                'deuterium' => 15000,
                'ships' => ['large_cargo' => 6],
            ]);
            $resp->assertStatus(200)->assertJsonPath('status', 'success');

            $result = $resp->json('result');
            $best = $result['best'];

            $this->assertSame('deployment', $result['mode']);
            $this->assertSame(4, $result['mission_type']);
            $this->assertFalse($result['is_round_trip']);
            $this->assertSame('2026-12-21 01:00:00', $best['departure_utc']);
            $this->assertSame($secondPlanet->getPlanetCoordinates()->asString(), $best['target_coords']);
            $this->assertSame('recall_safe', $best['safety_code']);
            $this->assertNotEmpty($best['recall_midpoint_utc']);
            $this->assertNotEmpty($best['arrival_utc']);
            $this->assertGreaterThan(0, $best['fuel']);

            // Deuterium haul automatically deducts flight fuel from planet stock.
            $dispatchUrl = (string)$best['dispatch_url'];
            $this->assertStringContainsString('cp=' . $this->planetService->getPlanetId(), $dispatchUrl);
            $this->assertStringContainsString('mission=4', $dispatchUrl);
            $this->assertStringContainsString('am203=6', $dispatchUrl);
            $this->assertStringContainsString('metal=' . $best['haul_metal'], $dispatchUrl);
            $this->assertStringContainsString('crystal=' . $best['haul_crystal'], $dispatchUrl);
            $this->assertStringContainsString('deuterium=' . $best['haul_deuterium'], $dispatchUrl);
            $this->assertStringContainsString('speed=' . $best['speed_percent'], $dispatchUrl);

            // Following the 1-click Dispatch URL pre-fills ships, resources, and speed slider on Fleet Dispatch.
            $expectedSlider = $best['speed_percent'] / 10;
            $launchResp = $this->get($dispatchUrl);
            $launchResp->assertStatus(200);
            $launchResp->assertSee('var fleetSpeedValue = ' . $expectedSlider . ';', false);
            $launchResp->assertSee('var cargoMetal = ' . $best['haul_metal'] . ';', false);
            $launchResp->assertSee('var cargoCrystal = ' . $best['haul_crystal'] . ';', false);
            $launchResp->assertSee('var cargoDeuterium = ' . $best['haul_deuterium'] . ';', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function testFleetsavePlannerMoonToMoonAndUtcReturnTime(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 2, 0, 0, 'UTC'));
        try {
            $secondPlanet = $this->secondPlanetService;
            $this->assertNotNull($secondPlanet);

            $planetServiceFactory = resolve(PlanetServiceFactory::class);
            $moonA = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
            $moonB = $planetServiceFactory->createMoonForPlanet($secondPlanet, 2000000, 20);
            $moonA->addResources(new Resources(10000, 10000, 50000, 0));
            $moonA->addUnit('large_cargo', 5);
            $moonA->save();

            // Refresh PlayerService so planets->all() includes the newly created moons.
            app()->forgetInstance(PlayerService::class);
            $this->actingAs(User::findOrFail($this->currentUserId));

            // 1. Exact UTC return time (6 hours in the future) solves Moon -> Moon Phalanx-Safe deployment.
            $resp = $this->postJson(route('fleet.calculator.fleetsave'), [
                'origin_planet_id' => $moonA->getPlanetId(),
                'mode' => 'moon',
                'target_mode' => 'auto',
                'time_mode' => 'utc_time',
                'target_return_utc' => '2026-12-21T08:00',
                'ships' => ['large_cargo' => 5],
            ]);
            $resp->assertStatus(200)->assertJsonPath('status', 'success');

            $result = $resp->json('result');
            $best = $result['best'];
            $this->assertSame(21600, $result['desired_seconds']);
            $this->assertSame('2026-12-21 08:00:00', $result['desired_return_utc']);
            $this->assertSame($moonB->getPlanetCoordinates()->asString(), $best['target_coords']);
            $this->assertSame(3, $best['target_type']);
            $this->assertSame('safe', $best['safety_code']);
            $this->assertStringContainsString('type=3', (string)$best['dispatch_url']);
            $this->assertStringContainsString('mission=4', (string)$best['dispatch_url']);
            $this->assertStringContainsString('speed=' . $best['speed_percent'], (string)$best['dispatch_url']);

            // 2. Past UTC return time returns 422 cleanly.
            $this->postJson(route('fleet.calculator.fleetsave'), [
                'origin_planet_id' => $moonA->getPlanetId(),
                'mode' => 'moon',
                'time_mode' => 'utc_time',
                'target_return_utc' => '2026-12-21T01:30',
                'ships' => ['large_cargo' => 5],
            ])->assertStatus(422);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function testFleetsavePlannerColonisationAndDebrisHarvest(): void
    {
        $this->planetAddResources(new Resources(10000, 10000, 50000, 0));
        $originCoords = $this->planetService->getPlanetCoordinates();

        // 1. Colonisation bounce without Colony Ship warns the player and calculates round-trip = 2 * one_way.
        $colResp = $this->postJson(route('fleet.calculator.fleetsave'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'mode' => 'colonisation',
            'target_mode' => 'auto',
            'time_mode' => 'duration',
            'duration_hours' => 6,
            'duration_minutes' => 0,
            'ships' => ['large_cargo' => 4],
        ]);
        $colResp->assertStatus(200)->assertJsonPath('status', 'success');
        $colResult = $colResp->json('result');
        $colBest = $colResult['best'];
        $this->assertTrue($colResult['is_round_trip']);
        $this->assertSame(7, $colResult['mission_type']);
        $this->assertSame($colBest['one_way_seconds'] * 2, $colBest['total_seconds']);
        $this->assertStringContainsString('mission=7', (string)$colBest['dispatch_url']);
        $this->assertContains(__('t_ingame.fleet_calc.fs_warn_need_colony_ship'), $colResult['warnings']);
        $this->assertContains(__('t_ingame.fleet_calc.fs_warn_planet_phalanx'), $colResult['warnings']);

        // 2. Debris Harvest with an active DebrisField prioritizes DF targets and warns if no Recycler selected.
        DebrisField::updateOrCreate(
            [
                'galaxy' => $originCoords->galaxy,
                'system' => $originCoords->system,
                'planet' => $originCoords->position,
            ],
            [
                'metal' => 15000,
                'crystal' => 7500,
                'deuterium' => 0,
            ],
        );

        $harvResp = $this->postJson(route('fleet.calculator.fleetsave'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'mode' => 'harvest',
            'target_mode' => 'auto',
            'time_mode' => 'duration',
            'duration_hours' => 1,
            'duration_minutes' => 0,
            'ships' => ['large_cargo' => 4],
        ]);
        $harvResp->assertStatus(200)->assertJsonPath('status', 'success');
        $harvResult = $harvResp->json('result');
        $harvBest = $harvResult['best'];
        $this->assertSame(8, $harvResult['mission_type']);
        $this->assertSame(2, $harvBest['target_type']);
        $this->assertStringContainsString('mission=8', (string)$harvBest['dispatch_url']);
        $this->assertStringContainsString('type=2', (string)$harvBest['dispatch_url']);
        $this->assertContains(__('t_ingame.fleet_calc.fs_warn_need_recycler'), $harvResult['warnings']);
    }
}
