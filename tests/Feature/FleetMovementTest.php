<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\FleetDispatchTestCase;

/**
 * Test the fleet movement page functionality.
 */
class FleetMovementTest extends FleetDispatchTestCase
{
    /**
     * @var int The mission type for the test.
     */
    protected int $missionType = 3; // Transport

    /**
     * @var string The mission name for the test, displayed in UI.
     */
    protected string $missionName = 'Transport';

    /**
     * Prepare the planet for the test so it has the required buildings and research.
     *
     * @return void
     */
    protected function basicSetup(): void
    {
        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('energy_technology', 1);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetAddUnit('small_cargo', 5);
        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddResources(new Resources(5000, 5000, 100000, 0));
    }

    /**
     * Test that fleet movement page redirects to fleet index when no active fleets.
     */
    public function testFleetMovementRedirectsWhenNoFleets(): void
    {
        $response = $this->get('/fleet/movement');
        $response->assertRedirect('/fleet');
    }

    /**
     * Test that fleet movement page shows active fleets.
     */
    public function testFleetMovementShowsActiveFleets(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        // Check fleet movement page
        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show the fleet details
        $response->assertSee('Transport');
        $secondPlanet = $this->secondPlanetService;
        if ($secondPlanet === null) {
            $this->fail('Second planet not found.');
        }
        $response->assertSee($secondPlanet->getPlanetName());
    }

    /**
     * Test that fleet movement page shows correct friendly status for transport mission.
     */
    public function testFleetMovementTransportShowsNeutralStatus(): void
    {
        $this->basicSetup();

        // Send transport mission
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Transport missions should have neutral status
        $response->assertSee('neutral', false);
    }

