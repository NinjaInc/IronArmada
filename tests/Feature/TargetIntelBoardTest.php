<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRelation;
use OGame\Models\AllianceSharedIntel;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class TargetIntelBoardTest extends IsolatedAccountTestCase
{
    public function testEmptyIntelBoardRendersAndNavigationLinksExist(): void
    {
        $intelRes = $this->get(route('intel.index'));
        $intelRes->assertStatus(200);
        $intelRes->assertSee(__('t_ingame.intel.title'), false);
        $intelRes->assertSee(__('t_ingame.intel.empty_title'), false);
        $intelRes->assertSee(route('intel.index'), false);

        $messagesRes = $this->get(route('messages.index'));
        $messagesRes->assertStatus(200);
        $messagesRes->assertSee(route('intel.index'), false);
        $messagesRes->assertSee(__('t_ingame.messages.open_intel_board'), false);
    }

    public function testDeduplicatesLatestReportPerPlanetAndMoonAndIsolatesOwnership(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $targetPlanet = $this->createForeignPlanet();
        $targetCoords = $targetPlanet->getPlanetCoordinates();
        $targetUserId = $this->planetUser($targetPlanet)->id;

        $otherSpyPlanet = $this->createForeignPlanet();
        $otherSpyUserId = $this->planetUser($otherSpyPlanet)->id;

        // Older planet scan (100k metal)
        $olderReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $targetUserId,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 100000, 'crystal' => 0, 'deuterium' => 0],
            ships: ['light_fighter' => 10],
            defense: ['rocket_launcher' => 5],
            activityMinutes: 5,
            ageMinutes: 120,
        );

        // Newer planet scan (400k metal, 200k crystal, 0 ships, 0 defense)
        $newerReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $targetUserId,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 400000, 'crystal' => 200000, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 75,
            ageMinutes: 15,
        );

        // Moon scan at the exact same coordinates — must remain a distinct row!
        $moonReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $targetUserId,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Moon->value,
            resources: ['metal' => 50000, 'crystal' => 50000, 'deuterium' => 0],
            ships: ['small_cargo' => 2],
            defense: [],
            activityMinutes: 25,
            ageMinutes: 10,
        );

        // Another player's report for a secret rich planet — must NEVER leak!
        $secretPlanet = $this->createForeignPlanet();
        $secretCoords = $secretPlanet->getPlanetCoordinates();
        $this->createOwnedEspionageReport(
            ownerUserId: $otherSpyUserId,
            targetUserId: $this->planetUser($secretPlanet)->id,
            galaxy: $secretCoords->galaxy,
            system: $secretCoords->system,
            position: $secretCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 9999999, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 90,
            ageMinutes: 5,
        );

        $playerService = resolve(PlayerServiceFactory::class)->make($viewer->id);
        $intelService = resolve(EspionageIntelService::class);
        $board = $intelService->getTargetIntelBoard($playerService);

        $this->assertSame(2, $board['summary']['total_targets']);
        $this->assertCount(2, $board['targets']);

        // Sorted by loot desc: planet (300k loot) first, moon (50k loot) second
        $planetRow = $board['targets'][0];
        $moonRow = $board['targets'][1];

        $this->assertSame($newerReport->id, $planetRow['report_id']);
        $this->assertNotSame($olderReport->id, $planetRow['report_id']);
        $this->assertSame(2, $planetRow['scans_count']);
        $this->assertFalse($planetRow['is_moon']);
        $this->assertSame(50, $planetRow['loot_percentage']);
        $this->assertSame(300000, $planetRow['loot_total']);
        $this->assertTrue($planetRow['is_undefended']);
        $this->assertSame(0, $planetRow['fleet_value']);
        $this->assertSame(0, $planetRow['defense_value']);
        $this->assertSame('cold', $planetRow['activity_bucket']);

        // Exact cargo counts at Hyperspace Tech 0 (SC = 5,000, LC = 25,000)
        $expectedSc = (int)ceil(300000 / $board['summary']['small_cargo_cap']);
        $expectedLc = (int)ceil(300000 / $board['summary']['large_cargo_cap']);
        $this->assertSame($expectedSc, $planetRow['small_cargos_needed']);
        $this->assertSame($expectedLc, $planetRow['large_cargos_needed']);

        $this->assertStringContainsString('am202=' . $expectedSc, $planetRow['raid_sc_url']);
        $this->assertStringContainsString('am203=' . $expectedLc, $planetRow['raid_lc_url']);
        $this->assertStringContainsString('mission=1', $planetRow['raid_lc_url']);
        $this->assertStringContainsString('espionage_report=' . $newerReport->id, $planetRow['simulate_url']);
        $this->assertStringContainsString('galaxy=' . $targetCoords->galaxy, $planetRow['flight_calc_url']);
        $this->assertStringContainsString('type=' . PlanetType::Planet->value, $planetRow['flight_calc_url']);

        // Moon row check
        $this->assertSame($moonReport->id, $moonRow['report_id']);
        $this->assertTrue($moonRow['is_moon']);
        $this->assertSame(PlanetType::Moon->value, $moonRow['planet_type']);
        $this->assertSame(50000, $moonRow['loot_total']);
        $this->assertFalse($moonRow['is_undefended']);
        $this->assertSame(8000, $moonRow['fleet_value']); // 2 small cargos * (2000m + 2000c)
        $this->assertSame('warm', $moonRow['activity_bucket']);
    }

    public function testDiscovererClassComputes75PercentLootAndAdjustedCargos(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $viewer->character_class = CharacterClass::DISCOVERER->value;
        $viewer->save();

        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $freshViewer = User::findOrFail($viewer->id);
        $this->actingAs($freshViewer);
        $playerService = resolve(PlayerServiceFactory::class)->make($freshViewer->id);

        $targetPlanet = $this->createForeignPlanet();
        $coords = $targetPlanet->getPlanetCoordinates();

        $this->createOwnedEspionageReport(
            ownerUserId: $freshViewer->id,
            targetUserId: $this->planetUser($targetPlanet)->id,
            galaxy: $coords->galaxy,
            system: $coords->system,
            position: $coords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 200000, 'crystal' => 100000, 'deuterium' => 100000],
            ships: [],
            defense: [],
            activityMinutes: 80,
            ageMinutes: 5,
        );

        $board = resolve(EspionageIntelService::class)->getTargetIntelBoard($playerService);

        $this->assertSame(75, $board['summary']['loot_percentage']);
        $this->assertSame(300000, $board['targets'][0]['loot_total']); // 75% of 400k
        $this->assertSame(
            (int)ceil(300000 / $board['summary']['large_cargo_cap']),
            $board['targets'][0]['large_cargos_needed']
        );
    }

    public function testDiplomacyOverlaysSortingAndFilteringWorkEndToEnd(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $viewer = User::findOrFail($this->currentUserId);
        $viewerAlliance = $allianceService->createAlliance($viewer->id, 'IRON', 'Iron Armada');

        // Target A: WAR alliance, modest loot (100k), hot (<15m), older scan (180m), defended
        $warPlanet = $this->createForeignPlanet();
        $warUser = $this->planetUser($warPlanet);
        $warAlliance = $allianceService->createAlliance($warUser->id, 'WRX', 'Crimson Syndicate');
        $diplomacyService->declareWar($viewerAlliance->id, $viewer->id, $warAlliance->id, 'Raid war');
        $warCoords = $warPlanet->getPlanetCoordinates();
        $warReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $warUser->id,
            galaxy: $warCoords->galaxy,
            system: $warCoords->system,
            position: $warCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 200000, 'crystal' => 0, 'deuterium' => 0],
            ships: ['cruiser' => 5],
            defense: ['rocket_launcher' => 20],
            activityMinutes: 8,
            ageMinutes: 180,
        );

        // Target B: ALLIED alliance, huge loot (1M -> 500k loot), cold (>60m), freshest scan (5m), undefended
        $allyPlanet = $this->createForeignPlanet();
        $allyUser = $this->planetUser($allyPlanet);
        $allyAlliance = $allianceService->createAlliance($allyUser->id, 'ALY', 'Solar Pact');
        $allyRel = $diplomacyService->proposePact($viewerAlliance->id, $viewer->id, $allyAlliance->id, AllianceRelation::TYPE_ALLIED);
        $diplomacyService->acceptPact($allyAlliance->id, $allyUser->id, $allyRel->id);
        $allyCoords = $allyPlanet->getPlanetCoordinates();
        $allyReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $allyUser->id,
            galaxy: $allyCoords->galaxy,
            system: $allyCoords->system,
            position: $allyCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 1000000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 90,
            ageMinutes: 5,
        );

        // Target C: Neutral, medium loot (600k -> 300k loot), warm (30m), mid age (40m), undefended
        $neutralPlanet = $this->createForeignPlanet();
        $neutralUser = $this->planetUser($neutralPlanet);
        $neutralCoords = $neutralPlanet->getPlanetCoordinates();
        $neutralReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $neutralUser->id,
            galaxy: $neutralCoords->galaxy,
            system: $neutralCoords->system,
            position: $neutralCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 600000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 30,
            ageMinutes: 40,
        );

        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $freshViewer = User::findOrFail($viewer->id);
        $this->actingAs($freshViewer);
        $playerService = resolve(PlayerServiceFactory::class)->make($freshViewer->id);
        $intelService = resolve(EspionageIntelService::class);

        // 1. Default sort (loot desc): Ally (500k) -> Neutral (300k) -> War (100k)
        $byLoot = $intelService->getTargetIntelBoard($playerService, 'loot', 'desc');
        $this->assertSame([$allyReport->id, $neutralReport->id, $warReport->id], array_column($byLoot['targets'], 'report_id'));
        $this->assertSame(1, $byLoot['summary']['war_targets']);
        $this->assertSame(2, $byLoot['summary']['undefended_targets']);

        // 2. Sort by diplomacy asc (WAR first -> Neutral -> Allied)
        $byDip = $intelService->getTargetIntelBoard($playerService, 'diplomacy', 'asc');
        $this->assertSame([$warReport->id, $neutralReport->id, $allyReport->id], array_column($byDip['targets'], 'report_id'));

        // 3. Sort by age asc (freshest first: Ally 5m -> Neutral 40m -> War 180m)
        $byAge = $intelService->getTargetIntelBoard($playerService, 'age', 'asc');
        $this->assertSame([$allyReport->id, $neutralReport->id, $warReport->id], array_column($byAge['targets'], 'report_id'));

        // 4. Sort by activity desc (coldest first: Ally 90m -> Neutral 30m -> War 8m)
        $byAct = $intelService->getTargetIntelBoard($playerService, 'activity', 'desc');
        $this->assertSame([$allyReport->id, $neutralReport->id, $warReport->id], array_column($byAct['targets'], 'report_id'));

        // 5. Filter: diplomacy=war
        $warOnly = $intelService->getTargetIntelBoard($playerService, 'loot', 'desc', ['diplomacy' => 'war']);
        $this->assertSame([$warReport->id], array_column($warOnly['targets'], 'report_id'));

        // 6. Filter: diplomacy=hostile_or_neutral (hides Allied!)
        $hostileOrNeutral = $intelService->getTargetIntelBoard($playerService, 'loot', 'desc', ['diplomacy' => 'hostile_or_neutral']);
        $this->assertSame([$neutralReport->id, $warReport->id], array_column($hostileOrNeutral['targets'], 'report_id'));

        // 7. Filter: undefended_only + min_loot=200000 + search neutral player
        $filtered = $intelService->getTargetIntelBoard($playerService, 'loot', 'desc', [
            'undefended_only' => true,
            'min_loot' => 200000,
            'search' => $neutralUser->username,
        ]);
        $this->assertSame([$neutralReport->id], array_column($filtered['targets'], 'report_id'));

        // 8. HTTP page renders WAR row highlight, badges, commander profile links, and Re-spy button
        $response = $this->get(route('intel.index', ['sort' => 'diplomacy', 'dir' => 'asc']));
        $response->assertStatus(200);
        $response->assertSee('ia-intel-row-war', false);
        $response->assertSee('[' . $warAlliance->alliance_tag . ']', false);
        $response->assertSee(route('profile.show', ['userId' => $warUser->id]), false);
        $response->assertSee('js-intel-respy', false);
        $response->assertSee(route('simulator.index', ['espionage_report' => $warReport->id]), false);
    }

    public function testUnalliedCommanderSeesAllianceNoticeAndCannotShare(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $targetPlanet = $this->createForeignPlanet();
        $coords = $targetPlanet->getPlanetCoordinates();

        $report = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $this->planetUser($targetPlanet)->id,
            galaxy: $coords->galaxy,
            system: $coords->system,
            position: $coords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 10,
        );

        $res = $this->get(route('intel.index', ['scope' => 'alliance']));
        $res->assertStatus(200);
        $res->assertSee(__('t_ingame.intel.no_alliance_title'), false);

        $shareRes = $this->postJson(route('intel.share'), [
            'espionage_report_id' => $report->id,
            'ttl_hours' => 48,
        ]);
        $shareRes->assertStatus(422);
        $shareRes->assertJsonPath('success', false);
        $shareRes->assertJsonPath('message', __('t_ingame.intel.error_no_alliance'));
    }

    public function testAllianceSharedIntelDeduplicationVisibilityExpirySimulatorAndPermissions(): void
    {
        $allianceService = resolve(AllianceService::class);
        $intelService = resolve(EspionageIntelService::class);

        // Founder (viewer) + Teammate in [IRON]
        $founder = User::findOrFail($this->currentUserId);
        $alliance = $allianceService->createAlliance($founder->id, 'IRON', 'Iron Armada');

        $teammatePlanet = $this->createForeignPlanet();
        $teammate = $this->planetUser($teammatePlanet);
        $teammate->alliance_id = $alliance->id;
        $teammate->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $teammate->id,
            'joined_at' => Date::now(),
        ]);

        // Outsider in rival alliance [OUT]
        $outsiderPlanet = $this->createForeignPlanet();
        $outsider = $this->planetUser($outsiderPlanet);
        $allianceService->createAlliance($outsider->id, 'OUT', 'Rival Syndicate');

        // Target planet scanned twice by Teammate (older & newer)
        $targetPlanet = $this->createForeignPlanet();
        $targetUser = $this->planetUser($targetPlanet);
        $coords = $targetPlanet->getPlanetCoordinates();

        $olderReport = $this->createOwnedEspionageReport(
            ownerUserId: $teammate->id,
            targetUserId: $targetUser->id,
            galaxy: $coords->galaxy,
            system: $coords->system,
            position: $coords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 100000, 'crystal' => 0, 'deuterium' => 0],
            ships: ['light_fighter' => 5],
            defense: [],
            activityMinutes: 10,
            ageMinutes: 90,
        );

        $newerReport = $this->createOwnedEspionageReport(
            ownerUserId: $teammate->id,
            targetUserId: $targetUser->id,
            galaxy: $coords->galaxy,
            system: $coords->system,
            position: $coords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 800000, 'crystal' => 400000, 'deuterium' => 0],
            ships: ['cruiser' => 12],
            defense: [],
            activityMinutes: 75,
            ageMinutes: 10,
        );

        // 1. Founder cannot share Teammate's unowned report
        $this->switchActingUser($founder->id);
        $unownedShare = $this->postJson(route('intel.share'), [
            'espionage_report_id' => $newerReport->id,
            'ttl_hours' => 48,
        ]);
        $unownedShare->assertStatus(422);
        $unownedShare->assertJsonPath('message', __('t_ingame.intel.error_report_not_owned'));

        // 2. Teammate shares both older & newer scans (with tactical note & 24h TTL on newer)
        $this->switchActingUser($teammate->id);
        $this->postJson(route('intel.share'), [
            'espionage_report_id' => $olderReport->id,
            'ttl_hours' => 48,
            'note' => 'Old scan',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $shareNewRes = $this->postJson(route('intel.share'), [
            'espionage_report_id' => $newerReport->id,
            'ttl_hours' => 24,
            'note' => 'Fleet sitting, coordinate ACS!',
        ]);
        $shareNewRes->assertStatus(200);
        $shareNewRes->assertJsonPath('success', true);
        $shareNewRes->assertJsonPath('share.report_id', $newerReport->id);
        $shareNewRes->assertJsonPath('share.note', 'Fleet sitting, coordinate ACS!');

        // 3. Founder views Alliance Intel tab -> deduplicated to newest report, shows sharer & note!
        $this->switchActingUser($founder->id);
        $founderService = resolve(PlayerServiceFactory::class)->make($founder->id);
        $allianceBoard = $intelService->getTargetIntelBoard(
            $founderService,
            'loot',
            'desc',
            [],
            EspionageIntelService::SCOPE_ALLIANCE
        );

        $this->assertSame(EspionageIntelService::SCOPE_ALLIANCE, $allianceBoard['scope']);
        $this->assertSame(1, $allianceBoard['tab_counts']['alliance']);
        $this->assertCount(1, $allianceBoard['targets']);

        $row = $allianceBoard['targets'][0];
        $this->assertSame($newerReport->id, $row['report_id']);
        $this->assertSame(2, $row['scans_count']);
        $this->assertSame($teammate->username, $row['shared_by_name']);
        $this->assertSame('Fleet sitting, coordinate ACS!', $row['shared_note']);
        $this->assertTrue($row['can_unshare']); // Founder has alliance management permissions

        // HTTP render of /intel?scope=alliance shows sharer, note, and expiry
        $alliancePage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $alliancePage->assertStatus(200);
        $alliancePage->assertSee((string)$teammate->username);
        $alliancePage->assertSee('Fleet sitting, coordinate ACS!', false);
        $alliancePage->assertSee('[IRON]', false);

        // 4. Founder can pre-fill Combat Simulator from Teammate's active shared alliance report!
        $this->assertTrue($intelService->canAccessEspionageReport($founderService, $newerReport->id));
        $simFounder = $this->get(route('simulator.index', ['espionage_report' => $newerReport->id]));
        $simFounder->assertStatus(200);
        $simFounder->assertSee((string)$targetUser->username);

        // 5. Outsider (different alliance) sees ZERO rows on Alliance Intel & CANNOT simulate shared report!
        $this->switchActingUser($outsider->id);
        $outsiderService = resolve(PlayerServiceFactory::class)->make($outsider->id);
        $outsiderBoard = $intelService->getTargetIntelBoard(
            $outsiderService,
            'loot',
            'desc',
            [],
            EspionageIntelService::SCOPE_ALLIANCE
        );
        $this->assertCount(0, $outsiderBoard['targets']);
        $this->assertSame(0, $outsiderBoard['tab_counts']['alliance']);
        $this->assertFalse($intelService->canAccessEspionageReport($outsiderService, $newerReport->id));

        // 6. Another regular teammate (non-sharer, non-officer) CANNOT unshare Teammate's share
        $otherMatePlanet = $this->createForeignPlanet();
        $otherMate = $this->planetUser($otherMatePlanet);
        $otherMate->alliance_id = $alliance->id;
        $otherMate->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $otherMate->id,
            'joined_at' => Date::now(),
        ]);

        $this->switchActingUser($otherMate->id);
        $unauthUnshare = $this->postJson(route('intel.unshare'), [
            'espionage_report_id' => $newerReport->id,
        ]);
        $unauthUnshare->assertStatus(422);
        $unauthUnshare->assertJsonPath('message', __('t_ingame.intel.error_cannot_unshare'));

        // 7. Expiry: once expires_at passes, report disappears from Alliance Intel & Simulator access ends!
        AllianceSharedIntel::where('espionage_report_id', $newerReport->id)
            ->update(['expires_at' => Date::now()->subMinute()]);

        $this->switchActingUser($founder->id);
        $founderServiceFresh = resolve(PlayerServiceFactory::class)->make($founder->id);
        $this->assertFalse($intelService->canAccessEspionageReport($founderServiceFresh, $newerReport->id));

        $afterExpiryBoard = $intelService->getTargetIntelBoard(
            $founderServiceFresh,
            'loot',
            'desc',
            [],
            EspionageIntelService::SCOPE_ALLIANCE
        );
        // Only the still-active olderReport (48h TTL) remains!
        $this->assertCount(1, $afterExpiryBoard['targets']);
        $this->assertSame($olderReport->id, $afterExpiryBoard['targets'][0]['report_id']);

        // 8. Founder (alliance officer) CAN unshare the remaining report
        $unshareRes = $this->postJson(route('intel.unshare'), [
            'espionage_report_id' => $olderReport->id,
        ]);
        $unshareRes->assertStatus(200);
        $unshareRes->assertJsonPath('success', true);

        $emptyBoard = $intelService->getTargetIntelBoard(
            $founderServiceFresh,
            'loot',
            'desc',
            [],
            EspionageIntelService::SCOPE_ALLIANCE
        );
        $this->assertCount(0, $emptyBoard['targets']);
        $this->assertSame(0, $emptyBoard['tab_counts']['alliance']);
    }

    public function testQuickSpyProbePreferenceUpdatePersistsAndValidates(): void
    {
        $viewer = User::findOrFail($this->currentUserId);

        // Initial page renders probe preference bar & preset buttons
        $initialRes = $this->get(route('intel.index'));
        $initialRes->assertStatus(200);
        $initialRes->assertSee('id="iaIntelProbeCountInput"', false);
        $initialRes->assertSee('id="iaIntelSaveProbesBtn"', false);
        $initialRes->assertSee('js-intel-probe-preset', false);

        // Save a custom probe count via AJAX endpoint
        $saveRes = $this->postJson(route('intel.probes'), [
            'espionage_probes_amount' => 7,
        ]);
        $saveRes->assertStatus(200);
        $saveRes->assertJsonPath('success', true);
        $saveRes->assertJsonPath('probes_per_mission', 7);
        $saveRes->assertJsonPath('message', __('t_ingame.intel.probes_saved', ['count' => 7]));

        // Verify persisted on users.espionage_probes_amount and via PlayerService
        $freshUser = User::findOrFail($viewer->id);
        $this->assertSame(7, (int)$freshUser->espionage_probes_amount);

        $this->switchActingUser($viewer->id);
        $playerService = resolve(PlayerServiceFactory::class)->make($viewer->id);
        $this->assertSame(7, $playerService->getEspionageProbesAmount());

        // Subsequent GET /intel renders the saved preference
        $updatedRes = $this->get(route('intel.index'));
        $updatedRes->assertStatus(200);
        $updatedRes->assertSee('<span id="iaIntelProbesPerScan">7</span>', false);
        $updatedRes->assertSee('value="7"', false);

        // Reject invalid values without mutating stored preference
        foreach ([0, -3, EspionageIntelService::MAX_PROBE_COUNT + 1, 'abc'] as $badValue) {
            $badRes = $this->postJson(route('intel.probes'), [
                'espionage_probes_amount' => $badValue,
            ]);
            $badRes->assertStatus(422);
            $badRes->assertJsonPath('success', false);
        }

        $stillFreshUser = User::findOrFail($viewer->id);
        $this->assertSame(7, (int)$stillFreshUser->espionage_probes_amount);
    }

    public function testStaleTargetIndicatorAndStaleOnlyFilterPreset(): void
    {
        $viewer = User::findOrFail($this->currentUserId);

        // Fresh scan: 2 hours old (120m -> NOT stale)
        $freshPlanet = $this->createForeignPlanet();
        $freshCoords = $freshPlanet->getPlanetCoordinates();
        $freshReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $this->planetUser($freshPlanet)->id,
            galaxy: $freshCoords->galaxy,
            system: $freshCoords->system,
            position: $freshCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 500000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 75,
            ageMinutes: 120,
        );

        // Stale scan: 30 hours old (1800m -> STALE >24h)
        $stalePlanet = $this->createForeignPlanet();
        $staleCoords = $stalePlanet->getPlanetCoordinates();
        $staleReport = $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $this->planetUser($stalePlanet)->id,
            galaxy: $staleCoords->galaxy,
            system: $staleCoords->system,
            position: $staleCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 200000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 90,
            ageMinutes: 1800,
        );

        $playerService = resolve(PlayerServiceFactory::class)->make($viewer->id);
        $intelService = resolve(EspionageIntelService::class);

        // Full board flags stale_targets=1 and marks only the 30h report as is_stale=true
        $fullBoard = $intelService->getTargetIntelBoard($playerService, 'loot', 'desc');
        $this->assertSame(2, $fullBoard['summary']['total_targets']);
        $this->assertSame(1, $fullBoard['summary']['stale_targets']);

        $rowsById = [];
        foreach ($fullBoard['targets'] as $row) {
            $rowsById[$row['report_id']] = $row;
        }
        $this->assertFalse($rowsById[$freshReport->id]['is_stale']);
        $this->assertTrue($rowsById[$staleReport->id]['is_stale']);

        // Service-level stale_only filter returns only the stale target
        $staleBoard = $intelService->getTargetIntelBoard($playerService, 'age', 'desc', ['stale_only' => true]);
        $this->assertSame(1, $staleBoard['summary']['stale_targets']);
        $this->assertSame(1, $staleBoard['summary']['filtered_targets']);
        $this->assertSame([$staleReport->id], array_column($staleBoard['targets'], 'report_id'));

        // Default HTTP view renders stale row class, STALE badge pill, emphasized Re-spy button, and preset button
        $defaultPage = $this->get(route('intel.index'));
        $defaultPage->assertStatus(200);
        $defaultPage->assertSee('ia-intel-row-stale', false);
        $defaultPage->assertSee('ia-intel-stale-pill', false);
        $defaultPage->assertSee(__('t_ingame.intel.stale_badge'), false);
        $defaultPage->assertSee('is-stale-target', false);
        $defaultPage->assertSee('ia-intel-stale-preset-btn', false);
        $defaultPage->assertSee(route('intel.index', ['stale_only' => 1, 'sort' => 'age', 'dir' => 'desc']));

        // Stale-only preset HTTP view shows ONLY the stale target and marks the preset button active
        $stalePage = $this->get(route('intel.index', ['stale_only' => 1, 'sort' => 'age', 'dir' => 'desc']));
        $stalePage->assertStatus(200);
        $stalePage->assertSee('ia-intel-stale-preset-btn is-active', false);
        $stalePage->assertSee('data-report-row="' . $staleReport->id . '"', false);
        $stalePage->assertDontSee('data-report-row="' . $freshReport->id . '"', false);
    }

    public function testStaleSweepActionBarCapacityAndSequentialMiniFleetDispatch(): void
    {
        $viewer = User::findOrFail($this->currentUserId);

        // Create 3 stale targets (>24h) + 1 fresh target (2h)
        $staleTargets = [];
        for ($i = 0; $i < 3; $i++) {
            $planet = $this->createForeignPlanet();
            $coords = $planet->getPlanetCoordinates();
            $targetUser = $this->planetUser($planet);
            $this->createOwnedEspionageReport(
                ownerUserId: $viewer->id,
                targetUserId: $targetUser->id,
                galaxy: $coords->galaxy,
                system: $coords->system,
                position: $coords->position,
                planetType: PlanetType::Planet->value,
                resources: ['metal' => 100000 * ($i + 1), 'crystal' => 0, 'deuterium' => 0],
                ships: [],
                defense: [],
                activityMinutes: 80,
                ageMinutes: 1600 + ($i * 120),
            );
            $staleTargets[] = [
                'coords' => $coords,
                'username' => $targetUser->username,
            ];
        }

        $freshPlanet = $this->createForeignPlanet();
        $freshCoords = $freshPlanet->getPlanetCoordinates();
        $this->createOwnedEspionageReport(
            ownerUserId: $viewer->id,
            targetUserId: $this->planetUser($freshPlanet)->id,
            galaxy: $freshCoords->galaxy,
            system: $freshCoords->system,
            position: $freshCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 500000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 120,
        );

        // 1. With 0 probes on current planet: sweep bar renders disabled with insufficient-probes warning
        $this->switchActingUser($viewer->id);
        $intelService = resolve(EspionageIntelService::class);
        $zeroProbeBoard = $intelService->getTargetIntelBoard(
            resolve(PlayerServiceFactory::class)->make($viewer->id)
        );
        $this->assertSame(3, $zeroProbeBoard['summary']['visible_stale_targets']);
        $this->assertSame(0, $zeroProbeBoard['summary']['sweepable_stale_targets']);

        $zeroProbePage = $this->get(route('intel.index'));
        $zeroProbePage->assertStatus(200);
        $zeroProbePage->assertSee('id="iaIntelSweepBar"', false);
        $zeroProbePage->assertSee('id="iaIntelSweepStartBtn"', false);
        $zeroProbePage->assertSee('data-sweepable="0"', false);
        $zeroProbePage->assertSee('disabled', false);
        $zeroProbePage->assertSee('id="iaIntelSweepStopBtn"', false);
        $zeroProbePage->assertSee('<progress id="iaIntelSweepProgress"', false);
        $zeroProbePage->assertSee(__('t_ingame.intel.sweep_no_probes', ['needed' => 1]), false);

        // 2. Filtering out all stale targets (max_age_hours=6) hides the Stale Sweep bar completely
        $freshOnlyPage = $this->get(route('intel.index', ['max_age_hours' => 6]));
        $freshOnlyPage->assertStatus(200);
        $freshOnlyPage->assertDontSee('id="iaIntelSweepBar"', false);

        // 3. Equip 5 probes, Computer Tech 2 (3 fleet slots), and 2 probes/scan -> 2 sweepable runs out of 3 stale visible
        $this->planetAddUnit('espionage_probe', 5);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));
        $this->playerSetResearchLevel('computer_technology', 2);
        $this->postJson(route('intel.probes'), ['espionage_probes_amount' => 2])->assertStatus(200);

        $this->switchActingUser($viewer->id);
        $readyBoard = $intelService->getTargetIntelBoard(
            resolve(PlayerServiceFactory::class)->make($viewer->id)
        );
        $this->assertSame(3, $readyBoard['summary']['stale_targets']);
        $this->assertSame(3, $readyBoard['summary']['visible_stale_targets']);
        $this->assertSame(3, $readyBoard['summary']['free_slots']);
        $this->assertSame(2, $readyBoard['summary']['sweepable_stale_targets']);

        // Searching for a single stale target narrows visible_stale_targets & sweepable_stale_targets to 1
        $narrowBoard = $intelService->getTargetIntelBoard(
            resolve(PlayerServiceFactory::class)->make($viewer->id),
            'loot',
            'desc',
            ['search' => $staleTargets[0]['username']]
        );
        $this->assertSame(3, $narrowBoard['summary']['stale_targets']);
        $this->assertSame(1, $narrowBoard['summary']['visible_stale_targets']);
        $this->assertSame(1, $narrowBoard['summary']['sweepable_stale_targets']);

        // Action bar renders enabled with exact sweepable count ("Re-spy Stale (up to 2)")
        $readyPage = $this->get(route('intel.index'));
        $readyPage->assertStatus(200);
        $readyPage->assertSee('data-visible-stale="3"', false);
        $readyPage->assertSee('data-free-slots="3"', false);
        $readyPage->assertSee('data-sweepable="2"', false);
        $readyPage->assertSee(__('t_ingame.intel.sweep_btn', ['count' => 2]), false);

        // 4. Sequential quick-spy dispatches across the 3 stale targets respect probe & slot limits
        $first = $this->postJson(route('fleet.dispatch.sendminifleet'), [
            'mission' => 6,
            'galaxy' => $staleTargets[0]['coords']->galaxy,
            'system' => $staleTargets[0]['coords']->system,
            'position' => $staleTargets[0]['coords']->position,
            'type' => PlanetType::Planet->value,
            'shipCount' => 2,
            'speed' => 10,
        ]);
        $first->assertStatus(200);
        $first->assertJsonPath('response.success', true);
        $first->assertJsonPath('response.shipsSent', 2);

        $second = $this->postJson(route('fleet.dispatch.sendminifleet'), [
            'mission' => 6,
            'galaxy' => $staleTargets[1]['coords']->galaxy,
            'system' => $staleTargets[1]['coords']->system,
            'position' => $staleTargets[1]['coords']->position,
            'type' => PlanetType::Planet->value,
            'shipCount' => 2,
            'speed' => 10,
        ]);
        $second->assertStatus(200);
        $second->assertJsonPath('response.success', true);
        $second->assertJsonPath('response.shipsSent', 2);

        // 3rd dispatch fails cleanly since only 1 probe remains (2 needed per scan)
        $third = $this->postJson(route('fleet.dispatch.sendminifleet'), [
            'mission' => 6,
            'galaxy' => $staleTargets[2]['coords']->galaxy,
            'system' => $staleTargets[2]['coords']->system,
            'position' => $staleTargets[2]['coords']->position,
            'type' => PlanetType::Planet->value,
            'shipCount' => 2,
            'speed' => 10,
        ]);
        $third->assertStatus(200);
        $third->assertJsonPath('response.success', false);

        // Re-fetching board reflects 2 used slots, 1 free slot, 1 probe remaining, 0 sweepable
        $this->switchActingUser($viewer->id);
        $afterSweepBoard = $intelService->getTargetIntelBoard(
            resolve(PlayerServiceFactory::class)->make($viewer->id)
        );
        $this->assertSame(2, $afterSweepBoard['summary']['used_slots']);
        $this->assertSame(1, $afterSweepBoard['summary']['free_slots']);
        $this->assertSame(1, $afterSweepBoard['summary']['probes_available']);
        $this->assertSame(0, $afterSweepBoard['summary']['sweepable_stale_targets']);
    }

    public function testAllianceSharedIntelFreshnessIndicatorAndOneClickRefreshPreservesTacticalNote(): void
    {
        $allianceService = resolve(AllianceService::class);
        $intelService = resolve(EspionageIntelService::class);

        // Ally A (founder) + Ally B (teammate) in [IRON]
        $allyA = User::findOrFail($this->currentUserId);
        $alliance = $allianceService->createAlliance($allyA->id, 'IRON', 'Iron Armada');

        $allyBPlanet = $this->createForeignPlanet();
        $allyB = $this->planetUser($allyBPlanet);
        $allyB->alliance_id = $alliance->id;
        $allyB->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $allyB->id,
            'joined_at' => Date::now(),
        ]);

        // Outsider in rival alliance [RIV]
        $outsiderPlanet = $this->createForeignPlanet();
        $outsider = $this->planetUser($outsiderPlanet);
        $allianceService->createAlliance($outsider->id, 'RIV', 'Rival Armada');

        // Target planet + another planet for coordinate mismatch check
        $targetPlanet = $this->createForeignPlanet();
        $targetUser = $this->planetUser($targetPlanet);
        $targetCoords = $targetPlanet->getPlanetCoordinates();

        $otherPlanet = $this->createForeignPlanet();
        $otherUser = $this->planetUser($otherPlanet);
        $otherCoords = $otherPlanet->getPlanetCoordinates();

        // Ally A holds an older (30h) scan of Target Planet and shares it with a tactical callout note
        $staleSharedReport = $this->createOwnedEspionageReport(
            ownerUserId: $allyA->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 120000, 'crystal' => 60000, 'deuterium' => 20000],
            ships: ['light_fighter' => 4],
            defense: [],
            activityMinutes: 85,
            ageMinutes: 1800,
        );

        $tacticalNote = 'Offline 3h — launch ACS';
        $this->switchActingUser($allyA->id);
        $shareRes = $this->postJson(route('intel.share'), [
            'espionage_report_id' => $staleSharedReport->id,
            'ttl_hours' => 24,
            'note' => $tacticalNote,
        ]);
        $shareRes->assertStatus(200)->assertJsonPath('success', true);

        // Push the share's expiry within the expiring-soon threshold (2 hours left <= 6h)
        $originalShare = AllianceSharedIntel::where('alliance_id', $alliance->id)
            ->where('espionage_report_id', $staleSharedReport->id)
            ->firstOrFail();
        $originalShare->expires_at = Date::now()->addHours(2);
        $originalShare->save();

        // Ally B scans Target Planet freshly (10m old, updated richer loot), plus an older scan (40h),
        // a Moon scan at the same coords, and a scan of a different planet for validation tests.
        $freshPersonalReport = $this->createOwnedEspionageReport(
            ownerUserId: $allyB->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 900000, 'crystal' => 500000, 'deuterium' => 100000],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 10,
        );

        $olderPersonalReport = $this->createOwnedEspionageReport(
            ownerUserId: $allyB->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 50000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 90,
            ageMinutes: 2400,
        );

        $moonReport = $this->createOwnedEspionageReport(
            ownerUserId: $allyB->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Moon->value,
            resources: ['metal' => 400000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 5,
        );

        $otherCoordReport = $this->createOwnedEspionageReport(
            ownerUserId: $allyB->id,
            targetUserId: $otherUser->id,
            galaxy: $otherCoords->galaxy,
            system: $otherCoords->system,
            position: $otherCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 300000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 5,
        );

        // Outsider also holds a fresh scan of Target Planet
        $outsiderFreshReport = $this->createOwnedEspionageReport(
            ownerUserId: $outsider->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 950000, 'crystal' => 0, 'deuterium' => 0],
            ships: [],
            defense: [],
            activityMinutes: 70,
            ageMinutes: 5,
        );

        // 1. Service & Personal Tab for Ally B report 1 refreshable alliance target (+1 tab badge)
        $this->switchActingUser($allyB->id);
        $allyBPlayer = resolve(PlayerServiceFactory::class)->make($allyB->id);

        $personalBoard = $intelService->getTargetIntelBoard($allyBPlayer, 'loot', 'desc', [], 'personal');
        $this->assertSame(1, $personalBoard['tab_counts']['alliance_refreshable']);

        $personalPage = $this->get(route('intel.index'));
        $personalPage->assertStatus(200);
        $personalPage->assertSee('id="iaIntelTabRefreshBadge"', false);
        $personalPage->assertSee('+1', false);

        // 2. Alliance Intel Tab for Ally B flags expiring-soon, newer personal scan, refresh banner & button
        $allianceBoard = $intelService->getTargetIntelBoard($allyBPlayer, 'loot', 'desc', [], 'alliance');
        $this->assertSame(1, $allianceBoard['summary']['refreshable_shared_targets']);
        $this->assertSame(1, $allianceBoard['summary']['visible_refreshable_shared_targets']);
        $this->assertSame(1, $allianceBoard['summary']['expiring_soon_targets']);
        $this->assertCount(1, $allianceBoard['targets']);

        $sharedRow = $allianceBoard['targets'][0];
        $this->assertSame($staleSharedReport->id, $sharedRow['report_id']);
        $this->assertTrue($sharedRow['is_expiring_soon']);
        $this->assertTrue($sharedRow['has_newer_personal_scan']);
        $this->assertSame($freshPersonalReport->id, $sharedRow['newer_personal_report_id']);

        $alliancePage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $alliancePage->assertStatus(200);
        $alliancePage->assertSee('id="iaIntelRefreshBanner"', false);
        $alliancePage->assertSee('id="iaIntelRefreshAllBtn"', false);
        $alliancePage->assertSee('ia-intel-exp-pill is-expiring', false);
        $alliancePage->assertSee('ia-intel-fresh-pill', false);
        $alliancePage->assertSee('data-current-report-id="' . $staleSharedReport->id . '"', false);
        $alliancePage->assertSee('data-new-report-id="' . $freshPersonalReport->id . '"', false);
        $alliancePage->assertSee($tacticalNote);

        // 3. Validation & security guards on POST /ajax/intel/refresh
        // 3a. Coordinate mismatch rejected
        $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $otherCoordReport->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_refresh_coord_mismatch'));

        // 3b. Planet vs Moon mismatch at identical coordinates rejected
        $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $moonReport->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_refresh_coord_mismatch'));

        // 3c. Older report rejected
        $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $olderPersonalReport->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_refresh_not_newer'));

        // 3d. Unowned report rejected (Ally A tries to refresh with Ally B's report)
        $this->switchActingUser($allyA->id);
        $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $freshPersonalReport->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_report_not_owned'));

        // 3e. Outsider in rival alliance cannot refresh [IRON]'s shared target
        $this->switchActingUser($outsider->id);
        $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $outsiderFreshReport->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_share_not_found'));

        // 4. Happy path: Ally B clicks 1-click Update Shared Report
        $this->switchActingUser($allyB->id);
        $refreshRes = $this->postJson(route('intel.refresh'), [
            'current_report_id' => $staleSharedReport->id,
            'new_report_id' => $freshPersonalReport->id,
        ]);
        $refreshRes->assertStatus(200);
        $refreshRes->assertJsonPath('success', true);
        $refreshRes->assertJsonPath('share.report_id', $freshPersonalReport->id);
        $refreshRes->assertJsonPath('share.replaced_report_id', $staleSharedReport->id);
        $refreshRes->assertJsonPath('share.note', $tacticalNote);

        // Old superseded share is removed atomically; new share preserves note & resets TTL (~48h)
        $this->assertNull(
            AllianceSharedIntel::where('alliance_id', $alliance->id)
                ->where('espionage_report_id', $staleSharedReport->id)
                ->first()
        );
        $updatedShare = AllianceSharedIntel::where('alliance_id', $alliance->id)
            ->where('espionage_report_id', $freshPersonalReport->id)
            ->first();
        $this->assertNotNull($updatedShare);
        $this->assertSame($allyB->id, (int)$updatedShare->shared_by_user_id);
        $this->assertSame($tacticalNote, $updatedShare->note);
        $this->assertGreaterThan(Date::now()->addHours(40)->timestamp, $updatedShare->expires_at->timestamp);

        // 5. Reloading Alliance Intel shows fresh report, preserved note, and 0 refreshable/expiring targets
        $this->switchActingUser($allyB->id);
        $afterBoard = $intelService->getTargetIntelBoard(
            resolve(PlayerServiceFactory::class)->make($allyB->id),
            'loot',
            'desc',
            [],
            'alliance'
        );
        $this->assertSame(0, $afterBoard['tab_counts']['alliance_refreshable']);
        $this->assertSame(0, $afterBoard['summary']['refreshable_shared_targets']);
        $this->assertSame(0, $afterBoard['summary']['expiring_soon_targets']);
        $this->assertCount(1, $afterBoard['targets']);
        $this->assertSame($freshPersonalReport->id, $afterBoard['targets'][0]['report_id']);
        $this->assertFalse($afterBoard['targets'][0]['has_newer_personal_scan']);
        $this->assertFalse($afterBoard['targets'][0]['is_expiring_soon']);
        $this->assertSame($tacticalNote, $afterBoard['targets'][0]['shared_note']);

        $afterPage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $afterPage->assertStatus(200);
        $afterPage->assertSee('data-report-row="' . $freshPersonalReport->id . '"', false);
        $afterPage->assertSee($tacticalNote);
        $afterPage->assertDontSee('id="iaIntelRefreshBanner"', false);
        $afterPage->assertDontSee('id="iaIntelTabRefreshBadge"', false);
        $afterPage->assertDontSee('ia-intel-exp-pill is-expiring', false);
    }

    public function testAllianceSharedIntelInlineNoteEditorAndTtlExtendPermissionsAndBounds(): void
    {
        $allianceService = resolve(AllianceService::class);

        // Founder (officer) + Sharer + Bystander in [IRON]
        $founder = User::findOrFail($this->currentUserId);
        $alliance = $allianceService->createAlliance($founder->id, 'IRON', 'Iron Armada');

        $sharerPlanet = $this->createForeignPlanet();
        $sharer = $this->planetUser($sharerPlanet);
        $sharer->alliance_id = $alliance->id;
        $sharer->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $sharer->id,
            'joined_at' => Date::now(),
        ]);

        $bystanderPlanet = $this->createForeignPlanet();
        $bystander = $this->planetUser($bystanderPlanet);
        $bystander->alliance_id = $alliance->id;
        $bystander->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $bystander->id,
            'joined_at' => Date::now(),
        ]);

        // Rival outsider in [RIV]
        $outsiderPlanet = $this->createForeignPlanet();
        $outsider = $this->planetUser($outsiderPlanet);
        $allianceService->createAlliance($outsider->id, 'RIV', 'Rival Armada');

        // Target planet scanned & shared by Sharer with initial note, expiring in 2h
        $targetPlanet = $this->createForeignPlanet();
        $targetUser = $this->planetUser($targetPlanet);
        $targetCoords = $targetPlanet->getPlanetCoordinates();

        $report = $this->createOwnedEspionageReport(
            ownerUserId: $sharer->id,
            targetUserId: $targetUser->id,
            galaxy: $targetCoords->galaxy,
            system: $targetCoords->system,
            position: $targetCoords->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 500000, 'crystal' => 250000, 'deuterium' => 50000],
            ships: [],
            defense: [],
            activityMinutes: 80,
            ageMinutes: 30,
        );

        $this->switchActingUser($sharer->id);
        $this->postJson(route('intel.share'), [
            'espionage_report_id' => $report->id,
            'ttl_hours' => 24,
            'note' => 'Initial scan',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $shareRecord = AllianceSharedIntel::where('alliance_id', $alliance->id)
            ->where('espionage_report_id', $report->id)
            ->firstOrFail();
        $shareRecord->expires_at = Date::now()->addHours(2);
        $shareRecord->save();

        // 1. UI visibility: Sharer and Officer see inline note editor + TTL extend buttons; Bystander does not
        $sharerPage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $sharerPage->assertStatus(200);
        $sharerPage->assertSee('data-extend-hours="24"', false);
        $sharerPage->assertSee('data-extend-hours="48"', false);
        $sharerPage->assertSee('ia-intel-note-edit-trigger', false);
        $sharerPage->assertSee('ia-intel-inline-note-editor', false);
        $sharerPage->assertSee('Initial scan');

        $this->switchActingUser($founder->id);
        $officerPage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $officerPage->assertStatus(200);
        $officerPage->assertSee('data-extend-hours="24"', false);
        $officerPage->assertSee('data-extend-hours="48"', false);
        $officerPage->assertSee('ia-intel-note-edit-trigger', false);
        $officerPage->assertSee('ia-intel-inline-note-editor', false);

        $this->switchActingUser($bystander->id);
        $bystanderPage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $bystanderPage->assertStatus(200);
        $bystanderPage->assertSee('Initial scan');
        $bystanderPage->assertDontSee('data-extend-hours="24"', false);
        $bystanderPage->assertDontSee('ia-intel-note-edit-trigger', false);
        $bystanderPage->assertDontSee('ia-intel-inline-note-editor', false);

        // 2. Permission & validation guards on POST /ajax/intel/update
        // 2a. Non-sharer regular member rejected
        $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'note' => 'Unauthorized edit',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_cannot_edit_share'));

        $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'extend_hours' => 24,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_cannot_edit_share'));

        // 2b. Rival outsider rejected
        $this->switchActingUser($outsider->id);
        $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'note' => 'Outsider edit',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_share_not_found'));

        // 2c. Empty payload & invalid extend increments rejected for authorized sharer
        $this->switchActingUser($sharer->id);
        $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', __('t_ingame.intel.error_edit_empty_request'));

        foreach ([12, -24, 999] as $badHours) {
            $this->postJson(route('intel.update'), [
                'espionage_report_id' => $report->id,
                'extend_hours' => $badHours,
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', __('t_ingame.intel.error_invalid_extend_hours'));
        }

        // 3. Original sharer edits & clears tactical callout note inline (whitespace collapsed/trimmed)
        $beforeExpiryTs = (int)$shareRecord->expires_at->timestamp;
        $noteUpdateRes = $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'note' => '  ACS window   18:30 UTC — offline  ',
        ]);
        $noteUpdateRes->assertStatus(200);
        $noteUpdateRes->assertJsonPath('success', true);
        $noteUpdateRes->assertJsonPath('message', __('t_ingame.intel.note_updated_success'));
        $noteUpdateRes->assertJsonPath('share.note', 'ACS window 18:30 UTC — offline');
        $noteUpdateRes->assertJsonPath('share.is_expiring_soon', true);

        $shareRecord->refresh();
        $this->assertSame('ACS window 18:30 UTC — offline', $shareRecord->note);
        $this->assertSame($beforeExpiryTs, (int)$shareRecord->expires_at->timestamp);

        $clearNoteRes = $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'note' => '    ',
        ]);
        $clearNoteRes->assertStatus(200);
        $clearNoteRes->assertJsonPath('success', true);
        $clearNoteRes->assertJsonPath('message', __('t_ingame.intel.note_cleared_success'));
        $clearNoteRes->assertJsonPath('share.note', null);

        $shareRecord->refresh();
        $this->assertNull($shareRecord->note);

        // 4. Alliance officer extends expiring share (+24h) -> clears expiring-soon flag & keeps original sharer attribution
        $this->switchActingUser($founder->id);
        $extend24Res = $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'extend_hours' => 24,
        ]);
        $extend24Res->assertStatus(200);
        $extend24Res->assertJsonPath('success', true);
        $extend24Res->assertJsonPath('share.is_expiring_soon', false);

        $shareRecord->refresh();
        $this->assertSame($sharer->id, (int)$shareRecord->shared_by_user_id);
        $this->assertGreaterThan(Date::now()->addHours(24)->timestamp, $shareRecord->expires_at->timestamp);
        $this->assertLessThan(Date::now()->addHours(28)->timestamp, $shareRecord->expires_at->timestamp);

        // 5. Officer updates tactical note + extends +48h simultaneously
        $comboRes = $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'note' => 'Officer callout: wave 2 clear',
            'extend_hours' => 48,
        ]);
        $comboRes->assertStatus(200);
        $comboRes->assertJsonPath('success', true);
        $comboRes->assertJsonPath('share.note', 'Officer callout: wave 2 clear');
        $comboRes->assertJsonPath('share.is_expiring_soon', false);

        $shareRecord->refresh();
        $this->assertSame('Officer callout: wave 2 clear', $shareRecord->note);
        $this->assertGreaterThan(Date::now()->addHours(70)->timestamp, $shareRecord->expires_at->timestamp);

        // 6. TTL extension is cleanly capped at MAX_TTL_HOURS (168h / 7 days from now)
        $shareRecord->expires_at = Date::now()->addHours(150);
        $shareRecord->save();

        $capRes = $this->postJson(route('intel.update'), [
            'espionage_report_id' => $report->id,
            'extend_hours' => 48,
        ]);
        $capRes->assertStatus(200)->assertJsonPath('success', true);

        $shareRecord->refresh();
        $this->assertLessThanOrEqual(
            Date::now()->addHours(AllianceSharedIntel::MAX_TTL_HOURS)->addSeconds(5)->timestamp,
            $shareRecord->expires_at->timestamp
        );
        $this->assertGreaterThan(
            Date::now()->addHours(AllianceSharedIntel::MAX_TTL_HOURS - 1)->timestamp,
            $shareRecord->expires_at->timestamp
        );

        // Reloading /intel?scope=alliance reflects the officer's saved callout and non-expiring state
        $reloadedPage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $reloadedPage->assertStatus(200);
        $reloadedPage->assertSee('Officer callout: wave 2 clear');
        $reloadedPage->assertDontSee('ia-intel-exp-pill is-expiring', false);
    }

    public function testMyIntelBulkShareBarCountsFilteredUnsharedAndPushesToAllianceIntel(): void
    {
        $intelService = resolve(EspionageIntelService::class);
        $allianceService = resolve(AllianceService::class);

        $scout = User::findOrFail($this->currentUserId);

        // Create 3 distinct target worlds:
        // - Target A: undefended (will be pre-shared)
        // - Target B: undefended (unshared)
        // - Target C: defended (unshared)
        $targetA = $this->createForeignPlanet();
        $targetB = $this->createForeignPlanet();
        $targetC = $this->createForeignPlanet();

        $coordsA = $targetA->getPlanetCoordinates();
        $coordsB = $targetB->getPlanetCoordinates();
        $coordsC = $targetC->getPlanetCoordinates();

        $reportA = $this->createOwnedEspionageReport(
            ownerUserId: $scout->id,
            targetUserId: $this->planetUser($targetA)->id,
            galaxy: $coordsA->galaxy,
            system: $coordsA->system,
            position: $coordsA->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 600000, 'crystal' => 300000, 'deuterium' => 50000],
            ships: [],
            defense: [],
            activityMinutes: 90,
            ageMinutes: 20,
        );

        $reportB = $this->createOwnedEspionageReport(
            ownerUserId: $scout->id,
            targetUserId: $this->planetUser($targetB)->id,
            galaxy: $coordsB->galaxy,
            system: $coordsB->system,
            position: $coordsB->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 450000, 'crystal' => 200000, 'deuterium' => 40000],
            ships: [],
            defense: [],
            activityMinutes: 75,
            ageMinutes: 15,
        );

        $reportC = $this->createOwnedEspionageReport(
            ownerUserId: $scout->id,
            targetUserId: $this->planetUser($targetC)->id,
            galaxy: $coordsC->galaxy,
            system: $coordsC->system,
            position: $coordsC->position,
            planetType: PlanetType::Planet->value,
            resources: ['metal' => 800000, 'crystal' => 400000, 'deuterium' => 80000],
            ships: [],
            defense: ['rocket_launcher' => 25],
            activityMinutes: 60,
            ageMinutes: 10,
        );

        // 1. Solo unallied commander does NOT see the Alliance Bulk Share bar
        $soloPlayer = resolve(PlayerServiceFactory::class)->make($scout->id);
        $soloBoard = $intelService->getTargetIntelBoard($soloPlayer);
        $this->assertSame(0, $soloBoard['summary']['visible_unshared_targets']);

        $soloPage = $this->get(route('intel.index'));
        $soloPage->assertStatus(200);
        $soloPage->assertDontSee('id="iaIntelBulkShareBar"', false);

        // 2. Create alliance [SCT] with a teammate and pre-share Target A
        $alliance = $allianceService->createAlliance($scout->id, 'SCT', 'Scout Corps');

        $teammatePlanet = $this->createForeignPlanet();
        $teammate = $this->planetUser($teammatePlanet);
        $teammate->alliance_id = $alliance->id;
        $teammate->save();
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $teammate->id,
            'joined_at' => Date::now(),
        ]);

        $this->switchActingUser($scout->id);
        $this->postJson(route('intel.share'), [
            'espionage_report_id' => $reportA->id,
            'ttl_hours' => 48,
        ])->assertStatus(200)->assertJsonPath('success', true);

        // 3. Verify service summary counts for unfiltered, filtered, and alliance scopes
        $scoutPlayer = resolve(PlayerServiceFactory::class)->make($scout->id);
        $unfilteredBoard = $intelService->getTargetIntelBoard($scoutPlayer);
        $this->assertSame(3, $unfilteredBoard['summary']['filtered_targets']);
        $this->assertSame(2, $unfilteredBoard['summary']['visible_unshared_targets']);

        $undefendedBoard = $intelService->getTargetIntelBoard(
            player: $scoutPlayer,
            filters: ['undefended_only' => true],
        );
        $this->assertSame(2, $undefendedBoard['summary']['filtered_targets']);
        $this->assertSame(1, $undefendedBoard['summary']['visible_unshared_targets']);

        $allianceBoard = $intelService->getTargetIntelBoard(
            player: $scoutPlayer,
            scope: EspionageIntelService::SCOPE_ALLIANCE,
        );
        $this->assertSame(0, $allianceBoard['summary']['visible_unshared_targets']);

        // 4. Verify My Intel renders bulk share bar with exact unfiltered & filtered counts
        $myIntelPage = $this->get(route('intel.index'));
        $myIntelPage->assertStatus(200);
        $myIntelPage->assertSee('id="iaIntelBulkShareBar"', false);
        $myIntelPage->assertSee('id="iaIntelBulkShareTtl"', false);
        $myIntelPage->assertSee('id="iaIntelBulkShareBtn"', false);
        $myIntelPage->assertSee('data-unshared-count="2"', false);
        $myIntelPage->assertSee('data-is-shared="1"', false);
        $myIntelPage->assertSee('data-is-shared="0"', false);
        $myIntelPage->assertSee(__('t_ingame.intel.bulk_share_btn', ['count' => 2]));
        $myIntelPage->assertSee(__('t_ingame.intel.bulk_share_meta', [
            'unshared' => 2,
            'filtered' => 3,
            'tag' => 'SCT',
        ]));

        $filteredPage = $this->get(route('intel.index', ['undefended_only' => 1]));
        $filteredPage->assertStatus(200);
        $filteredPage->assertSee('id="iaIntelBulkShareBar"', false);
        $filteredPage->assertSee('data-unshared-count="1"', false);
        $filteredPage->assertSee(__('t_ingame.intel.bulk_share_btn', ['count' => 1]));

        // Alliance Intel tab does NOT render the My Intel bulk share bar
        $alliancePage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $alliancePage->assertStatus(200);
        $alliancePage->assertDontSee('id="iaIntelBulkShareBar"', false);

        // 5. Bulk-share the remaining unshared reports (B and C) with 72h TTL and optional note
        $bulkRes = $this->postJson(route('intel.share.bulk'), [
            'espionage_report_ids' => [$reportB->id, $reportC->id],
            'ttl_hours' => 72,
            'note' => '  Scout   sweep  ',
        ]);
        $bulkRes->assertStatus(200);
        $bulkRes->assertJsonPath('success', true);
        $bulkRes->assertJsonPath('shared_count', 2);
        $bulkRes->assertJsonPath('failed_count', 0);

        $sharedIds = $bulkRes->json('shared_report_ids');
        $this->assertIsArray($sharedIds);
        $this->assertContains($reportB->id, $sharedIds);
        $this->assertContains($reportC->id, $sharedIds);

        foreach ([$reportB->id, $reportC->id] as $rid) {
            $record = AllianceSharedIntel::where('alliance_id', $alliance->id)
                ->where('espionage_report_id', $rid)
                ->firstOrFail();
            $this->assertSame('Scout sweep', $record->note);
            $this->assertGreaterThan(Date::now()->addHours(71)->timestamp, $record->expires_at->timestamp);
            $this->assertLessThanOrEqual(Date::now()->addHours(73)->timestamp, $record->expires_at->timestamp);
        }

        // 6. Reloading My Intel now shows 0 unshared targets and all-shared status
        $afterPage = $this->get(route('intel.index'));
        $afterPage->assertStatus(200);
        $afterPage->assertSee('data-unshared-count="0"', false);
        $afterPage->assertSee(__('t_ingame.intel.bulk_share_btn_empty'));
        $afterPage->assertSee(__('t_ingame.intel.bulk_share_all_done', [
            'filtered' => 3,
            'tag' => 'SCT',
        ]));

        // 7. Teammate sees all 3 targets on Alliance Intel
        $this->switchActingUser($teammate->id);
        $teammatePage = $this->get(route('intel.index', ['scope' => 'alliance']));
        $teammatePage->assertStatus(200);
        $teammatePage->assertSee('[' . $coordsA->asString() . ']');
        $teammatePage->assertSee('[' . $coordsB->asString() . ']');
        $teammatePage->assertSee('[' . $coordsC->asString() . ']');
        $teammatePage->assertSee('Scout sweep');
    }

    private function switchActingUser(int $userId): void
    {
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $this->actingAs(User::findOrFail($userId));
    }

    private function planetUser(PlanetService $planet): User
    {
        $player = $planet->getPlayer();
        $this->assertNotNull($player);

        return User::findOrFail($player->getId());
    }

    /**
     * @param array<string, int> $resources
     * @param array<string, int> $ships
     * @param array<string, int> $defense
     */
    private function createOwnedEspionageReport(
        int $ownerUserId,
        int $targetUserId,
        int $galaxy,
        int $system,
        int $position,
        int $planetType,
        array $resources,
        array $ships,
        array $defense,
        int $activityMinutes,
        int $ageMinutes
    ): EspionageReport {
        $targetUser = User::find($targetUserId);

        $report = new EspionageReport();
        $report->planet_galaxy = $galaxy;
        $report->planet_system = $system;
        $report->planet_position = $position;
        $report->planet_type = $planetType;
        $report->planet_user_id = $targetUserId;
        $report->resources = $resources;
        $report->debris = [];
        $report->buildings = [];
        $report->research = [];
        $report->ships = $ships;
        $report->defense = $defense;
        $report->counter_espionage_chance = 0;
        $report->player_info = [
            'player_id' => (string)$targetUserId,
            'player_name' => $targetUser !== null ? (string)$targetUser->username : 'Commander',
            'activity_minutes' => (string)$activityMinutes,
        ];
        $timestamp = Date::now()->subMinutes($ageMinutes);
        $report->created_at = $timestamp;
        $report->updated_at = $timestamp;
        $report->save();

        $message = new Message();
        $message->user_id = $ownerUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->save();

        return $report;
    }
}
