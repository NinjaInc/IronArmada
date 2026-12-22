<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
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
}
