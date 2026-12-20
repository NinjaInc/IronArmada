<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRelation;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class GalaxyDiplomacyAndIntelTest extends IsolatedAccountTestCase
{
    public function testGalaxyAjaxReturnsDiplomaticBadgesForWarAlliedNapAndIgnoresPendingOrOwnAlliance(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $viewer = User::findOrFail($this->currentUserId);
        $viewerAlliance = $allianceService->createAlliance($viewer->id, 'IRON', 'Iron Armada');

        $testGalaxy = 1;
        $testSystem = 248;
        Planet::where('galaxy', $testGalaxy)->where('system', $testSystem)->delete();

        // Pos 2: Active War alliance
        $warPlanet = $this->createForeignPlanet();
        $warUser = $this->planetUser($warPlanet);
        $warAlliance = $allianceService->createAlliance($warUser->id, 'WARX', 'Crimson Syndicate');
        $this->movePlanetTo($warPlanet->getPlanetId(), $testGalaxy, $testSystem, 2);
        $diplomacyService->declareWar($viewerAlliance->id, $viewer->id, $warAlliance->id, 'Border conflict');

        // Pos 3: Active Military Alliance (allied)
        $allyPlanet = $this->createForeignPlanet();
        $allyUser = $this->planetUser($allyPlanet);
        $allyAlliance = $allianceService->createAlliance($allyUser->id, 'ALLY', 'Solar Coalition');
        $this->movePlanetTo($allyPlanet->getPlanetId(), $testGalaxy, $testSystem, 3);
        $allyRel = $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $allyAlliance->id, AllianceRelation::TYPE_ALLIED);
        $diplomacyService->acceptPact($allyAlliance->id, $allyUser->id, $allyRel->id);

        // Pos 4: Active NAP
        $napPlanet = $this->createForeignPlanet();
        $napUser = $this->planetUser($napPlanet);
        $napAlliance = $allianceService->createAlliance($napUser->id, 'NAPP', 'Trade Guild');
        $this->movePlanetTo($napPlanet->getPlanetId(), $testGalaxy, $testSystem, 4);
        $napRel = $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $napAlliance->id, AllianceRelation::TYPE_NAP);
        $diplomacyService->acceptPact($napAlliance->id, $napUser->id, $napRel->id);

        // Pos 5: Pending proposal (must NOT appear as active)
        $pendingPlanet = $this->createForeignPlanet();
        $pendingUser = $this->planetUser($pendingPlanet);
        $pendingAlliance = $allianceService->createAlliance($pendingUser->id, 'PEND', 'Pending Union');
        $this->movePlanetTo($pendingPlanet->getPlanetId(), $testGalaxy, $testSystem, 5);
        $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $pendingAlliance->id, AllianceRelation::TYPE_ALLIED);

        // Pos 6: Own alliance teammate (must show isAllianceMember=true, diplomacyStatus=null)
        $matePlanet = $this->createForeignPlanet();
        $mateUser = $this->planetUser($matePlanet);
        $mateUser->alliance_id = $viewerAlliance->id;
        $mateUser->save();
        AllianceMember::create([
            'alliance_id' => $viewerAlliance->id,
            'user_id' => $mateUser->id,
            'joined_at' => Date::now(),
        ]);
        $this->movePlanetTo($matePlanet->getPlanetId(), $testGalaxy, $testSystem, 6);

        // Clear cached PlayerService/Factory singletons so the request sees the newly created alliance_ids.
        $freshViewer = User::findOrFail($viewer->id);
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($freshViewer);

        $response = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
        ]);
        $response->assertStatus(200);

        $rows = $this->indexRowsByPosition($response->json('system.galaxyContent'));

        // Pos 2: WAR
        $this->assertSame('war', $rows[2]['player']['diplomacyStatus']);
        $this->assertSame(__('t_ingame.galaxy.diplomacy_badge_war'), $rows[2]['player']['diplomacyBadge']);
        $this->assertSame(route('wars.index'), $rows[2]['player']['diplomacyLink']);
        $this->assertSame('war', $rows[2]['player']['actions']['alliance']['diplomacyStatus']);
        $this->assertSame(route('wars.index'), $rows[2]['player']['actions']['alliance']['diplomacyLink']);

        // Pos 3: ALLIED
        $this->assertSame('allied', $rows[3]['player']['diplomacyStatus']);
        $this->assertSame(__('t_ingame.galaxy.diplomacy_badge_allied'), $rows[3]['player']['diplomacyBadge']);
        $this->assertSame(route('alliance.index'), $rows[3]['player']['diplomacyLink']);
        $this->assertSame('allied', $rows[3]['player']['actions']['alliance']['diplomacyStatus']);

        // Pos 4: NAP
        $this->assertSame('nap', $rows[4]['player']['diplomacyStatus']);
        $this->assertSame(__('t_ingame.galaxy.diplomacy_badge_nap'), $rows[4]['player']['diplomacyBadge']);
        $this->assertSame('nap', $rows[4]['player']['actions']['alliance']['diplomacyStatus']);

        // Pos 5: Pending -> null
        $this->assertNull($rows[5]['player']['diplomacyStatus']);
        $this->assertNull($rows[5]['player']['diplomacyBadge']);

        // Pos 6: Own alliance teammate -> null diplomatic overlay, isAllianceMember = true
        $this->assertTrue($rows[6]['player']['isAllianceMember']);
        $this->assertNull($rows[6]['player']['diplomacyStatus']);
    }

    public function testGalaxyAjaxProvidesSimulateAndFlightCalcTargetIntelWithOwnedSpyReportPrefill(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $testGalaxy = 1;
        $testSystem = 249;
        $targetPosition = 7;

        Planet::where('galaxy', $testGalaxy)->where('system', $testSystem)->delete();

        $targetPlanetService = $this->createForeignPlanet();
        $targetUser = $this->planetUser($targetPlanetService);
        $this->movePlanetTo($targetPlanetService->getPlanetId(), $testGalaxy, $testSystem, $targetPosition);

        // Reload planet service at the new coordinates and attach a moon via PlanetServiceFactory.
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $reloadedTargetPlanet = $planetServiceFactory->make($targetPlanetService->getPlanetId(), true);
        $this->assertNotNull($reloadedTargetPlanet);
        $moonService = $planetServiceFactory->createMoonForPlanet($reloadedTargetPlanet, 2000000, 20);
        $moonId = $moonService->getPlanetId();

        // Bystander player with a spy report on the target (must NEVER leak to viewer).
        $bystanderPlanet = $this->createForeignPlanet();
        $bystanderUser = $this->planetUser($bystanderPlanet);
        $bystanderReport = $this->createSpyReportForViewer(
            $bystanderUser->id,
            $targetUser->id,
            $testGalaxy,
            $testSystem,
            $targetPosition,
            PlanetType::Planet->value,
        );

        // 1. Before viewer has any spy report of their own:
        $respBefore = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
        ]);
        $respBefore->assertStatus(200);
        $rowsBefore = $this->indexRowsByPosition($respBefore->json('system.galaxyContent'));
        $targetRowBefore = $rowsBefore[$targetPosition];

        $expectedPlanetCalcUrl = route('fleet.calculator.index', [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
            'position' => $targetPosition,
            'type' => PlanetType::Planet->value,
            'mission' => 1,
        ]);
        $expectedMoonCalcUrl = route('fleet.calculator.index', [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
            'position' => $targetPosition,
            'type' => PlanetType::Moon->value,
            'mission' => 1,
        ]);

        $this->assertSame($expectedPlanetCalcUrl, $targetRowBefore['player']['actions']['flightCalc']['link']);
        $this->assertTrue($targetRowBefore['player']['actions']['simulate']['available']);
        $this->assertFalse($targetRowBefore['player']['actions']['simulate']['hasSpyReport']);
        $this->assertNull($targetRowBefore['player']['actions']['simulate']['spyReportId']);
        $this->assertSame(route('simulator.index'), $targetRowBefore['player']['actions']['simulate']['link']);
        $this->assertNotEquals($bystanderReport->id, $targetRowBefore['player']['actions']['simulate']['spyReportId']);

        $planetEntryBefore = $this->findSpaceObjectByType($targetRowBefore['planets'], PlanetType::Planet->value);
        $moonEntryBefore = $this->findSpaceObjectByType($targetRowBefore['planets'], PlanetType::Moon->value);
        $this->assertNotNull($planetEntryBefore);
        $this->assertNotNull($moonEntryBefore);
        $this->assertSame($expectedPlanetCalcUrl, $planetEntryBefore['intel']['flightCalcLink']);
        $this->assertSame($expectedMoonCalcUrl, $moonEntryBefore['intel']['flightCalcLink']);
        $this->assertFalse($planetEntryBefore['intel']['hasSpyReport']);
        $this->assertFalse($moonEntryBefore['intel']['hasSpyReport']);

        // 2. Create older + newer planet spy reports and a moon spy report owned by viewer:
        $this->createSpyReportForViewer(
            $viewer->id,
            $targetUser->id,
            $testGalaxy,
            $testSystem,
            $targetPosition,
            PlanetType::Planet->value,
        );
        $latestPlanetReport = $this->createSpyReportForViewer(
            $viewer->id,
            $targetUser->id,
            $testGalaxy,
            $testSystem,
            $targetPosition,
            PlanetType::Planet->value,
        );
        $moonReport = $this->createSpyReportForViewer(
            $viewer->id,
            $targetUser->id,
            $testGalaxy,
            $testSystem,
            $targetPosition,
            PlanetType::Moon->value,
        );

        $respAfter = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
        ]);
        $respAfter->assertStatus(200);
        $rowsAfter = $this->indexRowsByPosition($respAfter->json('system.galaxyContent'));
        $targetRowAfter = $rowsAfter[$targetPosition];

        $expectedPlanetSimUrl = route('simulator.index', ['espionage_report' => $latestPlanetReport->id]);
        $expectedMoonSimUrl = route('simulator.index', ['espionage_report' => $moonReport->id]);

        $this->assertTrue($targetRowAfter['player']['actions']['simulate']['hasSpyReport']);
        $this->assertEquals($latestPlanetReport->id, $targetRowAfter['player']['actions']['simulate']['spyReportId']);
        $this->assertSame($expectedPlanetSimUrl, $targetRowAfter['player']['actions']['simulate']['link']);
        $this->assertSame(__('t_ingame.galaxy.action_simulate_spy'), $targetRowAfter['player']['actions']['simulate']['title']);

        $planetEntryAfter = $this->findSpaceObjectByType($targetRowAfter['planets'], PlanetType::Planet->value);
        $moonEntryAfter = $this->findSpaceObjectByType($targetRowAfter['planets'], PlanetType::Moon->value);
        $this->assertNotNull($planetEntryAfter);
        $this->assertNotNull($moonEntryAfter);
        $this->assertSame($expectedPlanetSimUrl, $planetEntryAfter['intel']['simulateLink']);
        $this->assertSame($expectedMoonSimUrl, $moonEntryAfter['intel']['simulateLink']);
        $this->assertEquals($moonId, $moonEntryAfter['planetId']);
    }

    public function testFleetCalculatorPrefillsTargetFromGalaxyQueryParams(): void
    {
        $response = $this->get(route('fleet.calculator.index', [
            'galaxy' => 1,
            'system' => 250,
            'position' => 9,
            'type' => 3,
            'mission' => 1,
        ]));

        $response->assertStatus(200);
        $response->assertSee('id="fcGalaxy"', false);
        $response->assertSee('id="fcSystem" class="textInput" min="1" max="499" value="250"', false);
        $response->assertSee('id="fcPosition" class="textInput" min="1" max="16" value="9"', false);
        $response->assertSee('<option value="3" selected>', false);
        $response->assertSee('<option value="1" selected>', false);
        $response->assertSee("document.getElementById('fcCalculateBtn').click();", false);
    }

    public function testGalaxyPageRendersDiplomaticLegendEntries(): void
    {
        $response = $this->get(route('galaxy.index'));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.galaxy.legend_diplomacy_war'));
        $response->assertSee(__('t_ingame.galaxy.legend_diplomacy_allied'));
        $response->assertSee(__('t_ingame.galaxy.legend_diplomacy_nap'));
    }

    private function planetUser(PlanetService $planet): User
    {
        $player = $planet->getPlayer();
        $this->assertNotNull($player);

        return $player->getUser();
    }

    private function movePlanetTo(int $planetId, int $galaxy, int $system, int $position): void
    {
        Planet::where('id', $planetId)->update([
            'galaxy' => $galaxy,
            'system' => $system,
            'planet' => $position,
        ]);
    }

    private function createSpyReportForViewer(
        int $viewerUserId,
        int $targetUserId,
        int $galaxy,
        int $system,
        int $position,
        int $planetType,
    ): EspionageReport {
        $report = new EspionageReport();
        $report->planet_galaxy = $galaxy;
        $report->planet_system = $system;
        $report->planet_position = $position;
        $report->planet_type = $planetType;
        $report->planet_user_id = $targetUserId;
        $report->resources = ['metal' => 10000, 'crystal' => 5000, 'deuterium' => 2000];
        $report->debris = [];
        $report->buildings = [];
        $report->research = ['weapon_technology' => 3, 'shielding_technology' => 2, 'armor_technology' => 4];
        $report->ships = ['light_fighter' => 15];
        $report->defense = ['rocket_launcher' => 10];
        $report->player_info = [];
        $report->save();

        $message = new Message();
        $message->user_id = $viewerUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->save();

        return $report;
    }

    /**
     * @param array<int, array<string, mixed>> $galaxyContent
     * @return array<int, array<string, mixed>>
     */
    private function indexRowsByPosition(array $galaxyContent): array
    {
        $indexed = [];
        foreach ($galaxyContent as $row) {
            $pos = (int)($row['position'] ?? 0);
            if ($pos > 0) {
                $indexed[$pos] = $row;
            }
        }

        return $indexed;
    }

    /**
     * @param array<int, array<string, mixed>> $planets
     * @return array<string, mixed>|null
     */
    private function findSpaceObjectByType(array $planets, int $planetType): array|null
    {
        foreach ($planets as $item) {
            if ((int)($item['planetType'] ?? 0) === $planetType) {
                return $item;
            }
        }

        return null;
    }
}
