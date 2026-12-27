<?php

namespace OGame\Http\Controllers;

use Illuminate\View\View;
use OGame\Services\FleetCalculatorService;
use OGame\Services\PlayerService;

class EmpireController extends OGameController
{
    /**
     * Multi-planet Empire Overview summarizing resources, hourly production, energy,
     * mines, facilities, stationed forces, and 1-click Transport / Consolidation shortcuts
     * across all of the player's planets and moons.
     */
    public function index(PlayerService $player, FleetCalculatorService $calculatorService): View
    {
        $this->setBodyId('empire');

        $allWorlds = $player->planets->all();
        foreach ($allWorlds as $worldPlanet) {
            $worldPlanet->update();
        }

        $currentPlanet = $player->planets->current();
        $currentPlanetId = $currentPlanet->getPlanetId();
        $consolidationPlan = $calculatorService->buildEmpireConsolidationPlan($player, $currentPlanet, 0);

        /** @var array<int, array<string, mixed>> $consolidationByPlanetId */
        $consolidationByPlanetId = [];
        foreach ($consolidationPlan['rows'] as $row) {
            $consolidationByPlanetId[(int)$row['planet_id']] = $row;
        }

        $worlds = [];
        $totals = [
            'planets' => 0,
            'moons' => 0,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'metal_per_hour' => 0,
            'crystal_per_hour' => 0,
            'deuterium_per_hour' => 0,
            'ships' => 0,
            'defense' => 0,
        ];

        foreach ($allWorlds as $planet) {
            $planetId = $planet->getPlanetId();
            $isCurrent = $planetId === $currentPlanetId;
            $isMoon = $planet->isMoon();
            $metal = (int)floor($planet->metal()->get());
            $crystal = (int)floor($planet->crystal()->get());
            $deuterium = (int)floor($planet->deuterium()->get());

            $metalPerHour = $isMoon ? 0 : (int)floor($planet->getMetalProductionPerHour());
            $crystalPerHour = $isMoon ? 0 : (int)floor($planet->getCrystalProductionPerHour());
            $deuteriumPerHour = $isMoon ? 0 : (int)floor($planet->getDeuteriumProductionPerHour());

            $shipCount = $planet->getShipUnits()->getAmount();
            $defenseCount = $planet->getDefenseUnits()->getAmount();
            $lcAvailable = $planet->getObjectAmount('large_cargo');
            $scAvailable = $planet->getObjectAmount('small_cargo');

            $conRow = $consolidationByPlanetId[$planetId] ?? null;
            $sendTransportUrl = $isCurrent
                ? route('fleet.index', ['cp' => $currentPlanetId])
                : $calculatorService->buildQuickTransportUrl($player, $currentPlanet, $planet);

            $worlds[] = [
                'id' => $planetId,
                'name' => $planet->getPlanetName(),
                'is_moon' => $isMoon,
                'is_current' => $isCurrent,
                'coords' => $planet->getPlanetCoordinates()->asString(),
                'fields_used' => $planet->getBuildingCount(),
                'fields_max' => $planet->getPlanetFieldMax(),
                'metal' => $metal,
                'crystal' => $crystal,
                'deuterium' => $deuterium,
                'metal_per_hour' => $metalPerHour,
                'crystal_per_hour' => $crystalPerHour,
                'deuterium_per_hour' => $deuteriumPerHour,
                'energy_balance' => (int)floor($planet->energy()->get()),
                'energy_max' => (int)floor($planet->energyProduction()->get()),
                'metal_mine' => $planet->getObjectLevel('metal_mine'),
                'crystal_mine' => $planet->getObjectLevel('crystal_mine'),
                'deut_synth' => $planet->getObjectLevel('deuterium_synthesizer'),
                'solar_plant' => $planet->getObjectLevel('solar_plant'),
                'fusion_plant' => $planet->getObjectLevel('fusion_plant'),
                'robot_factory' => $planet->getObjectLevel('robot_factory'),
                'shipyard' => $planet->getObjectLevel('shipyard'),
                'research_lab' => $isMoon ? 0 : $planet->getObjectLevel('research_lab'),
                'nanite_factory' => $isMoon ? 0 : $planet->getObjectLevel('nano_factory'),
                'ships' => $shipCount,
                'defense' => $defenseCount,
                'lc_available' => $lcAvailable,
                'sc_available' => $scAvailable,
                'consolidate_url' => $conRow !== null ? $conRow['dispatch_url'] : null,
                'consolidate_can_haul_all' => $conRow !== null && (bool)$conRow['can_haul_all'],
                'consolidate_lc_needed' => $conRow !== null ? (int)$conRow['lc_needed'] : 0,
                'consolidate_duration' => $conRow !== null ? (string)$conRow['duration_formatted'] : '—',
                'consolidate_fuel' => $conRow !== null ? (int)$conRow['fuel'] : 0,
                'consolidate_total_resources' => $conRow !== null ? (int)$conRow['total_resources'] : 0,
                'send_transport_url' => $sendTransportUrl,
            ];

            if ($isMoon) {
                $totals['moons']++;
            } else {
                $totals['planets']++;
            }
            $totals['metal'] += $metal;
            $totals['crystal'] += $crystal;
            $totals['deuterium'] += $deuterium;
            $totals['metal_per_hour'] += $metalPerHour;
            $totals['crystal_per_hour'] += $crystalPerHour;
            $totals['deuterium_per_hour'] += $deuteriumPerHour;
            $totals['ships'] += $shipCount;
            $totals['defense'] += $defenseCount;
        }

        return view('ingame.empire.index', [
            'worlds' => $worlds,
            'totals' => $totals,
            'max_planets' => $player->getMaxPlanetAmount(),
            'current_world' => $consolidationPlan['destination'],
            'consolidation_totals' => $consolidationPlan['totals'],
        ]);
    }
}
