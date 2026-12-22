<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\RaidWavePlannerService;
use Tests\IsolatedAccountTestCase;

class RaidWavePlannerTest extends IsolatedAccountTestCase
{
    public function testBuildsStandard50PercentAndDiscoverer75PercentWavePlans(): void
    {
        $planner = resolve(RaidWavePlannerService::class);
        $coords = [
            'galaxy' => 1,
            'system' => 25,
            'position' => 7,
            'planet_type' => PlanetType::Planet->value,
        ];

        // Standard 50% loot: 800k M + 400k C + 200k D = 1,400,000 total
        $standard = $planner->buildPlan(
            metal: 800000,
            crystal: 400000,
            deuterium: 200000,
            lootPercentage: 50,
            smallCargoCap: 5000,
            largeCargoCap: 25000,
            maxWaves: 3,
            targetCoords: $coords,
        );

        $this->assertSame(50, $standard['loot_percentage']);
        $this->assertCount(3, $standard['waves']);
        $this->assertFalse($standard['used_simulated_wave1']);
        $this->assertFalse($standard['wave1_under_capacity']);

        // Wave 1: 50% -> 700,000 (28 LC / 140 SC)
        $w1 = $standard['waves'][0];
        $this->assertSame(1, $w1['wave']);
        $this->assertSame(400000, $w1['metal']);
        $this->assertSame(200000, $w1['crystal']);
        $this->assertSame(100000, $w1['deuterium']);
        $this->assertSame(700000, $w1['total']);
        $this->assertSame(50.0, $w1['share_of_initial_pct']);
        $this->assertSame(28, $w1['large_cargos']);
        $this->assertSame(140, $w1['small_cargos']);
        $this->assertStringContainsString('am203=28', (string)$w1['raid_lc_url']);
        $this->assertStringContainsString('am202=140', (string)$w1['raid_sc_url']);
        $this->assertStringContainsString('mission=1', (string)$w1['raid_lc_url']);

        // Wave 2: 25% of initial -> 350,000 (14 LC / 70 SC)
        $w2 = $standard['waves'][1];
        $this->assertSame(2, $w2['wave']);
        $this->assertSame(350000, $w2['total']);
        $this->assertSame(25.0, $w2['share_of_initial_pct']);
        $this->assertSame(75.0, $w2['cumulative_pct']);
        $this->assertSame(14, $w2['large_cargos']);
        $this->assertSame(70, $w2['small_cargos']);
        $this->assertStringContainsString('am203=14', (string)$w2['raid_lc_url']);
        $this->assertStringContainsString('am202=70', (string)$w2['raid_sc_url']);

        // Wave 3: 12.5% of initial -> 175,000 (7 LC / 35 SC)
        $w3 = $standard['waves'][2];
        $this->assertSame(3, $w3['wave']);
        $this->assertSame(175000, $w3['total']);
        $this->assertSame(12.5, $w3['share_of_initial_pct']);
        $this->assertSame(87.5, $w3['cumulative_pct']);
        $this->assertSame(7, $w3['large_cargos']);
        $this->assertSame(35, $w3['small_cargos']);
        $this->assertSame(175000, $w3['remaining_total']);

        $this->assertSame(1225000, $standard['total_plunder']['total']);
        $this->assertSame(49, $standard['total_large_cargos']);
        $this->assertSame(245, $standard['total_small_cargos']);

        // Discoverer 75% loot: 400k metal
        $discoverer = $planner->buildPlan(
            metal: 400000,
            crystal: 0,
            deuterium: 0,
            lootPercentage: 75,
            smallCargoCap: 5000,
            largeCargoCap: 25000,
            maxWaves: 3,
            targetCoords: $coords,
        );

        $this->assertSame(300000, $discoverer['waves'][0]['total']);
        $this->assertSame(75.0, $discoverer['waves'][0]['share_of_initial_pct']);
        $this->assertSame(75000, $discoverer['waves'][1]['total']);
        $this->assertSame(18.8, $discoverer['waves'][1]['share_of_initial_pct']);
        $this->assertSame(18750, $discoverer['waves'][2]['total']);
        $this->assertSame(4.7, $discoverer['waves'][2]['share_of_initial_pct']);
        $this->assertSame(98.4, $discoverer['capture_percentage']);
    }

