<?php

namespace Tests\Feature;

use OGame\Enums\AllianceClass;
use OGame\Factories\GameMessageFactory;
use OGame\Models\Alliance;
use OGame\Models\EspionageReport;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\MessageService;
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
}