    /**
     * Test that fleet movement page shows correct friendly status for espionage mission.
     */
    public function testFleetMovementEspionageShowsHostileStatus(): void
    {
        $this->basicSetup();

        // Get a foreign planet to spy on
        $foreignPlanet = $this->createForeignPlanet();

        // Get espionage probe object ID
        $espionageProbe = ObjectService::getUnitObjectByMachineName('espionage_probe');

        // Send espionage mission
        $post = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $foreignPlanet->getPlanetCoordinates()->galaxy,
            'system' => $foreignPlanet->getPlanetCoordinates()->system,
            'position' => $foreignPlanet->getPlanetCoordinates()->position,
            'type' => PlanetType::Planet->value,
            'mission' => 6, // Espionage
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'speed' => 10,
            'am' . $espionageProbe->id => 1,
        ]);
        $post->assertStatus(200);

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Espionage missions should have hostile status
        $response->assertSee('hostile', false);
    }

    /**
     * Test that return trip is shown in the same row.
     */
    public function testFleetMovementShowsReturnTripInSameRow(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show the return info in the same row (nextTimer element)
        $response->assertSee('nextTimer', false);
        $response->assertSee('Return', false);
    }

    /**
     * Test that recall button is shown for active missions.
     */
    public function testFleetMovementShowsRecallButton(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show recall button
        $response->assertSee('recallFleet', false);
    }

    /**
     * Test that recall button works from fleet movement page.
     */
    public function testFleetMovementRecallWorks(): void
    {
        $this->basicSetup();

        // Assert we start with 5 small cargo
        $response = $this->get('/shipyard');
        $this->assertObjectLevelOnPage($response, 'small_cargo', 5);

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        // Get fleet mission ID
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $fleetMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
        if ($fleetMission === null) {
            $this->fail('Fleet mission not found.');
        }

        // Advance time by 1 minute
        $this->travel(1)->minutes();

        // Recall the fleet
        $response = $this->post('/ajax/fleet/dispatch/recall-fleet', [
            'fleet_mission_id' => $fleetMission->id,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Fleet movement page should show return mission
        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);
        $response->assertSee('Transport (R)');
    }

    /**
     * Test that fleet movement page shows correct planet icons.
     */
    public function testFleetMovementShowsPlanetIcons(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show planet icons
        $response->assertSee('planetIcon planet', false);
    }

    /**
     * Test that fleet movement page shows correct moon icons.
     */
    public function testFleetMovementShowsMoonIcons(): void
    {
        $this->basicSetup();

        // Send fleet to the moon
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);

        $coordinates = $this->moonService->getPlanetCoordinates();
        $this->dispatchFleet($coordinates, $unitCollection, new Resources(100, 100, 0, 0), PlanetType::Moon);

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show moon icon
        $response->assertSee('planetIcon moon', false);
    }

    /**
     * Test that fleet movement page shows fleet unit count and details.
     */
    public function testFleetMovementShowsFleetDetails(): void
    {
        $this->basicSetup();

        // Send fleet with multiple unit types
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 3);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(500, 300, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show ship info in tooltip
        $response->assertSee('Small Cargo');
        $response->assertSee('Metal');
        $response->assertSee('Crystal');
    }

    /**
     * Test that multiple active fleets are shown.
     */
    public function testFleetMovementShowsMultipleFleets(): void
    {
        $this->basicSetup();

        // Increase fleet slots by setting computer technology
        $this->playerSetResearchLevel('computer_technology', 5);

        // Send first fleet
        $unitCollection1 = new UnitCollection();
        $unitCollection1->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection1, new Resources(100, 0, 0, 0));

        // Send second fleet to moon
        $unitCollection2 = new UnitCollection();
        $unitCollection2->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $coordinates = $this->moonService->getPlanetCoordinates();
        $this->dispatchFleet($coordinates, $unitCollection2, new Resources(0, 100, 0, 0), PlanetType::Moon);

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show both planets as destinations
        $secondPlanet = $this->secondPlanetService;
        if ($secondPlanet === null) {
            $this->fail('Second planet not found.');
        }
        $response->assertSee($secondPlanet->getPlanetName());
        $response->assertSee($this->moonService->getPlanetName());
    }

    /**
     * Test that return trip is not shown as separate row.
     */
    public function testFleetMovementReturnTripNotSeparateRow(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Count fleetDetails divs - should only be 1 (not 2 for outbound + return)
        $content = $response->getContent();
        $fleetDetailsCount = $content !== false ? substr_count($content, 'class="fleetDetails') : 0;

        $this->assertEquals(1, $fleetDetailsCount, 'Return trip should be shown in the same row, not as a separate row.');
    }

    /**
     * Test that fleet slots info is shown on movement page.
     */
    public function testFleetMovementShowsFleetSlots(): void
    {
        $this->basicSetup();

        // Send fleet to the second planet
        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);

        // Should show fleet slots info
        $response->assertSee('Fleets');
    }

    /**
     * Regression test for #1446: /fleet/movement must not 500 when a moon destruction fleet is active.
     */
    public function testFleetMovementShowsMoonDestructionMission(): void
    {
        $this->missionType = 9; // Moon Destruction

        $this->planetAddUnit('deathstar', 1);
        $this->playerSetResearchLevel('computer_technology', 5);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('deathstar'), 1);
        $this->sendMissionToOtherPlayerMoon($unitCollection, new Resources(0, 0, 0, 0));

        $response = $this->get('/fleet/movement');
        $response->assertStatus(200);
        $response->assertSee('Moon Destruction');
        $response->assertSee('hostile', false);
    }

    /**
     * Active outbound missions targeting a foreign planet render Re-spy Target, Open in Intel Board,
     * and an exact UTC Recall Return Clock on both /fleet/movement and the Fleet Events widget,
     * and the Recall Return Clock matches the exact DB return arrival time upon recall.
     */
    public function testFleetMovementAndEventListQuickActionsForForeignOutboundMission(): void
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('computer_technology', 3);
        $this->planetAddUnit('light_fighter', 5);

        $foreignPlanet = $this->createForeignPlanet();
        $foreignCoords = $foreignPlanet->getPlanetCoordinates();
        $foreignCoordsStr = $foreignCoords->asString();
        $lightFighter = ObjectService::getUnitObjectByMachineName('light_fighter');

        $startAt = Date::create(2026, 6, 15, 12, 0, 0, 'UTC');
        Date::setTestNow($startAt);

        try {
            $post = $this->post('/ajax/fleet/dispatch/send-fleet', [
                'galaxy' => $foreignCoords->galaxy,
                'system' => $foreignCoords->system,
                'position' => $foreignCoords->position,
                'type' => PlanetType::Planet->value,
                'mission' => 1, // Attack
                'metal' => 0,
                'crystal' => 0,
                'deuterium' => 0,
                '_token' => csrf_token(),
                'speed' => 10,
                'am' . $lightFighter->id => 5,
            ]);
            $post->assertStatus(200);

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
            $outbound = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
            $this->assertNotNull($outbound);

            // Advance 90 seconds into the flight -> recalling now must return at now + 90s = 12:03:00 UTC
            $elapsedSec = min(90, max(10, (int)floor(($outbound->time_arrival - $outbound->time_departure) / 2)));
            $nowAtCheck = $startAt->copy()->addSeconds($elapsedSec);
            Date::setTestNow($nowAtCheck);

            $expectedRecallReturnTs = (int)$nowAtCheck->timestamp + ((int)$nowAtCheck->timestamp - $outbound->time_departure);
            $expectedRecallUtc = Date::createFromTimestamp($expectedRecallReturnTs, 'UTC')->format('H:i:s') . ' UTC';
            $expectedIntelUrl = route('intel.index', ['search' => $foreignCoordsStr]);

            // 1. /fleet/movement displays quickbar with live UTC Recall Return Clock, Re-spy Target & Open in Intel Board
            $movementRes = $this->get('/fleet/movement');
            $movementRes->assertStatus(200);
            $movementRes->assertSee('ia-mv-quickbar', false);
            $movementRes->assertSee('js-recall-return-clock', false);
            $movementRes->assertSee($expectedRecallUtc, false);
            $movementRes->assertSee('data-departure="' . $outbound->time_departure . '"', false);
            $movementRes->assertSee('data-physical-arrival="' . $outbound->time_arrival . '"', false);
            $movementRes->assertSee('js-fleet-quick-respy', false);
            $movementRes->assertSee('data-coords="' . $foreignCoordsStr . '"', false);
            $movementRes->assertSee(__('t_ingame.fleet.quick_respy'), false);
            $movementRes->assertSee(__('t_ingame.fleet.quick_open_intel'), false);
            $movementRes->assertSee($expectedIntelUrl);

            // 2. Fleet Events widget (/ajax/fleet/eventlist/fetch) displays UTC Recall Return Clock, Re-spy & Intel links
            $eventListRes = $this->get(route('fleet.eventlist.fetch'));
            $eventListRes->assertStatus(200);
            $eventListRes->assertSee('id="iaEventListSpyStatus"', false);
            $eventListRes->assertSee('ia-ev-recall-clock', false);
            $eventListRes->assertSee($expectedRecallUtc, false);
            $eventListRes->assertSee('js-fleet-quick-respy', false);
            $eventListRes->assertSee('data-coords="' . $foreignCoordsStr . '"', false);
            $eventListRes->assertSee(__('t_ingame.fleet.quick_respy_short'), false);
            $eventListRes->assertSee(__('t_ingame.fleet.quick_open_intel_short'), false);
            $eventListRes->assertSee($expectedIntelUrl);

            // 3. Inline AJAX Re-spy dispatches probes cleanly via sendminifleet
            $spyRes = $this->postJson(route('fleet.dispatch.sendminifleet'), [
                'mission' => 6,
                'galaxy' => $foreignCoords->galaxy,
                'system' => $foreignCoords->system,
                'position' => $foreignCoords->position,
                'type' => PlanetType::Planet->value,
                'shipCount' => 1,
                'speed' => 10,
            ]);
            $spyRes->assertStatus(200);
            $spyRes->assertJsonPath('response.success', true);

            // 4. Recalling the outbound attack creates a return mission arriving at the exact Recall Return Clock timestamp
            $recallRes = $this->post('/ajax/fleet/dispatch/recall-fleet', [
                'fleet_mission_id' => $outbound->id,
                '_token' => csrf_token(),
            ]);
            $recallRes->assertStatus(200);
            $recallRes->assertJson(['success' => true]);

            $returnMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()
                ->firstWhere('parent_id', $outbound->id);
            $this->assertNotNull($returnMission);
            $this->assertSame($expectedRecallReturnTs, (int)$returnMission->time_arrival);
        } finally {
            Date::setTestNow();
        }
    }

    /**
     * Outbound missions to one of the commander's own planets show the live UTC Recall Return Clock
     * while omitting Re-spy Target and Open in Intel Board shortcuts.
     */
    public function testFleetMovementAndEventListQuickActionsForOwnPlanetMission(): void
    {
        $this->basicSetup();

        $startAt = Date::create(2026, 6, 15, 14, 0, 0, 'UTC');
        Date::setTestNow($startAt);

        try {
            $unitCollection = new UnitCollection();
            $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
            $this->sendMissionToSecondPlanet($unitCollection, new Resources(100, 100, 0, 0));

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
            $outbound = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->first();
            $this->assertNotNull($outbound);

            $elapsedSec = min(60, max(10, (int)floor(($outbound->time_arrival - $outbound->time_departure) / 2)));
            $nowAtCheck = $startAt->copy()->addSeconds($elapsedSec);
            Date::setTestNow($nowAtCheck);

            $expectedRecallReturnTs = (int)$nowAtCheck->timestamp + ((int)$nowAtCheck->timestamp - $outbound->time_departure);
            $expectedRecallUtc = Date::createFromTimestamp($expectedRecallReturnTs, 'UTC')->format('H:i:s') . ' UTC';

            // /fleet/movement shows Recall Return Clock but omits Re-spy & Intel Board
            $movementRes = $this->get('/fleet/movement');
            $movementRes->assertStatus(200);
            $movementRes->assertSee('ia-mv-quickbar', false);
            $movementRes->assertSee('ia-mv-recall-clock-val js-recall-return-clock', false);
            $movementRes->assertSee($expectedRecallUtc, false);
            $movementRes->assertDontSee('ia-mv-act-btn is-spy js-fleet-quick-respy', false);
            $movementRes->assertDontSee(__('t_ingame.fleet.quick_open_intel'), false);

            // Fleet Events widget shows Recall Return Clock but omits Re-spy & Intel Board
            $eventListRes = $this->get(route('fleet.eventlist.fetch'));
            $eventListRes->assertStatus(200);
            $eventListRes->assertSee('ia-ev-recall-clock', false);
            $eventListRes->assertSee($expectedRecallUtc, false);
            $eventListRes->assertDontSee('ia-ev-act-btn is-spy js-fleet-quick-respy', false);
            $eventListRes->assertDontSee(__('t_ingame.fleet.quick_open_intel_short'), false);

            // After recall, the returning mission row omits the Recall Return Clock completely
            $this->post('/ajax/fleet/dispatch/recall-fleet', [
                'fleet_mission_id' => $outbound->id,
                '_token' => csrf_token(),
            ])->assertStatus(200);

            $afterRecallRes = $this->get('/fleet/movement');
            $afterRecallRes->assertStatus(200);
            $afterRecallRes->assertDontSee('ia-mv-recall-clock-val js-recall-return-clock', false);
            $afterRecallRes->assertDontSee('class="ia-mv-quickbar"', false);
        } finally {
            Date::setTestNow();
        }
    }

    /**
     * Multi-Fleet Arrival Timeline groups outbound/returning waves in arrival order,
     * highlights tight landing gaps (<=10s) and same-destination stacks, and renders
     * bulk-recall selection controls strictly on recallable outbound waves.
     */
    public function testFleetMovementRendersArrivalTimelineWithLandingGapsAndOutboundReturningCounts(): void
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('computer_technology', 5);
        $this->planetAddUnit('small_cargo', 10);

        $startAt = Date::create(2026, 7, 1, 10, 0, 0, 'UTC');
        Date::setTestNow($startAt);

        try {
            // Wave 1: Outbound Transport to second planet
            $u1 = new UnitCollection();
            $u1->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
            $this->sendMissionToSecondPlanet($u1, new Resources(100, 0, 0, 0));

            // Advance 4 seconds and launch Wave 2 to the exact same second planet -> +4s tight same-dest gap!
            Date::setTestNow($startAt->copy()->addSeconds(4));
            $u2 = new UnitCollection();
            $u2->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 2);
            $this->sendMissionToSecondPlanet($u2, new Resources(200, 0, 0, 0));

            // Wave 3: Outbound Transport to moon, then recalled after 10s so it becomes a Returning wave
            $u3 = new UnitCollection();
            $u3->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
            $moonCoords = $this->moonService->getPlanetCoordinates();
            $this->dispatchFleet($moonCoords, $u3, new Resources(50, 0, 0, 0), PlanetType::Moon);

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
            $moonMission = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()
                ->first(fn (FleetMission $m): bool => (int)$m->type_to === PlanetType::Moon->value);
            $this->assertNotNull($moonMission);

            Date::setTestNow($startAt->copy()->addSeconds(14));
            $this->post('/ajax/fleet/dispatch/recall-fleet', [
                'fleet_mission_id' => $moonMission->id,
                '_token' => csrf_token(),
            ])->assertStatus(200);

            $response = $this->get('/fleet/movement');
            $response->assertStatus(200);

            // Timeline panel, wave filter counts, and tight-gap callout badge
            $response->assertSee('id="iaMvTimelinePanel"', false);
            $response->assertSee('id="iaMvTimelineTrack"', false);
            $response->assertSee(__('t_ingame.fleet.timeline_filter_all', ['count' => 3]));
            $response->assertSee(__('t_ingame.fleet.timeline_filter_outbound', ['count' => 2]));
            $response->assertSee(__('t_ingame.fleet.timeline_filter_returning', ['count' => 1]));
            $response->assertSee('data-tight-count="1"', false);
            $response->assertSee(__('t_ingame.fleet.timeline_tight_gaps', ['count' => 1]));

            // Tight +4s same-destination gap connector between Wave 1 and Wave 2
            $response->assertSee('ia-mv-tl-gap is-tight is-same-dest', false);
            $response->assertSee('data-gap-seconds="4"', false);
            $response->assertSee('+4s');

            // Bulk recall safeguard bar with 2 recallable outbound waves (returning wave excluded)
            $response->assertSee('id="iaMvBulkRecallBar"', false);
            $response->assertSee('data-recallable-total="2"', false);
            $response->assertSee('id="iaMvRecallSelectedBtn"', false);
            $response->assertSee('id="iaMvRecallAllBtn"', false);
            $response->assertSee(__('t_ingame.fleet.bulk_recall_all_btn', ['count' => 2]));

            $content = $response->getContent();
            $checkboxCount = $content !== false ? substr_count($content, 'class="ia-mv-select-cb js-mv-recall-checkbox"') : 0;
            $this->assertSame(2, $checkboxCount, 'Only recallable outbound rows should render a bulk-recall checkbox.');
        } finally {
            Date::setTestNow();
        }
    }

    /**
     * POST /ajax/fleet/dispatch/recall-bulk recalls selected outbound fleets or all returnable
     * outbound fleets while strictly skipping foreign fleets, returning fleets, and non-recallable missions.
     */
    public function testBulkRecallSelectedAndRecallAllEnforceOwnershipAndRecallability(): void
    {
        $this->basicSetup();
        $this->playerSetResearchLevel('computer_technology', 5);
        $this->planetAddUnit('small_cargo', 10);

        $startAt = Date::create(2026, 7, 1, 12, 0, 0, 'UTC');
        Date::setTestNow($startAt);

        try {
            // Dispatch 3 outbound fleets for current player
            for ($i = 0; $i < 3; $i++) {
                $units = new UnitCollection();
                $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
                $this->sendMissionToSecondPlanet($units, new Resources(100, 0, 0, 0));
            }

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
            $ownedMissions = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()->values();
            $this->assertCount(3, $ownedMissions);

            $mission1 = $ownedMissions[0];
            $mission2 = $ownedMissions[1];
            $mission3 = $ownedMissions[2];
            $this->assertNotNull($mission1);
            $this->assertNotNull($mission2);
            $this->assertNotNull($mission3);

            // Create a foreign player's active outbound fleet mission that must NEVER be recallable by current player
            $foreignPlanet = $this->createForeignPlanet();
            $foreignPlayer = $foreignPlanet->getPlayer();
            $this->assertNotNull($foreignPlayer);
            $foreignCoords = $foreignPlanet->getPlanetCoordinates();

            $foreignMission = new FleetMission();
            $foreignMission->user_id = $foreignPlayer->getId();
            $foreignMission->planet_id_from = $foreignPlanet->getPlanetId();
            $foreignMission->planet_id_to = $this->planetService->getPlanetId();
            $foreignMission->galaxy_from = $foreignCoords->galaxy;
            $foreignMission->system_from = $foreignCoords->system;
            $foreignMission->position_from = $foreignCoords->position;
            $foreignMission->type_from = PlanetType::Planet->value;
            $foreignMission->galaxy_to = $this->planetService->getPlanetCoordinates()->galaxy;
            $foreignMission->system_to = $this->planetService->getPlanetCoordinates()->system;
            $foreignMission->position_to = $this->planetService->getPlanetCoordinates()->position;
            $foreignMission->type_to = PlanetType::Planet->value;
            $foreignMission->mission_type = 3;
            $foreignMission->time_departure = (int)$startAt->timestamp;
            $foreignMission->time_arrival = (int)$startAt->copy()->addMinutes(30)->timestamp;
            $foreignMission->small_cargo = 2;
            $foreignMission->canceled = 0;
            $foreignMission->processed = 0;
            $foreignMission->save();

            // Advance 60s and recall mission3 first so mission3Return is a non-recallable return mission
            Date::setTestNow($startAt->copy()->addSeconds(60));
            $this->post('/ajax/fleet/dispatch/recall-fleet', [
                'fleet_mission_id' => $mission3->id,
                '_token' => csrf_token(),
            ])->assertStatus(200);

            $mission3Return = $fleetMissionService->getActiveFleetMissionsForCurrentPlayer()
                ->firstWhere('parent_id', $mission3->id);
            $this->assertNotNull($mission3Return);

            // 1. Empty selection rejected with 422
            $this->postJson(route('fleet.dispatch.recallbulk'), [
                'mode' => 'selected',
                'fleet_mission_ids' => [],
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', __('t_ingame.fleet.bulk_recall_none_selected'));

            // 2. Only foreign + returning missions rejected with 422
            $this->postJson(route('fleet.dispatch.recallbulk'), [
                'mode' => 'selected',
                'fleet_mission_ids' => [$foreignMission->id, $mission3Return->id],
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('recalled_count', 0)
                ->assertJsonPath('skipped_count', 2);

            // 3. Mixed selection [mission1 (valid), mission3Return (returning), foreignMission (other player)]
            $selectedRes = $this->postJson(route('fleet.dispatch.recallbulk'), [
                'mode' => 'selected',
                'fleet_mission_ids' => [$mission1->id, $mission3Return->id, $foreignMission->id],
            ]);
            $selectedRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('recalled_count', 1)
                ->assertJsonPath('skipped_count', 2)
                ->assertJsonPath('recalled_ids', [$mission1->id]);

            $mission1->refresh();
            $mission2->refresh();
            $foreignMission->refresh();
            $this->assertSame(1, (int)$mission1->canceled);
            $this->assertSame(0, (int)$mission2->canceled);
            $this->assertSame(0, (int)$foreignMission->canceled);

            // 4. Recall All Returnable recalls only remaining outbound mission2 (leaves returning waves & foreign untouched)
            $allRes = $this->postJson(route('fleet.dispatch.recallbulk'), [
                'mode' => 'all',
            ]);
            $allRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('recalled_count', 1)
                ->assertJsonPath('recalled_ids', [$mission2->id]);

            $mission2->refresh();
            $foreignMission->refresh();
            $this->assertSame(1, (int)$mission2->canceled);
            $this->assertSame(0, (int)$foreignMission->canceled);

            // 5. With all 3 player fleets now returning (plus 1 foreign incoming fleet), /fleet/movement omits bulk recall bar & checkboxes
            $afterAllPage = $this->get('/fleet/movement');
            $afterAllPage->assertStatus(200);
            $afterAllPage->assertSee(__('t_ingame.fleet.timeline_filter_returning', ['count' => 3]));
            $afterAllPage->assertDontSee('id="iaMvBulkRecallBar"', false);
            $afterAllPage->assertDontSee('class="ia-mv-select-cb js-mv-recall-checkbox"', false);

            // 6. Recall All when 0 returnable outbound fleets remain returns 422 cleanly
            $this->postJson(route('fleet.dispatch.recallbulk'), [
                'mode' => 'all',
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('recalled_count', 0);
        } finally {
            Date::setTestNow();
        }
    }
}