    public function testSimulatedUnderCapacityWave1AdjustsFollowUpWavesFromExactRemainingResources(): void
    {
        $planner = resolve(RaidWavePlannerService::class);

        // Target has 1,000,000 metal; Wave 1 combat fleet could only carry 100,000
        $plan = $planner->buildPlan(
            metal: 1000000,
            crystal: 0,
            deuterium: 0,
            lootPercentage: 50,
            smallCargoCap: 5000,
            largeCargoCap: 25000,
            maxWaves: 3,
            targetCoords: null,
            wave1ActualLoot: ['metal' => 100000, 'crystal' => 0, 'deuterium' => 0],
        );

        $this->assertTrue($plan['used_simulated_wave1']);
        $this->assertTrue($plan['wave1_under_capacity']);
        $this->assertTrue($plan['waves'][0]['is_simulated']);
        $this->assertSame(100000, $plan['waves'][0]['total']);
        $this->assertSame(900000, $plan['waves'][0]['remaining_total']);

        // Wave 2 takes 50% of remaining 900,000 = 450,000 (18 LC / 90 SC)
        $this->assertFalse($plan['waves'][1]['is_simulated']);
        $this->assertSame(450000, $plan['waves'][1]['total']);
        $this->assertSame(18, $plan['waves'][1]['large_cargos']);
        $this->assertSame(90, $plan['waves'][1]['small_cargos']);

        // Wave 3 takes 50% of remaining 450,000 = 225,000 (9 LC / 45 SC)
        $this->assertSame(225000, $plan['waves'][2]['total']);
        $this->assertSame(9, $plan['waves'][2]['large_cargos']);
    }

    public function testIntelBoardAndCombatSimulatorExposeMultiWavePlansAndDispatchLinks(): void
    {
        $viewer = User::findOrFail($this->currentUserId);
        $targetPlanet = $this->createForeignPlanet();
        $coords = $targetPlanet->getPlanetCoordinates();
        $targetPlayer = $targetPlanet->getPlayer();
        $this->assertNotNull($targetPlayer);

        $report = new EspionageReport();
        $report->planet_galaxy = $coords->galaxy;
        $report->planet_system = $coords->system;
        $report->planet_position = $coords->position;
        $report->planet_type = PlanetType::Planet->value;
        $report->planet_user_id = $targetPlayer->getId();
        $report->resources = ['metal' => 400000, 'crystal' => 200000, 'deuterium' => 0];
        $report->debris = [];
        $report->buildings = [];
        $report->research = [];
        $report->ships = [];
        $report->defense = [];
        $report->counter_espionage_chance = 0;
        $report->player_info = [
            'player_id' => (string)$targetPlayer->getId(),
            'player_name' => $targetPlayer->getUsername(),
            'activity_minutes' => '70',
        ];
        $report->created_at = Date::now()->subMinutes(10);
        $report->updated_at = Date::now()->subMinutes(10);
        $report->save();

        $message = new Message();
        $message->user_id = $viewer->id;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->save();

        // 1. /intel renders expandable Waves button + Wave 1 (12 LC), Wave 2 (6 LC), Wave 3 (3 LC) dispatch URLs
        $intelRes = $this->get(route('intel.index'));
        $intelRes->assertStatus(200);
        $intelRes->assertSee('js-intel-toggle-waves', false);
        $intelRes->assertSee('iaWavesRow-' . $report->id, false);
        $intelRes->assertSee('am203=12', false);
        $intelRes->assertSee('am203=6', false);
        $intelRes->assertSee('am203=3', false);

        // 2. /simulator prefilled from espionage report renders Multi-Wave panel & target coords
        $simPage = $this->get(route('simulator.index', ['espionage_report' => $report->id]));
        $simPage->assertStatus(200);
        $simPage->assertSee('iaSimWavesWrap', false);
        $simPage->assertSee('sim_def_galaxy', false);
        $simPage->assertSee('am203=6', false);

        // 3. POST /simulator/run returns raid_waves with simulated Wave 1 + adjusted follow-up waves & dispatch URLs
        $simRun = $this->postJson(route('simulator.run'), [
            'iterations' => 1,
            'attacker_weapon' => 0,
            'attacker_shield' => 0,
            'attacker_armor' => 0,
            'attacker_hyperspace' => 0,
            'defender_weapon' => 0,
            'defender_shield' => 0,
            'defender_armor' => 0,
            'defender_is_moon' => false,
            'defender_metal' => 400000,
            'defender_crystal' => 200000,
            'defender_deuterium' => 0,
            'target_galaxy' => $coords->galaxy,
            'target_system' => $coords->system,
            'target_position' => $coords->position,
            'attacker_units' => ['large_cargo' => 12],
            'defender_ships' => [],
            'defender_defenses' => [],
        ]);
        $simRun->assertStatus(200);
        $simRun->assertJsonPath('status', 'success');
        $simRun->assertJsonPath('result.raid_waves.used_simulated_wave1', true);
        $simRun->assertJsonPath('result.raid_waves.wave1_under_capacity', false);
        $simRun->assertJsonPath('result.raid_waves.waves.0.total', 300000);
        $simRun->assertJsonPath('result.raid_waves.waves.1.total', 150000);
        $simRun->assertJsonPath('result.raid_waves.waves.1.large_cargos', 6);
        $simRun->assertJsonPath('result.raid_waves.waves.2.total', 75000);
        $simRun->assertJsonPath('result.raid_waves.waves.2.large_cargos', 3);

        $wave2LcUrl = (string)$simRun->json('result.raid_waves.waves.1.raid_lc_url');
        $this->assertStringContainsString('galaxy=' . $coords->galaxy, $wave2LcUrl);
        $this->assertStringContainsString('am203=6', $wave2LcUrl);
        $this->assertStringContainsString('mission=1', $wave2LcUrl);
    }
}
