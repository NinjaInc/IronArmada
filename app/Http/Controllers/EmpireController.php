<?php

namespace OGame\Http\Controllers;

use Illuminate\View\View;
use OGame\Services\PlayerService;

class EmpireController extends OGameController
{
    /**
     * Multi-planet Empire Overview summarizing resources, hourly production, energy,
     * mines, facilities, and stationed forces across all of the player's planets and moons.
     */
    public function index(PlayerService $player): View
    {
        $this->setBodyId('empire');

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

        foreach ($player->planets->allPlanets() as $planet) {
            $planet->update();

            $isMoon = $planet->isMoon();
            $metal = (int)floor($planet->metal()->get());
            $crystal = (int)floor($planet->crystal()->get());
            $deuterium = (int)floor($planet->deuterium()->get());

            $metalPerHour = $isMoon ? 0 : (int)floor($planet->getMetalProductionPerHour());
            $crystalPerHour = $isMoon ? 0 : (int)floor($planet->getCrystalProductionPerHour());
            $deuteriumPerHour = $isMoon ? 0 : (int)floor($planet->getDeuteriumProductionPerHour());

            $shipCount = $planet->getShipUnits()->getAmount();
            $defenseCount = $planet->getDefenseUnits()->getAmount();

            $worlds[] = [
                'id' => $planet->getPlanetId(),
                'name' => $planet->getPlanetName(),
                'is_moon' => $isMoon,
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
                'research_lab' => $planet->getObjectLevel('research_lab'),
                'nanite_factory' => $planet->getObjectLevel('nano_factory'),
                'ships' => $shipCount,
                'defense' => $defenseCount,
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
        ]);
    }
}
