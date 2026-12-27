<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use OGame\Enums\AllianceClass;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Alliance;
use OGame\Models\EspionageReport;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\FleetCalculatorService;
use OGame\Services\MessageService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Alliance Class selection (free first pick + DM change cost + espionage display)
 * and the multi-planet Empire Overview page.
 */
class AllianceClassAndEmpireTest extends IsolatedAccountTestCase
{
    public function testFounderCanActivateAllianceClassFreeThenPayToSwitch(): void
    {
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'IRON', 'Iron Armada Fleet');

        // First pick is free via AJAX endpoint.
        $firstResponse = $this->postJson(route('alliance.action.select_class'), [
            'class_id' => AllianceClass::TRADERS->value,
        ]);
        $firstResponse->assertStatus(200);
        $firstResponse->assertJson(['status' => 'success', 'alliance_class' => AllianceClass::TRADERS->value]);

        $alliance->refresh();
        $this->assertSame(AllianceClass::TRADERS->value, $alliance->alliance_class);
        $this->assertTrue($alliance->alliance_class_free_used);

        // Selecting the same class fails cleanly.
        $sameResponse = $this->postJson(route('alliance.action.select_class'), [
            'class_id' => AllianceClass::TRADERS->value,
        ]);
        $sameResponse->assertStatus(400);

        // Switching without enough Dark Matter is rejected.
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 1000;
        $user->save();

        $poorSwitch = $this->postJson(route('alliance.action.select_class'), [
            'class_id' => AllianceClass::WARRIORS->value,
        ]);
        $poorSwitch->assertStatus(400);

        // With 400,000 DM, switching deducts cost and updates the class.
        $user->dark_matter = 450000;
        $user->save();

        $paidSwitch = $this->postJson(route('alliance.action.select_class'), [
            'class_id' => AllianceClass::WARRIORS->value,
        ]);
        $paidSwitch->assertStatus(200);
        $paidSwitch->assertJson(['status' => 'success', 'alliance_class' => AllianceClass::WARRIORS->value]);

        $alliance->refresh();
        $user->refresh();
        $this->assertSame(AllianceClass::WARRIORS->value, $alliance->alliance_class);
        $this->assertSame(50000, (int)$user->dark_matter);

        // Alliance classes AJAX tab renders the active state.
        $tabResponse = $this->get(route('alliance.ajax.classes'));
        $tabResponse->assertStatus(200);
        $html = (string)($tabResponse->json('content')['alliance/alliance_classes'] ?? '');
        $this->assertStringContainsString(__('t_ingame.alliance.class_active'), $html);

        // Espionage report displays the target's real alliance class and emblem class.
        $report = new EspionageReport();
        $report->planet_galaxy = $this->planetService->getPlanetCoordinates()->galaxy;
        $report->planet_system = $this->planetService->getPlanetCoordinates()->system;
        $report->planet_position = $this->planetService->getPlanetCoordinates()->position;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->resources = ['metal' => 1000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->player_info = ['player_name' => $user->username];
        $report->save();

        $viewer = $this->planetService->getPlayer();
        if ($viewer === null) {
            $this->fail('Viewer player not found.');
        }
        $msg = resolve(MessageService::class)->sendEspionageReportMessageToPlayer($viewer, $report->id);
        $spyBody = GameMessageFactory::createGameMessage($msg)->getBody();
        $this->assertStringContainsString('alliance_class small warrior', $spyBody);
        $this->assertStringContainsString(__('t_ingame.alliance.class_warriors'), $spyBody);
    }

    public function testEmpireOverviewSummarizesAllPlanetsAndProduction(): void
    {
        $this->planetSetObjectLevel('metal_mine', 8);
        $this->planetAddUnit('light_fighter', 15);

        $response = $this->get(route('empire.index'));
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.empire.title'));
        $response->assertSee($this->planetService->getPlanetName());
        $response->assertSee('M8');
        $response->assertSee('15 ' . __('t_ingame.empire.ships_short'));
    }

