<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\AllianceMember;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class WarRoomIntelIntegrationTest extends IsolatedAccountTestCase
{
    public function testWarRoomShowsLiveEnemyScanCountsLinksAndTargetAllianceFiltering(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);
        $intelService = resolve(EspionageIntelService::class);

        $viewer = User::findOrFail($this->currentUserId);
        $viewerAlliance = $allianceService->createAlliance($viewer->id, 'IRON', 'Iron Armada');

        // War 1: IRON vs WRX
        $wrxPlanet = $this->createForeignPlanet();
        $wrxUser = $this->planetUser($wrxPlanet);
        $wrxAlliance = $allianceService->createAlliance($wrxUser->id, 'WRX', 'Crimson Syndicate');
        $diplomacyService->declareWar($viewerAlliance->id, $viewer->id, $wrxAlliance->id, 'Sector clash');

        // War 2: IRON vs KRM
        $krmPlanet = $this->createForeignPlanet();
        $krmUser = $this->planetUser($krmPlanet);
        $krmAlliance = $allianceService->createAlliance($krmUser->id, 'KRM', 'Kraken Fleet');
        $diplomacyService->declareWar($viewerAlliance->id, $viewer->id, $krmAlliance->id, 'Second front');

        // Unrelated War 3: FOO vs BAR (viewer is NOT a participant)
        $fooPlanet = $this->createForeignPlanet();
        $fooUser = $this->planetUser($fooPlanet);
        $fooAlliance = $allianceService->createAlliance($fooUser->id, 'FOO', 'Outer Rim');
        $barPlanet = $this->createForeignPlanet();
        $barUser = $this->planetUser($barPlanet);
        $barAlliance = $allianceService->createAlliance($barUser->id, 'BAR', 'Border Guard');
        $diplomacyService->declareWar($fooAlliance->id, $fooUser->id, $barAlliance->id, 'Border feud');

        // Scans of WRX:
        // - Older + newer planet scan (deduplicates to 1 personal target, 600k metal -> 300k loot)
        // - Moon scan at same coords (distinct target, 200k metal -> 100k loot)
        $wrxCoords = $wrxPlanet->getPlanetCoordinates();
        $wrxOldPlanetReport = $this->createOwnedReport(
            $viewer->id,
            $wrxUser->id,
            $wrxCoords->galaxy,
            $wrxCoords->system,
            $wrxCoords->position,
            PlanetType::Planet->value,
            ['metal' => 100000, 'crystal' => 0, 'deuterium' => 0],
            60
        );
        $wrxNewPlanetReport = $this->createOwnedReport(
            $viewer->id,
            $wrxUser->id,
            $wrxCoords->galaxy,
            $wrxCoords->system,
            $wrxCoords->position,
            PlanetType::Planet->value,
            ['metal' => 600000, 'crystal' => 0, 'deuterium' => 0],
            10
        );
        $wrxMoonReport = $this->createOwnedReport(
            $viewer->id,
            $wrxUser->id,
            $wrxCoords->galaxy,
            $wrxCoords->system,
            $wrxCoords->position,
            PlanetType::Moon->value,
            ['metal' => 200000, 'crystal' => 0, 'deuterium' => 0],
            15
        );

        // Scan of KRM: 1 planet scan (400k metal -> 200k loot)
        $krmCoords = $krmPlanet->getPlanetCoordinates();
        $krmReport = $this->createOwnedReport(
            $viewer->id,
            $krmUser->id,
            $krmCoords->galaxy,
            $krmCoords->system,
            $krmCoords->position,
            PlanetType::Planet->value,
            ['metal' => 400000, 'crystal' => 0, 'deuterium' => 0],
            12
        );

        // Share wrxNewPlanetReport (active), wrxMoonReport (expired -> must NOT count!), and krmReport (active)
        $this->switchActingUser($viewer->id);
        $viewerService = resolve(PlayerServiceFactory::class)->make($viewer->id);
        $intelService->shareReportWithAlliance($viewerService, $wrxNewPlanetReport->id, 48, 'Smash WRX main');
        $intelService->shareReportWithAlliance($viewerService, $wrxOldPlanetReport->id, 48, 'Older scan');
        $expiredMoonShare = $intelService->shareReportWithAlliance($viewerService, $wrxMoonReport->id, 24, 'Old moon');
        $expiredMoonShare->expires_at = Date::now()->subHour();
        $expiredMoonShare->save();
        $intelService->shareReportWithAlliance($viewerService, $krmReport->id, 48, 'KRM raid');

        // 1. Verify exact deduplicated counts from service
        $counts = $intelService->getWarTargetIntelCounts($viewerService, [$wrxAlliance->id, $krmAlliance->id]);
        $this->assertSame(1, $counts[$wrxAlliance->id]['alliance_targets']);
        $this->assertSame(300000, $counts[$wrxAlliance->id]['alliance_loot']);
        $this->assertSame(2, $counts[$wrxAlliance->id]['personal_targets']);
        $this->assertSame(400000, $counts[$wrxAlliance->id]['personal_loot']);

        $this->assertSame(1, $counts[$krmAlliance->id]['alliance_targets']);
        $this->assertSame(200000, $counts[$krmAlliance->id]['alliance_loot']);
        $this->assertSame(1, $counts[$krmAlliance->id]['personal_targets']);
        $this->assertSame(200000, $counts[$krmAlliance->id]['personal_loot']);

        // 2. GET /wars displays header links + live enemy scan strips for WRX & KRM, and NOT for FOO/BAR
        $warsRes = $this->get(route('wars.index'));
        $warsRes->assertStatus(200);
        $warsRes->assertSee(route('intel.index', ['scope' => 'alliance', 'diplomacy' => 'war']));
        $warsRes->assertSee(route('intel.index', ['diplomacy' => 'war']));
        $warsRes->assertSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'WRX']), false);
        $warsRes->assertSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'KRM']), false);
        $warsRes->assertSee($counts[$wrxAlliance->id]['alliance_intel_url']);
        $warsRes->assertSee($counts[$wrxAlliance->id]['personal_intel_url']);
        $warsRes->assertSee(__('t_ingame.diplomacy.open_alliance_war_intel', ['count' => 1]), false);
        $warsRes->assertSee(__('t_ingame.diplomacy.open_personal_war_intel', ['count' => 2]), false);
        $warsRes->assertDontSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'FOO']), false);
        $warsRes->assertDontSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'BAR']), false);

        // 3. Alliance -> Diplomacy AJAX tab also renders live war intel links
        $dipRes = $this->getJson(route('alliance.ajax.diplomacy'));
        $dipRes->assertStatus(200);
        $dipHtml = (string)$dipRes->json('content.alliance/alliance_diplomacy');
        $this->assertStringContainsString(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'WRX']), $dipHtml);
        $this->assertStringContainsString(e($counts[$wrxAlliance->id]['alliance_intel_url']), $dipHtml);

        // 4. Following the War Room link to /intel?scope=alliance&diplomacy=war&target_alliance=WRX filters strictly to WRX
        $intelWrxRes = $this->get($counts[$wrxAlliance->id]['alliance_intel_url']);
        $intelWrxRes->assertStatus(200);
        $intelWrxRes->assertSee(__('t_ingame.intel.filtering_opponent'), false);
        $intelWrxRes->assertSee('[WRX] Crimson Syndicate', false);
        $intelWrxRes->assertSee($wrxUser->username, false);
        $intelWrxRes->assertDontSee($krmUser->username, false);
        $intelWrxRes->assertSee('js-intel-toggle-waves', false);
        $intelWrxRes->assertSee(route('wars.index'), false);

        // 5. Third-party spectator (in FOO) visiting /wars never sees IRON's WRX/KRM scan counts
        $this->switchActingUser($fooUser->id);
        $spectatorWars = $this->get(route('wars.index'));
        $spectatorWars->assertStatus(200);
        $spectatorWars->assertSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'BAR']), false);
        $spectatorWars->assertDontSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'WRX']), false);
        $spectatorWars->assertDontSee(__('t_ingame.diplomacy.war_intel_label', ['tag' => 'KRM']), false);
    }

    public function testWarRoomDisplaysLiveBattleAndPlunderFeedWithSignedReportsAndIntelLinks(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $ironUser = User::findOrFail($this->currentUserId);
        $ironAlliance = $allianceService->createAlliance($ironUser->id, 'IRON', 'Iron Armada');
        $ironPlanet = $this->planetService;
        $ironCoords = $ironPlanet->getPlanetCoordinates();

        $wrxPlanet = $this->createForeignPlanet();
        $wrxUser = $this->planetUser($wrxPlanet);
        $wrxCoords = $wrxPlanet->getPlanetCoordinates();
        $wrxAlliance = $allianceService->createAlliance($wrxUser->id, 'WRX', 'Crimson Syndicate');

        $neutPlanet = $this->createForeignPlanet();
        $neutUser = $this->planetUser($neutPlanet);
        $neutCoords = $neutPlanet->getPlanetCoordinates();
        $allianceService->createAlliance($neutUser->id, 'NEUT', 'Neutral Traders');

        // Declare active war IRON vs WRX and set war start to 2 hours ago
        $war = $diplomacyService->declareWar($ironAlliance->id, $ironUser->id, $wrxAlliance->id, 'Border war');
        $war->started_at = Date::now()->subHours(2);
        $war->save();

        // 1. Pre-war skirmish (4 hours ago -> MUST be excluded)
        $preWarBattle = $this->createBattleReport(
            attackerUserId: $ironUser->id,
            defenderUserId: $wrxUser->id,
            galaxy: $wrxCoords->galaxy,
            system: $wrxCoords->system,
            position: $wrxCoords->position,
            planetType: PlanetType::Planet->value,
            attackerLoss: 10000,
            defenderLoss: 50000,
            loot: ['metal' => 25000, 'crystal' => 0, 'deuterium' => 0],
            debris: ['metal' => 0, 'crystal' => 0, 'deuterium' => 0],
            moonCreated: false,
            ageMinutes: 240,
        );

        // 2. Non-warring battle IRON vs NEUT (30m ago -> MUST be excluded)
        $neutralBattle = $this->createBattleReport(
            attackerUserId: $ironUser->id,
            defenderUserId: $neutUser->id,
            galaxy: $neutCoords->galaxy,
            system: $neutCoords->system,
            position: $neutCoords->position,
            planetType: PlanetType::Planet->value,
            attackerLoss: 5000,
            defenderLoss: 90000,
            loot: ['metal' => 40000, 'crystal' => 0, 'deuterium' => 0],
            debris: ['metal' => 0, 'crystal' => 0, 'deuterium' => 0],
            moonCreated: false,
            ageMinutes: 30,
        );

        // 3. Active war battle #1 (60m ago): IRON strikes WRX planet, deals 250k vs 50k lost, loots 120k, moon formed
        $strikeBattle = $this->createBattleReport(
            attackerUserId: $ironUser->id,
            defenderUserId: $wrxUser->id,
            galaxy: $wrxCoords->galaxy,
            system: $wrxCoords->system,
            position: $wrxCoords->position,
            planetType: PlanetType::Planet->value,
            attackerLoss: 50000,
            defenderLoss: 250000,
            loot: ['metal' => 70000, 'crystal' => 40000, 'deuterium' => 10000],
            debris: ['metal' => 60000, 'crystal' => 30000, 'deuterium' => 0],
            moonCreated: true,
            ageMinutes: 60,
        );

        // 4. Active war battle #2 (15m ago): WRX counter-attacks IRON moon, deals 40k vs 110k lost, loots 15k
        $counterBattle = $this->createBattleReport(
            attackerUserId: $wrxUser->id,
            defenderUserId: $ironUser->id,
            galaxy: $ironCoords->galaxy,
            system: $ironCoords->system,
            position: $ironCoords->position,
            planetType: PlanetType::Moon->value,
            attackerLoss: 110000,
            defenderLoss: 40000,
            loot: ['metal' => 15000, 'crystal' => 0, 'deuterium' => 0],
            debris: ['metal' => 30000, 'crystal' => 15000, 'deuterium' => 0],
            moonCreated: false,
            ageMinutes: 15,
        );

        // Verify service returns newest-first active-war battles only, with exact deltas & smart intel URLs
        $activeWars = $diplomacyService->getUniverseWars()['active_wars'];
        $feed = $diplomacyService->getRecentWarBattles($activeWars, $ironAlliance->id, 6);
        $this->assertArrayHasKey($war->id, $feed);
        $warEntries = $feed[$war->id];
        $this->assertSame([$counterBattle->id, $strikeBattle->id], array_column($warEntries, 'report_id'));

        $counterEntry = $warEntries[0];
        $this->assertSame('WRX', $counterEntry['attacker_alliance_tag']);
        $this->assertSame('IRON', $counterEntry['defender_alliance_tag']);
        $this->assertFalse($counterEntry['attacker_is_war_initiator']);
        $this->assertTrue($counterEntry['is_moon']);
        $this->assertSame(40000, $counterEntry['attacker_destruction']);
        $this->assertSame(110000, $counterEntry['defender_destruction']);
        $this->assertSame(-70000, $counterEntry['net_destruction_delta']);
        $this->assertSame(15000, $counterEntry['loot_total']);
        // Enemy attacker -> Intel link targets enemy alliance & searches enemy commander name
        $this->assertStringContainsString('scope=alliance', $counterEntry['intel_url']);
        $this->assertStringContainsString('target_alliance=' . $wrxAlliance->id, $counterEntry['intel_url']);
        $this->assertStringContainsString('search=' . rawurlencode((string)$wrxUser->username), $counterEntry['intel_url']);

        $strikeEntry = $warEntries[1];
        $this->assertSame('IRON', $strikeEntry['attacker_alliance_tag']);
        $this->assertSame('WRX', $strikeEntry['defender_alliance_tag']);
        $this->assertTrue($strikeEntry['attacker_is_war_initiator']);
        $this->assertTrue($strikeEntry['moon_created']);
        $this->assertSame(250000, $strikeEntry['attacker_destruction']);
        $this->assertSame(50000, $strikeEntry['defender_destruction']);
        $this->assertSame(200000, $strikeEntry['net_destruction_delta']);
        $this->assertSame(120000, $strikeEntry['loot_total']);
        $this->assertSame(90000, $strikeEntry['debris_total']);
        $wrxCoordStr = $wrxCoords->galaxy . ':' . $wrxCoords->system . ':' . $wrxCoords->position;
        $this->assertStringContainsString('scope=alliance', $strikeEntry['intel_url']);
        $this->assertStringContainsString('target_alliance=' . $wrxAlliance->id, $strikeEntry['intel_url']);
        $this->assertStringContainsString('search=' . rawurlencode($wrxCoordStr), $strikeEntry['intel_url']);

        // Signed public Battle Report URL is genuinely valid & accessible
        $this->get($strikeEntry['share_url'])->assertStatus(200);

        // GET /wars renders active war battle feed, excludes pre-war & neutral battles
        $this->switchActingUser($ironUser->id);
        $warsRes = $this->get(route('wars.index'));
        $warsRes->assertStatus(200);
        $warsRes->assertSee('data-war-feed="' . $war->id . '"', false);
        $warsRes->assertSee('data-war-battle-id="' . $strikeBattle->id . '"', false);
        $warsRes->assertSee('data-war-battle-id="' . $counterBattle->id . '"', false);
        $warsRes->assertDontSee('data-war-battle-id="' . $preWarBattle->id . '"', false);
        $warsRes->assertDontSee('data-war-battle-id="' . $neutralBattle->id . '"', false);
        $warsRes->assertSee(__('t_ingame.diplomacy.war_feed_title'));
        $warsRes->assertSee(__('t_ingame.diplomacy.war_feed_moon_created'));
        $warsRes->assertSee($strikeEntry['share_url']);
        $warsRes->assertSee($strikeEntry['intel_url']);

        // Alliance -> Diplomacy AJAX tab renders compact recent battles preview too
        $dipRes = $this->getJson(route('alliance.ajax.diplomacy'));
        $dipRes->assertStatus(200);
        $dipHtml = (string)$dipRes->json('content.alliance/alliance_diplomacy');
        $this->assertStringContainsString('data-war-battle-id="' . $strikeBattle->id . '"', $dipHtml);
        $this->assertStringContainsString('data-war-battle-id="' . $counterBattle->id . '"', $dipHtml);
        $this->assertStringNotContainsString('data-war-battle-id="' . $preWarBattle->id . '"', $dipHtml);

        // Third-party spectator ([NEUT]) sees public battle feed & signed report link, with personal-only /intel link
        $this->switchActingUser($neutUser->id);
        $spectatorWars = $this->get(route('wars.index'));
        $spectatorWars->assertStatus(200);
        $spectatorWars->assertSee('data-war-battle-id="' . $strikeBattle->id . '"', false);
        $spectatorWars->assertSee(route('intel.index', ['search' => $wrxCoordStr]));
        $spectatorWars->assertDontSee('target_alliance=' . $wrxAlliance->id, false);
    }

    public function testWarRoomUnscoutedEnemyRosterCoveragePriorityGalaxyLinksAndPrivacy(): void
    {
        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);
        $intelService = resolve(EspionageIntelService::class);

        $ironUser = User::findOrFail($this->currentUserId);
        $ironAlliance = $allianceService->createAlliance($ironUser->id, 'IRON', 'Iron Armada');

        // Build enemy alliance [WRX] with 5 distinct member states:
        // 1. freshMember: fresh (<24h) active alliance share -> COVERED
        $freshPlanet = $this->createForeignPlanet();
        $freshUser = $this->planetUser($freshPlanet);
        $freshUser->time = (string)Date::now()->timestamp;
        $freshUser->save();
        $wrxAlliance = $allianceService->createAlliance($freshUser->id, 'WRX', 'Crimson Syndicate');

        // 2. blindHighMember: no scan at all, high points (50k, rank 2) -> UNSCOUTED #1
        $blindHighPlanet = $this->createForeignPlanet();
        $blindHighUser = $this->planetUser($blindHighPlanet);
        $blindHighUser->alliance_id = $wrxAlliance->id;
        $blindHighUser->time = (string)Date::now()->timestamp;
        $blindHighUser->save();
        AllianceMember::create([
            'alliance_id' => $wrxAlliance->id,
            'user_id' => $blindHighUser->id,
            'joined_at' => Date::now(),
        ]);

        // 3. blindPersonalMember: expired alliance share + fresh unshared personal scan (20k, rank 5) -> UNSCOUTED #2 + Share My Scan
        $blindPersonalPlanet = $this->createForeignPlanet();
        $blindPersonalUser = $this->planetUser($blindPersonalPlanet);
        $blindPersonalUser->alliance_id = $wrxAlliance->id;
        $blindPersonalUser->time = (string)Date::now()->timestamp;
        $blindPersonalUser->save();
        AllianceMember::create([
            'alliance_id' => $wrxAlliance->id,
            'user_id' => $blindPersonalUser->id,
            'joined_at' => Date::now(),
        ]);

        // 4. staleMember: active alliance share whose report is 36h old (>=24h), highest score (80k, rank 1) -> STALE #3
        $stalePlanet = $this->createForeignPlanet();
        $staleUser = $this->planetUser($stalePlanet);
        $staleUser->alliance_id = $wrxAlliance->id;
        $staleUser->time = (string)Date::now()->timestamp;
        $staleUser->save();
        AllianceMember::create([
            'alliance_id' => $wrxAlliance->id,
            'user_id' => $staleUser->id,
            'joined_at' => Date::now(),
        ]);

        // 5. vacationMember: vacation mode -> skipped from actionable roster
        $vacPlanet = $this->createForeignPlanet();
        $vacUser = $this->planetUser($vacPlanet);
        $vacUser->alliance_id = $wrxAlliance->id;
        $vacUser->vacation_mode = true;
        $vacUser->save();
        AllianceMember::create([
            'alliance_id' => $wrxAlliance->id,
            'user_id' => $vacUser->id,
            'joined_at' => Date::now(),
        ]);

        // Third-party spectator alliance [NEUT]
        $neutPlanet = $this->createForeignPlanet();
        $neutUser = $this->planetUser($neutPlanet);
        $allianceService->createAlliance($neutUser->id, 'NEUT', 'Neutral Observers');

        // Seed highscores for deterministic priority ordering
        Highscore::updateOrCreate(['player_id' => $staleUser->id], ['general' => 80000, 'general_rank' => 1, 'military' => 40000]);
        Highscore::updateOrCreate(['player_id' => $blindHighUser->id], ['general' => 50000, 'general_rank' => 2, 'military' => 25000]);
        Highscore::updateOrCreate(['player_id' => $blindPersonalUser->id], ['general' => 20000, 'general_rank' => 5, 'military' => 9000]);

        $diplomacyService->declareWar($ironAlliance->id, $ironUser->id, $wrxAlliance->id, 'Scouting war');

        // Create espionage reports & shares
        $freshCoords = $freshPlanet->getPlanetCoordinates();
        $freshReport = $this->createOwnedReport(
            $ironUser->id,
            $freshUser->id,
            $freshCoords->galaxy,
            $freshCoords->system,
            $freshCoords->position,
            PlanetType::Planet->value,
            ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 10000],
            180 // 3h old -> fresh
        );

        $blindPersonalCoords = $blindPersonalPlanet->getPlanetCoordinates();
        $expiredPersonalReport = $this->createOwnedReport(
            $ironUser->id,
            $blindPersonalUser->id,
            $blindPersonalCoords->galaxy,
            $blindPersonalCoords->system,
            $blindPersonalCoords->position,
            PlanetType::Planet->value,
            ['metal' => 80000, 'crystal' => 40000, 'deuterium' => 5000],
            300 // 5h old, shared then expired
        );
        $freshUnsharedPersonalReport = $this->createOwnedReport(
            $ironUser->id,
            $blindPersonalUser->id,
            $blindPersonalCoords->galaxy,
            $blindPersonalCoords->system,
            $blindPersonalCoords->position,
            PlanetType::Planet->value,
            ['metal' => 120000, 'crystal' => 60000, 'deuterium' => 10000],
            120 // 2h old -> fresh personal unshared!
        );

        $staleCoords = $stalePlanet->getPlanetCoordinates();
        $staleReport = $this->createOwnedReport(
            $ironUser->id,
            $staleUser->id,
            $staleCoords->galaxy,
            $staleCoords->system,
            $staleCoords->position,
            PlanetType::Planet->value,
            ['metal' => 200000, 'crystal' => 100000, 'deuterium' => 20000],
            36 * 60 // 36h old -> stale (>=24h)
        );

        $this->switchActingUser($ironUser->id);
        $ironService = resolve(PlayerServiceFactory::class)->make($ironUser->id);

        $intelService->shareReportWithAlliance($ironService, $freshReport->id, 48, 'Fresh scan');
        $expiredShare = $intelService->shareReportWithAlliance($ironService, $expiredPersonalReport->id, 24, 'Expired scan');
        $expiredShare->expires_at = Date::now()->subHour();
        $expiredShare->save();
        $intelService->shareReportWithAlliance($ironService, $staleReport->id, 72, 'Old scan');

        // 1. Verify exact service coverage counts, priority order, and Galaxy jump links
        $rosterMap = $intelService->getWarUnscoutedEnemyRoster($ironService, [$wrxAlliance->id], 12);
        $this->assertArrayHasKey($wrxAlliance->id, $rosterMap);
        $roster = $rosterMap[$wrxAlliance->id];

        $this->assertSame(5, $roster['total_members']);
        $this->assertSame(4, $roster['actionable_members']);
        $this->assertSame(1, $roster['vacation_members']);
        $this->assertSame(1, $roster['fresh_covered_members']);
        $this->assertSame(25, $roster['coverage_pct']);
        $this->assertSame(3, $roster['unscouted_count']);
        $this->assertSame(2, $roster['never_scanned_count']);
        $this->assertSame(1, $roster['stale_scanned_count']);
        $this->assertSame(0, $roster['remaining_hidden']);

        // Order: unscouted high score -> unscouted lower score -> stale highest score
        $this->assertSame(
            [$blindHighUser->id, $blindPersonalUser->id, $staleUser->id],
            array_column($roster['members'], 'user_id')
        );

        $blindHighCoords = $blindHighPlanet->getPlanetCoordinates();
        $expectedBlindHighGalaxyUrl = route('galaxy.index', [
            'galaxy' => $blindHighCoords->galaxy,
            'system' => $blindHighCoords->system,
        ]);

        $this->assertSame('unscouted', $roster['members'][0]['scan_status']);
        $this->assertFalse($roster['members'][0]['has_fresh_personal_scan']);
        $this->assertSame($blindHighCoords->asString(), $roster['members'][0]['primary_coords']);
        $this->assertSame($expectedBlindHighGalaxyUrl, $roster['members'][0]['galaxy_url']);

        $this->assertSame('unscouted', $roster['members'][1]['scan_status']);
        $this->assertTrue($roster['members'][1]['has_fresh_personal_scan']);
        $this->assertNotNull($roster['members'][1]['personal_intel_url']);

        $this->assertSame('stale', $roster['members'][2]['scan_status']);
        $this->assertNotNull($roster['members'][2]['last_scan_age']);

        // 2. GET /wars displays Unscouted Enemy Roster with coverage, Galaxy jump links, and Share My Scan button
        $warsRes = $this->get(route('wars.index'));
        $warsRes->assertStatus(200);
        $warsRes->assertSee('data-war-roster="' . $wrxAlliance->id . '"', false);
        $warsRes->assertSee(__('t_ingame.diplomacy.war_roster_title', ['tag' => 'WRX']));
        $warsRes->assertSee(__('t_ingame.diplomacy.war_roster_coverage', ['covered' => 1, 'total' => 4, 'pct' => 25]));
        $warsRes->assertSee(__('t_ingame.diplomacy.war_roster_vacation_note', ['count' => 1]));
        $warsRes->assertSee('data-enemy-user-id="' . $blindHighUser->id . '"', false);
        $warsRes->assertSee('data-enemy-user-id="' . $blindPersonalUser->id . '"', false);
        $warsRes->assertSee('data-enemy-user-id="' . $staleUser->id . '"', false);
        $warsRes->assertDontSee('data-enemy-user-id="' . $freshUser->id . '"', false);
        $warsRes->assertDontSee('data-enemy-user-id="' . $vacUser->id . '"', false);
        $warsRes->assertSee($expectedBlindHighGalaxyUrl);
        $warsRes->assertSee(__('t_ingame.diplomacy.war_roster_galaxy_btn', ['coords' => $blindHighCoords->asString()]));
        $warsRes->assertSee(__('t_ingame.diplomacy.war_roster_share_mine_btn'));

        // 3. Alliance -> Diplomacy AJAX tab renders compact Unscouted Enemy Roster
        $dipRes = $this->getJson(route('alliance.ajax.diplomacy'));
        $dipRes->assertStatus(200);
        $dipHtml = (string)$dipRes->json('content.alliance/alliance_diplomacy');
        $this->assertStringContainsString('data-war-roster="' . $wrxAlliance->id . '"', $dipHtml);
        $this->assertStringContainsString(e($expectedBlindHighGalaxyUrl), $dipHtml);

        // 4. Third-party spectator ([NEUT]) on /wars NEVER sees IRON's unscouted roster or coverage
        $this->switchActingUser($neutUser->id);
        $spectatorRes = $this->get(route('wars.index'));
        $spectatorRes->assertStatus(200);
        $spectatorRes->assertDontSee('data-war-roster="' . $wrxAlliance->id . '"', false);
        $spectatorRes->assertDontSee(__('t_ingame.diplomacy.war_roster_title', ['tag' => 'WRX']));

        // 5. Once fresh (<24h) alliance scans cover all remaining actionable members, /wars shows 100% coverage
        $this->switchActingUser($ironUser->id);
        $freshBlindHighReport = $this->createOwnedReport(
            $ironUser->id,
            $blindHighUser->id,
            $blindHighCoords->galaxy,
            $blindHighCoords->system,
            $blindHighCoords->position,
            PlanetType::Planet->value,
            ['metal' => 50000, 'crystal' => 25000, 'deuterium' => 5000],
            30
        );
        $freshStaleReplacement = $this->createOwnedReport(
            $ironUser->id,
            $staleUser->id,
            $staleCoords->galaxy,
            $staleCoords->system,
            $staleCoords->position,
            PlanetType::Planet->value,
            ['metal' => 90000, 'crystal' => 45000, 'deuterium' => 9000],
            20
        );
        $ironServiceFresh = resolve(PlayerServiceFactory::class)->make($ironUser->id);
        $intelService->shareReportWithAlliance($ironServiceFresh, $freshUnsharedPersonalReport->id, 48);
        $intelService->shareReportWithAlliance($ironServiceFresh, $freshBlindHighReport->id, 48);
        $intelService->shareReportWithAlliance($ironServiceFresh, $freshStaleReplacement->id, 48);

        $fullCoverageRes = $this->get(route('wars.index'));
        $fullCoverageRes->assertStatus(200);
        $fullCoverageRes->assertSee(__('t_ingame.diplomacy.war_roster_coverage', ['covered' => 4, 'total' => 4, 'pct' => 100]));
        $fullCoverageRes->assertSee(__('t_ingame.diplomacy.war_roster_all_covered', ['count' => 4, 'tag' => 'WRX']));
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
     */
    private function createOwnedReport(
        int $ownerUserId,
        int $targetUserId,
        int $galaxy,
        int $system,
        int $position,
        int $planetType,
        array $resources,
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
        $report->ships = [];
        $report->defense = [];
        $report->counter_espionage_chance = 0;
        $report->player_info = [
            'player_id' => (string)$targetUserId,
            'player_name' => $targetUser !== null ? (string)$targetUser->username : 'Enemy',
            'activity_minutes' => '75',
        ];
        $ts = Date::now()->subMinutes($ageMinutes);
        $report->created_at = $ts;
        $report->updated_at = $ts;
        $report->save();

        $msg = new Message();
        $msg->user_id = $ownerUserId;
        $msg->key = 'espionage_report';
        $msg->espionage_report_id = $report->id;
        $msg->save();

        return $report;
    }

    /**
     * @param array<string, int> $loot
     * @param array<string, int> $debris
     */
    private function createBattleReport(
        int $attackerUserId,
        int $defenderUserId,
        int $galaxy,
        int $system,
        int $position,
        int $planetType,
        int $attackerLoss,
        int $defenderLoss,
        array $loot,
        array $debris,
        bool $moonCreated,
        int $ageMinutes,
    ): BattleReport {
        $report = new BattleReport();
        $report->planet_galaxy = $galaxy;
        $report->planet_system = $system;
        $report->planet_position = $position;
        $report->planet_type = $planetType;
        $report->planet_user_id = $defenderUserId;
        $report->general = [
            'moon_created' => $moonCreated,
            'moon_chance' => $moonCreated ? 20 : 0,
        ];
        $report->attacker = [
            'player_id' => $attackerUserId,
            'resource_loss' => $attackerLoss,
            'units' => ['cruiser' => 20],
        ];
        $report->defender = [
            'player_id' => $defenderUserId,
            'resource_loss' => $defenderLoss,
            'units' => ['light_fighter' => 40],
        ];
        $report->rounds = [];
        $report->loot = $loot;
        $report->debris = $debris;
        $report->repaired_defenses = [];
        $report->wreckage = [];
        $ts = Date::now()->subMinutes($ageMinutes);
        $report->created_at = $ts;
        $report->updated_at = $ts;
        $report->save();

        return $report;
    }
}
