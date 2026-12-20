<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Enums\FleetSpeedType;
use OGame\Factories\GameMissionFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;

/**
 * Flight Time, Deuterium Fuel, Cargo Capacity, and Empire Resource Consolidation calculator.
 * Delegates every distance, duration, fuel, and cargo calculation directly to Iron Armada's
 * core FleetMissionService and UnitCollection so results match live Fleet Dispatch exactly.
 */
class FleetCalculatorService
{
    /**
     * Flyable ship machine names (excludes immobile Solar Satellite and Crawler).
     *
     * @var list<string>
     */
    public const FLYABLE_SHIPS = [
        'small_cargo',
        'large_cargo',
        'light_fighter',
        'heavy_fighter',
        'cruiser',
        'battle_ship',
        'battlecruiser',
        'bomber',
        'destroyer',
        'deathstar',
        'reaper',
        'pathfinder',
        'colony_ship',
        'recycler',
        'espionage_probe',
    ];

    /**
     * Supported mission type IDs for the Flight Calculator.
     *
     * @var list<int>
     */
    public const SUPPORTED_MISSIONS = [1, 3, 4, 5, 6, 7, 8, 9, 15];

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private SettingsService $settingsService,
        private CharacterClassService $characterClassService,
    ) {
    }

    /**
     * Build initial context for the Fleet Calculator page: planets/moons with stationed ships
     * and stored resources, player drive/cargo techs, and ship baseline stats.
     *
     * @return array<string, mixed>
     */
    public function getContext(PlayerService $player): array
    {
        $currentPlanet = $player->planets->current();
        $planets = [];

        foreach ($player->planets->all() as $planet) {
            $coords = $planet->getPlanetCoordinates();
            $stationed = [];
            foreach (self::FLYABLE_SHIPS as $machineName) {
                $amount = $planet->getObjectAmount($machineName);
                if ($amount > 0) {
                    $stationed[$machineName] = $amount;
                }
            }

            $planets[] = [
                'id' => $planet->getPlanetId(),
                'name' => $planet->getPlanetName(),
                'coords' => $coords->asString(),
                'galaxy' => $coords->galaxy,
                'system' => $coords->system,
                'position' => $coords->position,
                'type' => $planet->getPlanetType()->value,
                'is_moon' => $planet->isMoon(),
                'is_current' => $planet->getPlanetId() === $currentPlanet->getPlanetId(),
                'metal' => (int)floor($planet->metal()->get()),
                'crystal' => (int)floor($planet->crystal()->get()),
                'deuterium' => (int)floor($planet->deuterium()->get()),
                'stationed' => $stationed,
            ];
        }

        $ships = [];
        foreach (self::FLYABLE_SHIPS as $machineName) {
            $unit = ObjectService::getUnitObjectByMachineName($machineName);
            $ships[] = [
                'id' => $unit->id,
                'machine_name' => $unit->machine_name,
                'class_name' => $unit->class_name,
                'title' => $unit->title,
                'speed' => (int)$unit->properties->speed->calculate($player)->totalValue,
                'cargo' => (int)$unit->properties->capacity->calculate($player)->totalValue,
                'fuel' => (int)$unit->properties->fuel->rawValue,
                'current_amount' => $currentPlanet->getObjectAmount($machineName),
            ];
        }

        $hasDetailedSpeed = $this->characterClassService->hasDetailedFleetSpeedSettings($player->getUser());

        return [
            'current_planet_id' => $currentPlanet->getPlanetId(),
            'planets' => $planets,
            'ships' => $ships,
            'techs' => [
                'combustion_drive' => $player->getResearchLevel('combustion_drive'),
                'impulse_drive' => $player->getResearchLevel('impulse_drive'),
                'hyperspace_drive' => $player->getResearchLevel('hyperspace_drive'),
                'hyperspace_technology' => $player->getResearchLevel('hyperspace_technology'),
            ],
            'speed_increment' => $hasDetailedSpeed ? 5 : 10,
            'universe_speeds' => [
                'war' => $this->settingsService->fleetSpeedWar(),
                'holding' => $this->settingsService->fleetSpeedHolding(),
                'peaceful' => $this->settingsService->fleetSpeedPeaceful(),
            ],
            'max_galaxies' => $this->settingsService->numberOfGalaxies(),
            'server_time_utc' => Date::now()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Calculate exact flight duration, arrival/return times, and deuterium fuel across all
     * valid speed steps (100% down to 10%, or 5% for General class).
     *
     * @param array<string, int> $shipCounts machine_name => amount
     * @return array<string, mixed>
     * @throws Exception
     */
    public function calculateFlight(
        PlayerService $player,
        PlanetService $originPlanet,
        Coordinate $target,
        int $targetType,
        int $missionType,
        array $shipCounts,
        int $holdingHours = 0,
    ): array {
        if (!in_array($missionType, self::SUPPORTED_MISSIONS, true)) {
            throw new Exception(__('t_ingame.fleet_calc.error_invalid_mission'));
        }

        $units = $this->buildUnitCollection($shipCounts);
        if ($units->getAmount() <= 0) {
            throw new Exception(__('t_ingame.fleet_calc.error_no_ships'));
        }

        $holdingHours = max(0, min(32, $holdingHours));
        $mission = GameMissionFactory::getMissionById($missionType, []);
        $distance = $this->fleetMissionService->calculateFleetMissionDistance($originPlanet, $target);
        $totalCargo = $units->getTotalCargoCapacity($player);

        // Identify slowest ship in the selected fleet.
        $slowestSpeed = PHP_INT_MAX;
        $slowestShipTitle = '';
        foreach ($units->units as $entry) {
            $unitSpeed = (int)$entry->unitObject->properties->speed->calculate($player)->totalValue;
            if ($unitSpeed > 0 && $unitSpeed < $slowestSpeed) {
                $slowestSpeed = $unitSpeed;
                $slowestShipTitle = $entry->unitObject->title;
            }
        }
        if ($slowestSpeed === PHP_INT_MAX) {
            $slowestSpeed = 0;
        }

        $fleetSpeedMultiplier = match ($mission->getFleetSpeedType()) {
            FleetSpeedType::war => $this->settingsService->fleetSpeedWar(),
            FleetSpeedType::holding => $this->settingsService->fleetSpeedHolding(),
            FleetSpeedType::peaceful => $this->settingsService->fleetSpeedPeaceful(),
        };

        $step = $this->characterClassService->hasDetailedFleetSpeedSettings($player->getUser()) ? 5 : 10;
        $hasReturn = $mission->hasReturnMission();
        $nowTs = (int)Date::now()->timestamp;
        $holdingSeconds = in_array($missionType, [5, 15], true) ? $holdingHours * 3600 : 0;

        $rows = [];
        for ($pct = 100; $pct >= $step; $pct -= $step) {
            $speedFactor = $pct / 10.0;
            $duration = $this->fleetMissionService->calculateFleetMissionDuration(
                $originPlanet,
                $target,
                $units,
                $mission,
                $speedFactor,
            );
            $fuel = (int)$this->fleetMissionService->calculateConsumption(
                $originPlanet,
                $units,
                $target,
                in_array($missionType, [5, 15], true) ? $holdingHours : 0,
                $speedFactor,
            );

            $roundTrip = $hasReturn ? ($duration * 2) + $holdingSeconds : $duration;
            $arrivalTs = $nowTs + $duration;
            $returnTs = $hasReturn ? $nowTs + $roundTrip : null;

            $rows[] = [
                'speed_percent' => $pct,
                'duration_seconds' => $duration,
                'duration_formatted' => self::formatDuration($duration),
                'round_trip_seconds' => $roundTrip,
                'round_trip_formatted' => self::formatDuration($roundTrip),
                'fuel' => $fuel,
                'arrival_utc' => Date::createFromTimestamp($arrivalTs)->format('Y-m-d H:i:s'),
                'return_utc' => $returnTs !== null ? Date::createFromTimestamp($returnTs)->format('Y-m-d H:i:s') : null,
                'fits_cargo' => $totalCargo >= $fuel,
                'dispatch_url' => $this->buildDispatchUrl($originPlanet->getPlanetId(), $target, $targetType, $missionType, $units, 0, 0, 0, $pct),
            ];
        }

        return [
            'origin' => [
                'id' => $originPlanet->getPlanetId(),
                'name' => $originPlanet->getPlanetName(),
                'coords' => $originPlanet->getPlanetCoordinates()->asString(),
            ],
            'target_coords' => $target->asString(),
            'mission_type' => $missionType,
            'mission_label' => $mission->getName(),
            'has_return_mission' => $hasReturn,
            'fleet_speed_multiplier' => $fleetSpeedMultiplier,
            'distance' => $distance,
            'slowest_ship' => $slowestShipTitle,
            'slowest_speed' => $slowestSpeed,
            'total_ships' => $units->getAmount(),
            'total_cargo_capacity' => $totalCargo,
            'holding_hours' => $holdingHours,
            'dispatch_url' => $this->buildDispatchUrl($originPlanet->getPlanetId(), $target, $targetType, $missionType, $units),
            'rows' => $rows,
        ];
    }

    /**
     * Calculate Small Cargo, Large Cargo, and optimal Available Fleet mix needed to move
     * the specified resource payload between two coordinates.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function calculateTransportPlan(
        PlayerService $player,
        PlanetService $originPlanet,
        Coordinate $target,
        int $targetType,
        int $missionType,
        int $metal,
        int $crystal,
        int $deuterium,
        int $speedPercentInt = 100,
    ): array {
        if (!in_array($missionType, [3, 4], true)) {
            $missionType = 3;
        }

        $metal = max(0, $metal);
        $crystal = max(0, $crystal);
        $deuterium = max(0, $deuterium);
        $totalResources = $metal + $crystal + $deuterium;

        if ($totalResources <= 0) {
            throw new Exception(__('t_ingame.fleet_calc.error_no_resources'));
        }

        $step = $this->characterClassService->hasDetailedFleetSpeedSettings($player->getUser()) ? 5 : 10;
        $speedPercentInt = max($step, min(100, (int)(round($speedPercentInt / $step) * $step)));
        $speedFactor = $speedPercentInt / 10.0;
        $mission = GameMissionFactory::getMissionById($missionType, []);

        $smallCargo = ObjectService::getUnitObjectByMachineName('small_cargo');
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');

        $scCap = max(1, (int)$smallCargo->properties->capacity->calculate($player)->totalValue);
        $lcCap = max(1, (int)$largeCargo->properties->capacity->calculate($player)->totalValue);

        $availableSc = $originPlanet->getObjectAmount('small_cargo');
        $availableLc = $originPlanet->getObjectAmount('large_cargo');

        $scNeeded = (int)ceil($totalResources / $scCap);
        $lcNeeded = (int)ceil($totalResources / $lcCap);

        // Compute flight duration & fuel for each pure cargo option.
        $scUnits = new UnitCollection();
        $scUnits->addUnit($smallCargo, $scNeeded);
        $scDuration = $this->fleetMissionService->calculateFleetMissionDuration($originPlanet, $target, $scUnits, $mission, $speedFactor);
        $scFuel = (int)$this->fleetMissionService->calculateConsumption($originPlanet, $scUnits, $target, 0, $speedFactor);

        $lcUnits = new UnitCollection();
        $lcUnits->addUnit($largeCargo, $lcNeeded);
        $lcDuration = $this->fleetMissionService->calculateFleetMissionDuration($originPlanet, $target, $lcUnits, $mission, $speedFactor);
        $lcFuel = (int)$this->fleetMissionService->calculateConsumption($originPlanet, $lcUnits, $target, 0, $speedFactor);

        // Compute optimal stationed fleet mix (Large Cargos first, then Small Cargos).
        $mixLc = min($availableLc, (int)floor($totalResources / $lcCap));
        $remaining = max(0, $totalResources - ($mixLc * $lcCap));

        // If remaining fits in 1 more available LC and saves lots of SCs (or not enough SCs), use another LC.
        if ($remaining > 0 && $mixLc < $availableLc && ($availableSc * $scCap < $remaining || $remaining > ($scCap * 2))) {
            $mixLc++;
            $remaining = 0;
        }
        $mixSc = $remaining > 0 ? min($availableSc, (int)ceil($remaining / $scCap)) : 0;
        $mixCapacity = ($mixLc * $lcCap) + ($mixSc * $scCap);
        $shortfall = max(0, $totalResources - $mixCapacity);

        $mixUnits = new UnitCollection();
        if ($mixLc > 0) {
            $mixUnits->addUnit($largeCargo, $mixLc);
        }
        if ($mixSc > 0) {
            $mixUnits->addUnit($smallCargo, $mixSc);
        }

        $mixDuration = $mixUnits->getAmount() > 0
            ? $this->fleetMissionService->calculateFleetMissionDuration($originPlanet, $target, $mixUnits, $mission, $speedFactor)
            : 0;
        $mixFuel = $mixUnits->getAmount() > 0
            ? (int)$this->fleetMissionService->calculateConsumption($originPlanet, $mixUnits, $target, 0, $speedFactor)
            : 0;

        return [
            'origin' => [
                'id' => $originPlanet->getPlanetId(),
                'name' => $originPlanet->getPlanetName(),
                'coords' => $originPlanet->getPlanetCoordinates()->asString(),
            ],
            'target_coords' => $target->asString(),
            'mission_type' => $missionType,
            'mission_label' => $mission->getName(),
            'speed_percent' => $speedPercentInt,
            'payload' => [
                'metal' => $metal,
                'crystal' => $crystal,
                'deuterium' => $deuterium,
                'total' => $totalResources,
            ],
            'large_cargo' => [
                'unit_capacity' => $lcCap,
                'needed' => $lcNeeded,
                'available' => $availableLc,
                'enough' => $availableLc >= $lcNeeded,
                'duration_seconds' => $lcDuration,
                'duration_formatted' => self::formatDuration($lcDuration),
                'fuel' => $lcFuel,
                'dispatch_url' => $this->buildDispatchUrl($originPlanet->getPlanetId(), $target, $targetType, $missionType, $lcUnits, $metal, $crystal, $deuterium, $speedPercentInt),
            ],
            'small_cargo' => [
                'unit_capacity' => $scCap,
                'needed' => $scNeeded,
                'available' => $availableSc,
                'enough' => $availableSc >= $scNeeded,
                'duration_seconds' => $scDuration,
                'duration_formatted' => self::formatDuration($scDuration),
                'fuel' => $scFuel,
                'dispatch_url' => $this->buildDispatchUrl($originPlanet->getPlanetId(), $target, $targetType, $missionType, $scUnits, $metal, $crystal, $deuterium, $speedPercentInt),
            ],
            'available_mix' => [
                'large_cargo' => $mixLc,
                'small_cargo' => $mixSc,
                'capacity' => $mixCapacity,
                'shortfall' => $shortfall,
                'can_cover_all' => $shortfall === 0 && $mixUnits->getAmount() > 0,
                'duration_seconds' => $mixDuration,
                'duration_formatted' => $mixDuration > 0 ? self::formatDuration($mixDuration) : '—',
                'fuel' => $mixFuel,
                'dispatch_url' => $mixUnits->getAmount() > 0
                    ? $this->buildDispatchUrl($originPlanet->getPlanetId(), $target, $targetType, $missionType, $mixUnits, $metal, $crystal, $deuterium, $speedPercentInt)
                    : null,
            ],
        ];
    }

    /**
     * Build an empire-wide resource consolidation sheet showing how to gather resources from
     * every colony/moon to a chosen destination planet/moon with 1-click Transport links.
     *
     * @return array<string, mixed>
     */
    public function buildEmpireConsolidationPlan(
        PlayerService $player,
        PlanetService $destinationPlanet,
        int $reserveDeuterium = 0,
    ): array {
        $reserveDeuterium = max(0, $reserveDeuterium);
        $destCoords = $destinationPlanet->getPlanetCoordinates();
        $destType = $destinationPlanet->getPlanetType()->value;
        $transportMission = GameMissionFactory::getMissionById(3, []);

        $smallCargo = ObjectService::getUnitObjectByMachineName('small_cargo');
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');
        $scCap = max(1, (int)$smallCargo->properties->capacity->calculate($player)->totalValue);
        $lcCap = max(1, (int)$largeCargo->properties->capacity->calculate($player)->totalValue);

        $rows = [];
        $totals = [
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'total_resources' => 0,
            'lc_needed' => 0,
            'sc_needed' => 0,
            'fuel' => 0,
        ];

        foreach ($player->planets->all() as $source) {
            if ($source->getPlanetId() === $destinationPlanet->getPlanetId()) {
                continue;
            }

            $metal = (int)floor($source->metal()->get());
            $crystal = (int)floor($source->crystal()->get());
            $planetDeut = (int)floor($source->deuterium()->get());
            $deut = max(0, $planetDeut - $reserveDeuterium);
            $totalRes = $metal + $crystal + $deut;

            $lcNeeded = $totalRes > 0 ? (int)ceil($totalRes / $lcCap) : 0;
            $scNeeded = $totalRes > 0 ? (int)ceil($totalRes / $scCap) : 0;
            $availLc = $source->getObjectAmount('large_cargo');
            $availSc = $source->getObjectAmount('small_cargo');

            $duration = 0;
            $fuel = 0;
            $dispatchUrl = null;

            if ($totalRes > 0) {
                $mixLc = min($availLc, (int)floor($totalRes / $lcCap));
                $rem = max(0, $totalRes - ($mixLc * $lcCap));
                if ($rem > 0 && $mixLc < $availLc && ($availSc * $scCap < $rem || $rem > ($scCap * 2))) {
                    $mixLc++;
                    $rem = 0;
                }
                $mixSc = $rem > 0 ? min($availSc, (int)ceil($rem / $scCap)) : 0;

                $evalUnits = new UnitCollection();
                if ($mixLc > 0) {
                    $evalUnits->addUnit($largeCargo, $mixLc);
                }
                if ($mixSc > 0) {
                    $evalUnits->addUnit($smallCargo, $mixSc);
                }

                // If planet has ships to launch, calculate using its actual mix; otherwise estimate with LC.
                if ($evalUnits->getAmount() > 0) {
                    $duration = $this->fleetMissionService->calculateFleetMissionDuration($source, $destCoords, $evalUnits, $transportMission, 10.0);
                    $fuel = (int)$this->fleetMissionService->calculateConsumption($source, $evalUnits, $destCoords, 0, 10.0);
                    $haulDeut = max(0, min($deut, $planetDeut - $fuel));
                    $dispatchUrl = $this->buildDispatchUrl(
                        $source->getPlanetId(),
                        $destCoords,
                        $destType,
                        3,
                        $evalUnits,
                        $metal,
                        $crystal,
                        $haulDeut,
                    );
                } else {
                    $estUnits = new UnitCollection();
                    $estUnits->addUnit($largeCargo, max(1, $lcNeeded));
                    $duration = $this->fleetMissionService->calculateFleetMissionDuration($source, $destCoords, $estUnits, $transportMission, 10.0);
                    $fuel = (int)$this->fleetMissionService->calculateConsumption($source, $estUnits, $destCoords, 0, 10.0);
                }
            }

            $totals['metal'] += $metal;
            $totals['crystal'] += $crystal;
            $totals['deuterium'] += $deut;
            $totals['total_resources'] += $totalRes;
            $totals['lc_needed'] += $lcNeeded;
            $totals['sc_needed'] += $scNeeded;
            $totals['fuel'] += $fuel;

            $rows[] = [
                'planet_id' => $source->getPlanetId(),
                'name' => $source->getPlanetName(),
                'coords' => $source->getPlanetCoordinates()->asString(),
                'is_moon' => $source->isMoon(),
                'metal' => $metal,
                'crystal' => $crystal,
                'deuterium' => $deut,
                'total_resources' => $totalRes,
                'lc_needed' => $lcNeeded,
                'lc_available' => $availLc,
                'sc_needed' => $scNeeded,
                'sc_available' => $availSc,
                'can_haul_all' => (($availLc * $lcCap) + ($availSc * $scCap)) >= $totalRes && $totalRes > 0,
                'duration_seconds' => $duration,
                'duration_formatted' => $duration > 0 ? self::formatDuration($duration) : '—',
                'fuel' => $fuel,
                'dispatch_url' => $dispatchUrl,
            ];
        }

        return [
            'destination' => [
                'id' => $destinationPlanet->getPlanetId(),
                'name' => $destinationPlanet->getPlanetName(),
                'coords' => $destCoords->asString(),
                'is_moon' => $destinationPlanet->isMoon(),
            ],
            'reserve_deuterium' => $reserveDeuterium,
            'lc_capacity' => $lcCap,
            'sc_capacity' => $scCap,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Format seconds as HH:MM:SS or Xd HH:MM:SS.
     */
    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        if ($days > 0) {
            return sprintf('%dd %02d:%02d:%02d', $days, $hours, $minutes, $secs);
        }

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
    }

    /**
     * @param array<string, int> $shipCounts
     */
    private function buildUnitCollection(array $shipCounts): UnitCollection
    {
        $units = new UnitCollection();
        foreach (self::FLYABLE_SHIPS as $machineName) {
            $amount = max(0, (int)($shipCounts[$machineName] ?? 0));
            if ($amount > 0) {
                $unitObj = ObjectService::getUnitObjectByMachineName($machineName);
                $units->addUnit($unitObj, $amount);
            }
        }

        return $units;
    }

    private function buildDispatchUrl(
        int $originPlanetId,
        Coordinate $target,
        int $targetType,
        int $missionType,
        UnitCollection $units,
        int $metal = 0,
        int $crystal = 0,
        int $deuterium = 0,
        int|null $speedPercent = null,
    ): string {
        $params = [
            'cp' => $originPlanetId,
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'type' => in_array($targetType, [1, 2, 3], true) ? $targetType : 1,
            'mission' => $missionType,
        ];
        foreach ($units->units as $entry) {
            if ($entry->amount > 0) {
                $params['am' . $entry->unitObject->id] = $entry->amount;
            }
        }
        if ($metal > 0) {
            $params['metal'] = $metal;
        }
        if ($crystal > 0) {
            $params['crystal'] = $crystal;
        }
        if ($deuterium > 0) {
            $params['deuterium'] = $deuterium;
        }
        if ($speedPercent !== null && $speedPercent > 0) {
            $params['speed'] = $speedPercent;
        }

        return route('fleet.index', $params);
    }
}
