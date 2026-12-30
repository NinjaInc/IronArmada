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
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\UserPreferencesService;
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

    public function testGalaxyPageRendersQuickSpySystemSweepBarWithConfiguredProbeCount(): void
    {
        $viewerPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($viewerPlayer);
        $viewerPlayer->setEspionageProbesAmount(4);
        $viewerPlayer->setResearchLevel('espionage_technology', 3);
        $viewerPlayer->save();

        $this->planetService->addUnit('espionage_probe', 12);

        $freshViewer = User::findOrFail($this->currentUserId);
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($freshViewer);

        $response = $this->get(route('galaxy.index'));
        $response->assertStatus(200);
        $response->assertSee('id="iaGalaxySweepBar"', false);
        $response->assertSee('id="iaGalaxySweepStartBtn"', false);
        $response->assertSee('id="iaGalaxySweepStopBtn"', false);
        $response->assertSee('id="iaGalaxySweepMeta"', false);
        $response->assertSee('id="iaGalaxySweepProgress"', false);
        $response->assertSee('id="iaGalaxySweepStatus"', false);
        $response->assertSee('data-sweep-mode="both"', false);
        $response->assertSee('data-sweep-mode="inactive"', false);
        $response->assertSee('data-sweep-mode="unscouted"', false);
        $response->assertSee('var spionageAmount = 4;', false);
        $response->assertSee(__('t_ingame.galaxy.sweep_mode_both'));
        $response->assertSee(__('t_ingame.galaxy.sweep_mode_inactive'));
        $response->assertSee(__('t_ingame.galaxy.sweep_mode_unscouted'));
    }

    public function testGalaxyAjaxBuildsEligibleSystemSweepTargetsSkippingFriendlyProtectedAndScoutedActive(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $viewer = User::findOrFail($this->currentUserId);
        $viewerAlliance = $allianceService->createAlliance($viewer->id, 'SWP', 'Sweep Command');

        $viewerPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($viewerPlayer);
        $viewerPlayer->setEspionageProbesAmount(4);
        $viewerPlayer->setResearchLevel('espionage_technology', 4);
        $viewerPlayer->save();

        $this->planetService->addUnit('espionage_probe', 12);
        $this->planetService->addResources(new Resources(0, 0, 50000, 0));

        $testGalaxy = 1;
        $testSystem = 251;
        Planet::where('galaxy', $testGalaxy)->where('system', $testSystem)->delete();

        // Pos 2: Inactive + Unscouted -> ELIGIBLE (isInactive=true, isUnscouted=true)
        $inactiveUnscouted = $this->createForeignPlanet();
        $inactiveUnscoutedUser = $this->planetUser($inactiveUnscouted);
        $inactiveUnscoutedUser->time = (string)Date::now()->subDays(10)->timestamp;
        $inactiveUnscoutedUser->save();
        $this->movePlanetTo($inactiveUnscouted->getPlanetId(), $testGalaxy, $testSystem, 2);

        // Pos 3: Inactive + Already Scouted -> ELIGIBLE (isInactive=true, isUnscouted=false)
        $inactiveScouted = $this->createForeignPlanet();
        $inactiveScoutedUser = $this->planetUser($inactiveScouted);
        $inactiveScoutedUser->time = (string)Date::now()->subDays(12)->timestamp;
        $inactiveScoutedUser->save();
        $this->movePlanetTo($inactiveScouted->getPlanetId(), $testGalaxy, $testSystem, 3);
        $this->createSpyReportForViewer($viewer->id, $inactiveScoutedUser->id, $testGalaxy, $testSystem, 3, PlanetType::Planet->value);

        // Pos 4: Active + Unscouted War Enemy -> ELIGIBLE (isInactive=false, isUnscouted=true)
        $warEnemy = $this->createForeignPlanet();
        $warEnemyUser = $this->planetUser($warEnemy);
        $warEnemyUser->time = (string)Date::now()->timestamp;
        $warEnemyUser->save();
        $warEnemyAlliance = $allianceService->createAlliance($warEnemyUser->id, 'FOE', 'Crimson Raiders');
        $diplomacyService->declareWar($viewerAlliance->id, $viewer->id, $warEnemyAlliance->id, 'System sweep war');
        $this->movePlanetTo($warEnemy->getPlanetId(), $testGalaxy, $testSystem, 4);

        // Pos 5: Active + Already Scouted -> EXCLUDED
        $activeScouted = $this->createForeignPlanet();
        $activeScoutedUser = $this->planetUser($activeScouted);
        $activeScoutedUser->time = (string)Date::now()->timestamp;
        $activeScoutedUser->save();
        $this->movePlanetTo($activeScouted->getPlanetId(), $testGalaxy, $testSystem, 5);
        $this->createSpyReportForViewer($viewer->id, $activeScoutedUser->id, $testGalaxy, $testSystem, 5, PlanetType::Planet->value);

        // Pos 6: Vacation Mode (unscouted) -> EXCLUDED
        $vacationPlanet = $this->createForeignPlanet();
        $vacationUser = $this->planetUser($vacationPlanet);
        $vacationUser->vacation_mode = true;
        $vacationUser->save();
        $this->movePlanetTo($vacationPlanet->getPlanetId(), $testGalaxy, $testSystem, 6);

        // Pos 7: Own Alliance Teammate (unscouted) -> EXCLUDED
        $teammatePlanet = $this->createForeignPlanet();
        $teammateUser = $this->planetUser($teammatePlanet);
        $teammateUser->alliance_id = $viewerAlliance->id;
        $teammateUser->save();
        AllianceMember::create([
            'alliance_id' => $viewerAlliance->id,
            'user_id' => $teammateUser->id,
            'joined_at' => Date::now(),
        ]);
        $this->movePlanetTo($teammatePlanet->getPlanetId(), $testGalaxy, $testSystem, 7);

        // Pos 8: Military Alliance (ALLIED) partner (unscouted) -> EXCLUDED
        $alliedPlanet = $this->createForeignPlanet();
        $alliedUser = $this->planetUser($alliedPlanet);
        $alliedAlliance = $allianceService->createAlliance($alliedUser->id, 'ALD', 'Allied Fleet');
        $allyRel = $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $alliedAlliance->id, AllianceRelation::TYPE_ALLIED);
        $diplomacyService->acceptPact($alliedAlliance->id, $alliedUser->id, $allyRel->id);
        $this->movePlanetTo($alliedPlanet->getPlanetId(), $testGalaxy, $testSystem, 8);

        // Pos 9: NAP partner (unscouted) -> EXCLUDED
        $napPlanet = $this->createForeignPlanet();
        $napUser = $this->planetUser($napPlanet);
        $napAlliance = $allianceService->createAlliance($napUser->id, 'NPT', 'Trade Pact');
        $napRel = $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $napAlliance->id, AllianceRelation::TYPE_NAP);
        $diplomacyService->acceptPact($napAlliance->id, $napUser->id, $napRel->id);
        $this->movePlanetTo($napPlanet->getPlanetId(), $testGalaxy, $testSystem, 9);

        // Clear cached PlayerService/Factory singletons so the request sees fresh alliance & probe preferences
        $freshViewer = User::findOrFail($viewer->id);
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($freshViewer);

        $response = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $testGalaxy,
            'system' => $testSystem,
        ]);
        $response->assertStatus(200);
        $response->assertJsonPath('system.settingsProbeCount', 4);
        $response->assertJsonPath('system.sweepSummary.total', 3);
        $response->assertJsonPath('system.sweepSummary.inactiveCount', 2);
        $response->assertJsonPath('system.sweepSummary.unscoutedCount', 2);
        $response->assertJsonPath('system.sweepSummary.probesPerMission', 4);
        $response->assertJsonPath('system.sweepSummary.canEspionage', true);

        $targets = $response->json('system.sweepTargets');
        $this->assertCount(3, $targets);
        $this->assertSame([2, 3, 4], array_column($targets, 'position'));

        $this->assertTrue($targets[0]['isInactive']);
        $this->assertTrue($targets[0]['isUnscouted']);
        $this->assertSame($testGalaxy . ':' . $testSystem . ':2', $targets[0]['coords']);

        $this->assertTrue($targets[1]['isInactive']);
        $this->assertFalse($targets[1]['isUnscouted']);

        $this->assertFalse($targets[2]['isInactive']);
        $this->assertTrue($targets[2]['isUnscouted']);

        // Sequential mini-fleet probe dispatch against the first sweep target sends exact configured 4 probes
        $dispatch = $this->postJson(route('fleet.dispatch.sendminifleet'), [
            'mission' => 6,
            'galaxy' => $targets[0]['galaxy'],
            'system' => $targets[0]['system'],
            'position' => $targets[0]['position'],
            'type' => $targets[0]['type'],
            'shipCount' => 4,
            'speed' => 10,
        ]);
        $dispatch->assertStatus(200);
        $dispatch->assertJsonPath('response.success', true);
        $dispatch->assertJsonPath('response.shipsSent', 4);
    }

    public function testGalaxySweepFilterModePersistsAndProbePreferenceSyncsWithIntel(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $this->assertSame('both', UserPreferencesService::getGalaxySweepMode($viewer));

        // 1. Initial /galaxy render includes inline probe controls, preset buttons, and per-mode count badges
        $initialPage = $this->get(route('galaxy.index'));
        $initialPage->assertStatus(200);
        $initialPage->assertSee('id="iaGalaxySweepProbeInput"', false);
        $initialPage->assertSee('id="iaGalaxySweepSaveProbesBtn"', false);
        $initialPage->assertSee('data-probes="1"', false);
        $initialPage->assertSee('data-probes="3"', false);
        $initialPage->assertSee('data-probes="5"', false);
        $initialPage->assertSee('data-probes="10"', false);
        $initialPage->assertSee('data-sweep-mode-count="both"', false);
        $initialPage->assertSee('data-sweep-mode-count="inactive"', false);
        $initialPage->assertSee('data-sweep-mode-count="unscouted"', false);
        $initialPage->assertSee('data-sweep-mode="both"', false);
        $initialPage->assertSee(__('t_ingame.galaxy.sweep_probes_label'));
        $initialPage->assertSee(__('t_ingame.galaxy.sweep_probes_hint'));

        // 2. Invalid sweep modes are rejected with 422
        foreach (['', 'all', 'invalid_mode'] as $badMode) {
            $this->postJson(route('galaxy.sweep-mode'), [
                'mode' => $badMode,
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', __('t_ingame.galaxy.sweep_mode_invalid'));
        }

        // 3. Valid sweep mode ('inactive') persists and survives Options page save
        $saveInactive = $this->postJson(route('galaxy.sweep-mode'), [
            'mode' => 'inactive',
        ]);
        $saveInactive->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'inactive');

        $viewer->refresh();
        $this->assertSame('inactive', UserPreferencesService::getGalaxySweepMode($viewer));

        // Saving standard Options checkboxes preserves galaxy_sweep_mode
        UserPreferencesService::saveFromRequest($viewer, ['showActivityMinutes' => 1]);
        $viewer->refresh();
        $this->assertSame('inactive', UserPreferencesService::getGalaxySweepMode($viewer));

        // Fresh /galaxy page & AJAX load both reflect the persisted 'inactive' sweep mode
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($viewer);

        $inactivePage = $this->get(route('galaxy.index'));
        $inactivePage->assertStatus(200);
        $inactivePage->assertSee('id="iaGalaxySweepBar" role="region" aria-label="' . e(__('t_ingame.galaxy.sweep_bar_label')) . '" data-sweep-mode="inactive"', false);
        $inactivePage->assertSee(__('t_ingame.galaxy.sweep_btn_inactive', ['count' => 0]));

        $coords = $this->planetService->getPlanetCoordinates();
        $ajaxInactive = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);
        $ajaxInactive->assertStatus(200);
        $ajaxInactive->assertJsonPath('system.sweepSummary.sweepMode', 'inactive');

        // Switch to 'unscouted' and verify persistence
        $this->postJson(route('galaxy.sweep-mode'), ['mode' => 'unscouted'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'unscouted');

        $viewer->refresh();
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($viewer);

        $unscoutedPage = $this->get(route('galaxy.index'));
        $unscoutedPage->assertStatus(200);
        $unscoutedPage->assertSee('data-sweep-mode="unscouted"', false);
        $unscoutedPage->assertSee(__('t_ingame.galaxy.sweep_btn_unscouted', ['count' => 0]));

        // 4. Updating probe preference via shared POST /ajax/intel/probes syncs /galaxy AND /intel
        $probeRes = $this->postJson(route('intel.probes'), [
            'espionage_probes_amount' => 5,
        ]);
        $probeRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('probes_per_mission', 5);

        $viewer->refresh();
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs($viewer);

        $syncedGalaxy = $this->get(route('galaxy.index'));
        $syncedGalaxy->assertStatus(200);
        $syncedGalaxy->assertSee('var spionageAmount = 5;', false);
        $syncedGalaxy->assertSee('value="5"', false);

        $syncedAjax = $this->postJson(route('galaxy.ajax'), [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);
        $syncedAjax->assertStatus(200);
        $syncedAjax->assertJsonPath('system.settingsProbeCount', 5);
        $syncedAjax->assertJsonPath('system.sweepSummary.probesPerMission', 5);

        $syncedIntel = $this->get(route('intel.index'));
        $syncedIntel->assertStatus(200);
        $syncedIntel->assertSee('id="iaIntelProbesPerScan">5<', false);
        $syncedIntel->assertSee('id="iaIntelProbeCountInput"', false);
        $syncedIntel->assertSee('value="5"', false);
    }

    public function testGalaxyAjaxReturnsScanAgeFreshnessPillAndOpenInIntelBoardShortcutForPersonalAndAllianceScans(): void
    {
        $allianceService = resolve(AllianceService::class);
        $intelService = resolve(EspionageIntelService::class);
        $planetServiceFactory = resolve(PlanetServiceFactory::class);

        $viewer = User::findOrFail($this->currentUserId);
        $viewerAlliance = $allianceService->createAlliance($viewer->id, 'SCOUT', 'Scout Wing');

        // Teammate in viewer's alliance
        $teammatePlanet = $this->createForeignPlanet();
        $teammateUser = $this->planetUser($teammatePlanet);
        $teammateUser->alliance_id = $viewerAlliance->id;
        $teammateUser->save();
        AllianceMember::create([
            'alliance_id' => $viewerAlliance->id,
            'user_id' => $teammateUser->id,
            'joined_at' => Date::now(),
        ]);

        // Outsider in rival alliance (shares must NEVER leak)
        $outsiderPlanet = $this->createForeignPlanet();
        $outsiderUser = $this->planetUser($outsiderPlanet);
        $allianceService->createAlliance($outsiderUser->id, 'OUT', 'Outsiders');

        $testGalaxy = 1;
        $testSystem = 252;
        Planet::where('galaxy', $testGalaxy)->where('system', $testSystem)->delete();

        // Pos 2: Fresh personal planet scan (4h old) + Stale personal moon scan (36h old)
        $targetA = $this->createForeignPlanet();
        $targetAUser = $this->planetUser($targetA);
        $this->movePlanetTo($targetA->getPlanetId(), $testGalaxy, $testSystem, 2);
        $reloadedTargetA = $planetServiceFactory->make($targetA->getPlanetId(), true);
        $this->assertNotNull($reloadedTargetA);
        $planetServiceFactory->createMoonForPlanet($reloadedTargetA, 2000000, 20);

        $freshPersonalReport = $this->createSpyReportForViewer(
            $viewer->id,
            $targetAUser->id,
            $testGalaxy,
            $testSystem,
            2,
            PlanetType::Planet->value,
            4 * 60,
        );
        $staleMoonReport = $this->createSpyReportForViewer(
            $viewer->id,
            $targetAUser->id,
            $testGalaxy,
            $testSystem,
            2,
            PlanetType::Moon->value,
            36 * 60,
        );

        // Pos 3: Active Alliance Shared Intel scan by teammate (2h old, viewer has no personal scan)
        $targetB = $this->createForeignPlanet();
        $targetBUser = $this->planetUser($targetB);
        $this->movePlanetTo($targetB->getPlanetId(), $testGalaxy, $testSystem, 3);
        $allySharedReport = $this->createSpyReportForViewer(
            $teammateUser->id,
            $targetBUser->id,
            $testGalaxy,
            $testSystem,
            3,
            PlanetType::Planet->value,
            2 * 60,
        );
        app()->forgetInstance(PlayerServiceFactory::class);
        $teammatePlayer = resolve(PlayerServiceFactory::class)->make($teammateUser->id);
        $intelService->shareReportWithAlliance($teammatePlayer, $allySharedReport->id, 48, 'Fresh ally scan');

        // Pos 4: Expired teammate alliance share + rival outsider share -> must remain UNSCOUTED
        $targetC = $this->createForeignPlanet();
        $targetCUser = $this->planetUser($targetC);
        $this->movePlanetTo($targetC->getPlanetId(), $testGalaxy, $testSystem, 4);
        $expiredAllyReport = $this->createSpyReportForViewer(
            $teammateUser->id,
            $targetCUser->id,
            $testGalaxy,
            $testSystem,
            4,
            PlanetType::Planet->value,
            60,
        );
        $expiredShare = $intelService->shareReportWithAlliance($teammatePlayer, $expiredAllyReport->id, 24);
        $expiredShare->expires_at = Date::now()->subHour();
        $expiredShare->save();

        $outsiderReport = $this->createSpyReportForViewer(
            $outsiderUser->id,
            $targetCUser->id,
            $testGalaxy,
            $testSystem,
            4,
            PlanetType::Planet->value,
            30,
        );
        app()->forgetInstance(PlayerServiceFactory::class);
        $outsiderPlayer = resolve(PlayerServiceFactory::class)->make($outsiderUser->id);
        $intelService->shareReportWithAlliance($outsiderPlayer, $outsiderReport->id, 48);

        // Reload acting viewer so alliance_id is fresh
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

        // Pos 2: Personal fresh planet (4h) + Personal stale moon (STALE 1d)
        $row2 = $rows[2];
        $planet2 = $this->findSpaceObjectByType($row2['planets'], PlanetType::Planet->value);
        $moon2 = $this->findSpaceObjectByType($row2['planets'], PlanetType::Moon->value);
        $this->assertNotNull($planet2);
        $this->assertNotNull($moon2);

        $expectedCoords2 = $testGalaxy . ':' . $testSystem . ':2';
        $expectedIntelUrl2 = route('intel.index', ['search' => $expectedCoords2]);

        $this->assertTrue($planet2['intel']['hasSpyReport']);
        $this->assertSame($freshPersonalReport->id, $planet2['intel']['spyReportId']);
        $this->assertSame('personal', $planet2['intel']['spySource']);
        $this->assertSame('4h', $planet2['intel']['scanAgeShort']);
        $this->assertFalse($planet2['intel']['scanIsStale']);
        $this->assertSame('4h', $planet2['intel']['scanBadgeLabel']);
        $this->assertSame($expectedIntelUrl2, $planet2['intel']['intelBoardLink']);
        $this->assertSame(__('t_ingame.galaxy.action_open_intel'), $planet2['intel']['intelBoardTitle']);

        // Player tooltip action mirrors planet intelBoard shortcut
        $this->assertTrue($row2['player']['actions']['intelBoard']['available']);
        $this->assertSame($expectedIntelUrl2, $row2['player']['actions']['intelBoard']['link']);
        $this->assertSame('4h', $row2['player']['actions']['intelBoard']['scanBadgeLabel']);
        $this->assertFalse($row2['player']['actions']['intelBoard']['scanIsStale']);

        // Moon is stale (>=24h)
        $this->assertTrue($moon2['intel']['hasSpyReport']);
        $this->assertSame($staleMoonReport->id, $moon2['intel']['spyReportId']);
        $this->assertSame('1d', $moon2['intel']['scanAgeShort']);
        $this->assertTrue($moon2['intel']['scanIsStale']);
        $this->assertSame(__('t_ingame.galaxy.scan_badge_stale', ['age' => '1d']), $moon2['intel']['scanBadgeLabel']);
        $this->assertSame($expectedIntelUrl2, $moon2['intel']['intelBoardLink']);

        // Pos 3: Active Alliance Shared Intel scan links straight to Alliance Intel scope
        $row3 = $rows[3];
        $planet3 = $this->findSpaceObjectByType($row3['planets'], PlanetType::Planet->value);
        $this->assertNotNull($planet3);

        $expectedCoords3 = $testGalaxy . ':' . $testSystem . ':3';
        $expectedAllyIntelUrl3 = route('intel.index', [
            'scope' => EspionageIntelService::SCOPE_ALLIANCE,
            'search' => $expectedCoords3,
        ]);

        $this->assertTrue($planet3['intel']['hasSpyReport']);
        $this->assertSame($allySharedReport->id, $planet3['intel']['spyReportId']);
        $this->assertSame('alliance', $planet3['intel']['spySource']);
        $this->assertSame('2h', $planet3['intel']['scanAgeShort']);
        $this->assertFalse($planet3['intel']['scanIsStale']);
        $this->assertSame('2h', $planet3['intel']['scanBadgeLabel']);
        $this->assertSame($expectedAllyIntelUrl3, $planet3['intel']['intelBoardLink']);
        $this->assertTrue($row3['player']['actions']['intelBoard']['available']);
        $this->assertSame('alliance', $row3['player']['actions']['intelBoard']['scanSource']);
        $this->assertSame($expectedAllyIntelUrl3, $row3['player']['actions']['intelBoard']['link']);

        // Pos 4: Expired teammate share + rival outsider share never leak
        $row4 = $rows[4];
        $planet4 = $this->findSpaceObjectByType($row4['planets'], PlanetType::Planet->value);
        $this->assertNotNull($planet4);
        $this->assertFalse($planet4['intel']['hasSpyReport']);
        $this->assertNull($planet4['intel']['spyReportId']);
        $this->assertNull($planet4['intel']['scanBadgeLabel']);
        $this->assertNull($planet4['intel']['intelBoardLink']);
        $this->assertFalse($row4['player']['actions']['intelBoard']['available']);
        $this->assertNull($row4['player']['actions']['intelBoard']['link']);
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
        int $ageMinutes = 0,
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
        if ($ageMinutes > 0) {
            $ts = Date::now()->subMinutes($ageMinutes);
            $report->created_at = $ts;
            $report->updated_at = $ts;
        }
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
