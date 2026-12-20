<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use OGame\Factories\GameMissionFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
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
            ->assertSee(__('t_ingame.fleet_calc.tab_consolidate'));

        $this->get(route('fleet.index'))
            ->assertStatus(200)
            ->assertSee(route('fleet.calculator.index'), false);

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

        // General class gets 5% speed steps (20 rows: 100%..5%).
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
        $this->assertCount(20, $generalResp->json('result.rows'));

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

        // Transport planner calculates LC-only, SC-only, and optimal stationed mix.
        $tpResp = $this->postJson(route('fleet.calculator.transport'), [
            'origin_planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $secondPlanet->getPlanetCoordinates()->galaxy,
            'system' => $secondPlanet->getPlanetCoordinates()->system,
            'position' => $secondPlanet->getPlanetCoordinates()->position,
            'target_type' => 1,
            'mission_type' => 3,
            'speed_percent' => 100,
            'metal' => 60000,
            'crystal' => 25000,
            'deuterium' => 5000,
        ]);
        $tpResp->assertStatus(200);
        $tp = $tpResp->json('result');

        $this->assertSame(90000, $tp['payload']['total']);
        $this->assertSame(4, $tp['large_cargo']['needed']); // 90,000 / 25,000 = 4 LC
        $this->assertFalse($tp['large_cargo']['enough']); // only 3 stationed
        $this->assertSame(18, $tp['small_cargo']['needed']); // 90,000 / 5,000 = 18 SC
        $this->assertTrue($tp['available_mix']['can_cover_all']); // 3 LC (75k) + 3 SC (15k) = 90k
        $this->assertSame(3, $tp['available_mix']['large_cargo']);
        $this->assertSame(3, $tp['available_mix']['small_cargo']);
        $this->assertStringContainsString('mission=3', (string)$tp['available_mix']['dispatch_url']);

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
        $this->assertStringContainsString('cp=' . $secondPlanet->getPlanetId(), (string)$row['dispatch_url']);
        $this->assertStringContainsString('galaxy=' . $destCoords->galaxy, (string)$row['dispatch_url']);
        $this->assertStringContainsString('mission=3', (string)$row['dispatch_url']);
    }
}