    public function testEmpireOverviewQuickTransportAndConsolidationShortcuts(): void
    {
        // Active Hub (planet 1): 40k M / 20k C / 10k D + 5 Large Cargos
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update([
            'metal' => 40000,
            'crystal' => 20000,
            'deuterium' => 10000,
            'metal_mine' => 0,
            'crystal_mine' => 0,
            'deuterium_synthesizer' => 0,
        ]);
        $this->planetService->reloadPlanet();
        $this->planetAddUnit('large_cargo', 5);

        // Colony 2: 60k M / 30k C / 15k D + 10 Large Cargos (hauls 100%)
        $colony = $this->secondPlanetService;
        $this->assertNotNull($colony);
        DB::table('planets')->where('id', $colony->getPlanetId())->update([
            'metal' => 60000,
            'crystal' => 30000,
            'deuterium' => 15000,
            'metal_mine' => 0,
            'crystal_mine' => 0,
            'deuterium_synthesizer' => 0,
        ]);
        $colony->reloadPlanet();
        $colony->addUnit('large_cargo', 10);

        // Moon on Colony 2: 10k M / 5k C / 2k D + 0 cargos (shows "No cargos" + Send Transports to type=3)
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $moon = $planetServiceFactory->createMoonForPlanet($colony, 2000000, 20);
        $moon->addResources(new Resources(10000, 5000, 2000, 0));

        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId);
        $player->setCurrentPlanetId($this->planetService->getPlanetId());
        $hubPlanet = $player->planets->current();

        $calculator = resolve(FleetCalculatorService::class);
        $plan = $calculator->buildEmpireConsolidationPlan($player, $hubPlanet, 0);
        $colonyPlanRow = null;
        foreach ($plan['rows'] as $row) {
            if ((int)$row['planet_id'] === $colony->getPlanetId()) {
                $colonyPlanRow = $row;
                break;
            }
        }
        $this->assertNotNull($colonyPlanRow);
        $this->assertNotNull($colonyPlanRow['dispatch_url']);
        $this->assertTrue((bool)$colonyPlanRow['can_haul_all']);

        $moonSendUrl = $calculator->buildQuickTransportUrl($player, $hubPlanet, $moon);
        $this->assertStringContainsString('cp=' . $hubPlanet->getPlanetId(), $moonSendUrl);
        $this->assertStringContainsString('type=3', $moonSendUrl);
        $this->assertStringContainsString('mission=3', $moonSendUrl);
        $this->assertStringContainsString('am203=', $moonSendUrl);
        $this->assertStringContainsString('metal=40000', $moonSendUrl);
        $this->assertStringContainsString('crystal=20000', $moonSendUrl);

        // GET /empire renders Hub bar, active hub badge, colony Consolidate + Send Transports, and moon row
        app()->forgetInstance(PlayerService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        $empireRes = $this->get(route('empire.index'));
        $empireRes->assertStatus(200);
        $empireRes->assertSee(__('t_ingame.empire.consolidate_hub_label'));
        $empireRes->assertSee(__('t_ingame.empire.col_transport'));
        $empireRes->assertSee('ia-empire-row-current', false);
        $empireRes->assertSee('data-empire-world-id="' . $this->planetService->getPlanetId() . '"', false);
        $empireRes->assertSee('data-empire-world-id="' . $colony->getPlanetId() . '"', false);
        $empireRes->assertSee('data-empire-world-id="' . $moon->getPlanetId() . '"', false);
        $empireRes->assertSee(__('t_ingame.empire.btn_consolidate_current'));
        $empireRes->assertSee(__('t_ingame.empire.btn_send_transports'));
        $empireRes->assertSee(__('t_ingame.empire.cargo_none_stationed', ['lc' => 1]));
        $empireRes->assertSee($colonyPlanRow['dispatch_url']);
        $empireRes->assertSee($moonSendUrl);

        // Clicking Colony 2's 1-click Consolidate link lands on /fleet with exact pre-filled cargo & mission=3
        $consolidateFleetRes = $this->get((string)$colonyPlanRow['dispatch_url']);
        $consolidateFleetRes->assertStatus(200);
        $consolidateFleetRes->assertSee('var mission = 3;', false);
        $consolidateFleetRes->assertSee('var cargoMetal = 60000;', false);
        $consolidateFleetRes->assertSee('var cargoCrystal = 30000;', false);

        // Clicking Moon's 1-click Send Transports link lands on /fleet targeting the Moon with Hub's resources
        $moonFleetRes = $this->get($moonSendUrl);
        $moonFleetRes->assertStatus(200);
        $moonFleetRes->assertSee('var mission = 3;', false);
        $moonFleetRes->assertSee('var cargoMetal = 40000;', false);
        $moonFleetRes->assertSee('var cargoCrystal = 20000;', false);
    }
}
