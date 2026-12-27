<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Enums\FleetSpeedType;
use OGame\Factories\GameMissionFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet;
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
     * Build a 1-click Transport Fleet Dispatch URL from $originPlanet to $destinationPlanet,
     * pre-selecting the optimal stationed LC/SC cargo mix and fuel-deducted Metal/Crystal/Deuterium
     * when the origin has stationed cargos & stored resources.
     */
    public function buildQuickTransportUrl(
        PlayerService $player,
        PlanetService $originPlanet,
        PlanetService $destinationPlanet,
    ): string {
        $destCoords = $destinationPlanet->getPlanetCoordinates();
        $destType = $destinationPlanet->getPlanetType()->value;

        $smallCargo = ObjectService::getUnitObjectByMachineName('small_cargo');
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');
        $scCap = max(1, (int)$smallCargo->properties->capacity->calculate($player)->totalValue);
        $lcCap = max(1, (int)$largeCargo->properties->capacity->calculate($player)->totalValue);

        $metal = (int)floor($originPlanet->metal()->get());
        $crystal = (int)floor($originPlanet->crystal()->get());
        $planetDeut = (int)floor($originPlanet->deuterium()->get());
        $totalRes = $metal + $crystal + $planetDeut;

        $availLc = $originPlanet->getObjectAmount('large_cargo');
        $availSc = $originPlanet->getObjectAmount('small_cargo');

        $evalUnits = new UnitCollection();
        if ($totalRes > 0) {
            $mixLc = min($availLc, (int)floor($totalRes / $lcCap));
            $rem = max(0, $totalRes - ($mixLc * $lcCap));
            if ($rem > 0 && $mixLc < $availLc && ($availSc * $scCap < $rem || $rem > ($scCap * 2))) {
                $mixLc++;
                $rem = 0;
            }
            $mixSc = $rem > 0 ? min($availSc, (int)ceil($rem / $scCap)) : 0;

            if ($mixLc > 0) {
                $evalUnits->addUnit($largeCargo, $mixLc);
            }
            if ($mixSc > 0) {
                $evalUnits->addUnit($smallCargo, $mixSc);
            }
        }

        if ($evalUnits->getAmount() > 0 && $totalRes > 0) {
            $fuel = (int)$this->fleetMissionService->calculateConsumption($originPlanet, $evalUnits, $destCoords, 0, 10.0);
            $haulDeut = max(0, $planetDeut - $fuel);

            return $this->buildDispatchUrl(
                $originPlanet->getPlanetId(),
                $destCoords,
                $destType,
                3,
                $evalUnits,
                $metal,
                $crystal,
                $haulDeut,
            );
        }

        return $this->buildDispatchUrl(
            $originPlanet->getPlanetId(),
            $destCoords,
            $destType,
            3,
            new UnitCollection(),
        );
    }

    /**
     * Solve the optimal fleetsave target coordinate and speed % so the fleet lands as close as possible
     * to the commander's desired wake-up duration / UTC return time, returning exact Departure,
     * Recall-Window, Turnaround, and Landing UTC clocks plus 1-click pre-filled Fleet Dispatch URLs.
     *
     * @param array<string, int> $shipCounts machine_name => amount
     * @return array<string, mixed>
     * @throws Exception
     */
    public function planFleetsave(
        PlayerService $player,
        PlanetService $originPlanet,
        string $mode,
        array $shipCounts,
        int $desiredSeconds,
        int $metal = 0,
        int $crystal = 0,
        int $deuterium = 0,
        Coordinate|null $manualTarget = null,
        int|null $manualTargetType = null,
    ): array {
        $allowedModes = ['deployment', 'moon', 'colonisation', 'harvest'];
        if (!in_array($mode, $allowedModes, true)) {
            throw new Exception(__('t_ingame.fleet_calc.fs_error_invalid_mode'));
        }

        $units = $this->buildUnitCollection($shipCounts);
        if ($units->getAmount() <= 0) {
            throw new Exception(__('t_ingame.fleet_calc.error_no_ships'));
        }

        $desiredSeconds = max(60, min(14 * 86400, $desiredSeconds));
        $missionType = match ($mode) {
            'deployment', 'moon' => 4,
            'colonisation' => 7,
            'harvest' => 8,
        };
        $isRoundTrip = in_array($mode, ['colonisation', 'harvest'], true);
        $mission = GameMissionFactory::getMissionById($missionType, []);

        $warnings = [];
        if ($mode === 'colonisation' && $units->getAmountByMachineName('colony_ship') <= 0) {
            $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_need_colony_ship');
        }
        if ($mode === 'harvest' && $units->getAmountByMachineName('recycler') <= 0) {
            $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_need_recycler');
        }

        $originIsMoon = $originPlanet->isMoon();
        if (!$originIsMoon && $isRoundTrip) {
            $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_planet_phalanx');
        }

        $candidates = $this->buildFleetsaveCandidates($player, $originPlanet, $mode, $manualTarget, $manualTargetType, $warnings);
        if ($candidates === []) {
            throw new Exception(__('t_ingame.fleet_calc.fs_error_no_candidates'));
        }

        $step = $this->characterClassService->hasDetailedFleetSpeedSettings($player->getUser()) ? 5 : 10;
        $nowTs = (int)Date::now()->timestamp;
        $targetWakeTs = $nowTs + $desiredSeconds;
        $totalCargo = $units->getTotalCargoCapacity($player);

        $originMetal = (int)floor($originPlanet->metal()->get());
        $originCrystal = (int)floor($originPlanet->crystal()->get());
        $originDeut = (int)floor($originPlanet->deuterium()->get());
        $wantMetal = max(0, min($originMetal, $metal));
        $wantCrystal = max(0, min($originCrystal, $crystal));
        $wantDeut = max(0, min($originDeut, $deuterium));

        $evaluated = [];
        foreach ($candidates as $candidate) {
            $candCoord = $candidate['coordinate'];
            $candType = $candidate['type'];
            $candIsMoon = $candidate['is_moon'];

            $safetyCode = $this->classifyFleetsaveSafety($originIsMoon, $mode, $candIsMoon);
            $safetyLabel = match ($safetyCode) {
                'safe' => (string)__('t_ingame.fleet_calc.fs_safety_safe'),
                'partial' => (string)__('t_ingame.fleet_calc.fs_safety_partial'),
                'recall_safe' => (string)__('t_ingame.fleet_calc.fs_safety_recall_safe'),
                default => (string)__('t_ingame.fleet_calc.fs_safety_visible'),
            };
            $safetyRank = match ($safetyCode) {
                'safe' => 0,
                'partial' => 1,
                'recall_safe' => 2,
                default => 3,
            };

            for ($pct = 100; $pct >= $step; $pct -= $step) {
                $speedFactor = $pct / 10.0;
                $oneWay = $this->fleetMissionService->calculateFleetMissionDuration(
                    $originPlanet,
                    $candCoord,
                    $units,
                    $mission,
                    $speedFactor,
                );
                $fuel = (int)$this->fleetMissionService->calculateConsumption(
                    $originPlanet,
                    $units,
                    $candCoord,
                    0,
                    $speedFactor,
                );

                $totalDuration = $isRoundTrip ? ($oneWay * 2) : $oneWay;
                $deltaSeconds = $totalDuration - $desiredSeconds;
                $absDelta = abs($deltaSeconds);

                $haulDeut = max(0, min($wantDeut, $originDeut - $fuel));
                $haulTotal = $wantMetal + $wantCrystal + $haulDeut;
                $enoughDeut = $originDeut >= $fuel;
                $fitsFuel = $totalCargo >= $fuel;
                $fitsAllCargo = $totalCargo >= ($fuel + $haulTotal);

                $halfDesired = intdiv($desiredSeconds, 2);
                $recallExactTs = ($oneWay > $halfDesired && $halfDesired >= 60) ? ($nowTs + $halfDesired) : null;
                $recallLatestTs = $nowTs + max(1, $oneWay - 1);
                $recallMidpointTs = $nowTs + max(1, intdiv($oneWay, 2));

                if ($isRoundTrip) {
                    $recallHint = $recallExactTs !== null
                        ? (string)__('t_ingame.fleet_calc.fs_recall_exact_hint', ['time' => Date::createFromTimestamp($recallExactTs)->format('H:i:s')])
                        : (string)__('t_ingame.fleet_calc.fs_recall_before_hint', ['time' => Date::createFromTimestamp($recallLatestTs)->format('H:i:s')]);
                } else {
                    $recallHint = $recallExactTs !== null
                        ? (string)__('t_ingame.fleet_calc.fs_recall_exact_hint', ['time' => Date::createFromTimestamp($recallExactTs)->format('H:i:s')])
                        : (string)__('t_ingame.fleet_calc.fs_recall_deploy_hint', ['time' => Date::createFromTimestamp($recallMidpointTs)->format('H:i:s')]);
                }

                $evaluated[] = [
                    'target_coords' => $candCoord->asString(),
                    'target_label' => $candidate['label'],
                    'target_type' => $candType,
                    'has_debris' => $candidate['has_debris'],
                    'speed_percent' => $pct,
                    'mission_type' => $missionType,
                    'mission_label' => $mission->getName(),
                    'is_round_trip' => $isRoundTrip,
                    'one_way_seconds' => $oneWay,
                    'one_way_formatted' => self::formatDuration($oneWay),
                    'total_seconds' => $totalDuration,
                    'total_formatted' => self::formatDuration($totalDuration),
                    'delta_seconds' => $deltaSeconds,
                    'abs_delta_seconds' => $absDelta,
                    'delta_formatted' => self::formatSignedOffset($deltaSeconds),
                    'departure_utc' => Date::createFromTimestamp($nowTs)->format('Y-m-d H:i:s'),
                    'turnaround_utc' => Date::createFromTimestamp($nowTs + $oneWay)->format('Y-m-d H:i:s'),
                    'arrival_utc' => Date::createFromTimestamp($nowTs + $totalDuration)->format('Y-m-d H:i:s'),
                    'recall_latest_utc' => Date::createFromTimestamp($recallLatestTs)->format('Y-m-d H:i:s'),
                    'recall_exact_utc' => $recallExactTs !== null ? Date::createFromTimestamp($recallExactTs)->format('Y-m-d H:i:s') : null,
                    'recall_midpoint_utc' => Date::createFromTimestamp($recallMidpointTs)->format('Y-m-d H:i:s'),
                    'recall_hint' => $recallHint,
                    'fuel' => $fuel,
                    'enough_deuterium' => $enoughDeut,
                    'fits_fuel' => $fitsFuel,
                    'fits_all_cargo' => $fitsAllCargo,
                    'safety_code' => $safetyCode,
                    'safety_label' => $safetyLabel,
                    'safety_rank' => $safetyRank,
                    'haul_metal' => $wantMetal,
                    'haul_crystal' => $wantCrystal,
                    'haul_deuterium' => $haulDeut,
                    'dispatch_url' => $this->buildDispatchUrl(
                        $originPlanet->getPlanetId(),
                        $candCoord,
                        $candType,
                        $missionType,
                        $units,
                        $wantMetal,
                        $wantCrystal,
                        $haulDeut,
                        $pct,
                    ),
                ];
            }
        }

        usort($evaluated, static function (array $a, array $b): int {
            $aFeasible = ($a['enough_deuterium'] && $a['fits_fuel']) ? 0 : 1;
            $bFeasible = ($b['enough_deuterium'] && $b['fits_fuel']) ? 0 : 1;
            if ($aFeasible !== $bFeasible) {
                return $aFeasible <=> $bFeasible;
            }

            // Bucket within 60 seconds so near-exact matches prefer Phalanx-safe, active DFs, and lower fuel.
            $aBucket = intdiv((int)$a['abs_delta_seconds'], 60);
            $bBucket = intdiv((int)$b['abs_delta_seconds'], 60);
            if ($aBucket !== $bBucket) {
                return $aBucket <=> $bBucket;
            }

            if ($a['safety_rank'] !== $b['safety_rank']) {
                return $a['safety_rank'] <=> $b['safety_rank'];
            }

            if ($a['has_debris'] !== $b['has_debris']) {
                return $a['has_debris'] ? -1 : 1;
            }

            if ($a['abs_delta_seconds'] !== $b['abs_delta_seconds']) {
                return $a['abs_delta_seconds'] <=> $b['abs_delta_seconds'];
            }

            return $a['fuel'] <=> $b['fuel'];
        });

        // Deduplicate by (target_coords, speed_percent) and keep top 8 options.
        $options = [];
        $seen = [];
        foreach ($evaluated as $entry) {
            $key = $entry['target_coords'] . '@' . $entry['speed_percent'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            unset($entry['safety_rank']);
            $options[] = $entry;
            if (count($options) >= 8) {
                break;
            }
        }

        $best = $options[0];
        if (!$best['enough_deuterium'] || !$best['fits_fuel']) {
            $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_not_enough_deut');
        } elseif (!$best['fits_all_cargo']) {
            $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_cargo_shortfall');
        }

        return [
            'origin' => [
                'id' => $originPlanet->getPlanetId(),
                'name' => $originPlanet->getPlanetName(),
                'coords' => $originPlanet->getPlanetCoordinates()->asString(),
                'is_moon' => $originIsMoon,
            ],
            'mode' => $mode,
            'mission_type' => $missionType,
            'mission_label' => $mission->getName(),
            'is_round_trip' => $isRoundTrip,
            'desired_seconds' => $desiredSeconds,
            'desired_formatted' => self::formatDuration($desiredSeconds),
            'now_utc' => Date::createFromTimestamp($nowTs)->format('Y-m-d H:i:s'),
            'desired_return_utc' => Date::createFromTimestamp($targetWakeTs)->format('Y-m-d H:i:s'),
            'total_ships' => $units->getAmount(),
            'total_cargo_capacity' => $totalCargo,
            'warnings' => $warnings,
            'best' => $best,
            'options' => $options,
        ];
    }

    /**
     * Format a signed duration offset (e.g. "+00:04:12", "-00:02:30", or "Exact match").
     */
    public static function formatSignedOffset(int $deltaSeconds): string
    {
        if ($deltaSeconds === 0) {
            return (string)__('t_ingame.fleet_calc.fs_exact_match');
        }

        $sign = $deltaSeconds > 0 ? '+' : '-';

        return $sign . self::formatDuration(abs($deltaSeconds));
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

    /**
     * Resolve candidate target coordinates for the chosen Fleetsave mode (or wrap a single manual target).
     *
     * @param list<string> $warnings
     * @return list<array{coordinate: Coordinate, type: int, label: string, is_moon: bool, has_debris: bool}>
     * @throws Exception
     */
    private function buildFleetsaveCandidates(
        PlayerService $player,
        PlanetService $originPlanet,
        string $mode,
        Coordinate|null $manualTarget,
        int|null $manualTargetType,
        array &$warnings,
    ): array {
        if ($manualTarget !== null) {
            $resolvedType = match ($mode) {
                'harvest' => PlanetType::DebrisField->value,
                'colonisation' => PlanetType::Planet->value,
                'moon' => $manualTargetType ?? PlanetType::Moon->value,
                default => $manualTargetType ?? PlanetType::Planet->value,
            };

            return [[
                'coordinate' => $manualTarget,
                'type' => $resolvedType,
                'label' => '[' . $manualTarget->asString() . ']',
                'is_moon' => $resolvedType === PlanetType::Moon->value,
                'has_debris' => false,
            ]];
        }

        if ($mode === 'moon' || $mode === 'deployment') {
            $moons = [];
            $planets = [];
            foreach ($player->planets->all() as $owned) {
                if ($owned->getPlanetId() === $originPlanet->getPlanetId()) {
                    continue;
                }
                $entry = [
                    'coordinate' => $owned->getPlanetCoordinates(),
                    'type' => $owned->getPlanetType()->value,
                    'label' => $owned->getPlanetName() . ($owned->isMoon() ? ' (M)' : ''),
                    'is_moon' => $owned->isMoon(),
                    'has_debris' => false,
                ];
                if ($owned->isMoon()) {
                    $moons[] = $entry;
                } else {
                    $planets[] = $entry;
                }
            }

            if ($mode === 'moon') {
                if ($moons !== []) {
                    return $moons;
                }
                if ($planets !== []) {
                    $warnings[] = (string)__('t_ingame.fleet_calc.fs_warn_no_other_moon');

                    return $planets;
                }
                throw new Exception(__('t_ingame.fleet_calc.fs_error_no_deploy_target'));
            }

            $allOwn = array_merge($moons, $planets);
            if ($allOwn === []) {
                throw new Exception(__('t_ingame.fleet_calc.fs_error_no_deploy_target'));
            }

            return $allOwn;
        }

        if ($mode === 'colonisation') {
            return $this->resolveColonisationCandidates($originPlanet);
        }

        return $this->resolveHarvestCandidates($originPlanet);
    }

    /**
     * Find verified empty planet slots spanning same-system to cross-galaxy in a single batch query.
     *
     * @return list<array{coordinate: Coordinate, type: int, label: string, is_moon: bool, has_debris: bool}>
     */
    private function resolveColonisationCandidates(PlanetService $originPlanet): array
    {
        $originCoords = $originPlanet->getPlanetCoordinates();
        $offsets = [0, 1, 2, 3, 5, 8, 12, 20, 35, 60, 100, 160, 240];
        $candidateSystems = [];
        foreach ($offsets as $offset) {
            $candidateSystems[] = $this->wrapSystem($originCoords->system + $offset);
        }
        $candidateSystems = array_values(array_unique($candidateSystems));

        $occupied = [];
        $rows = Planet::where('galaxy', $originCoords->galaxy)
            ->whereIn('system', $candidateSystems)
            ->where('planet_type', PlanetType::Planet->value)
            ->get(['system', 'planet']);
        foreach ($rows as $row) {
            $occupied[$row->system . ':' . $row->planet] = true;
        }

        $preferredSlots = [8, 7, 9, 6, 10, 5, 11, 4, 12, 3, 13, 2, 14, 1, 15];
        $candidates = [];
        $emptyTag = (string)__('t_ingame.fleet_calc.fs_empty_slot_tag');

        foreach ($candidateSystems as $sys) {
            foreach ($preferredSlots as $slot) {
                if ($sys === $originCoords->system && $slot === $originCoords->position) {
                    continue;
                }
                if (!isset($occupied[$sys . ':' . $slot])) {
                    $coord = new Coordinate($originCoords->galaxy, $sys, $slot);
                    $candidates[] = [
                        'coordinate' => $coord,
                        'type' => PlanetType::Planet->value,
                        'label' => $emptyTag . ' [' . $coord->asString() . ']',
                        'is_moon' => false,
                        'has_debris' => false,
                    ];
                    break;
                }
            }
        }

        $maxGalaxies = max(1, $this->settingsService->numberOfGalaxies());
        if ($maxGalaxies > 1) {
            $nextGalaxy = ($originCoords->galaxy % $maxGalaxies) + 1;
            $nextOccupied = Planet::where('galaxy', $nextGalaxy)
                ->where('system', $originCoords->system)
                ->where('planet_type', PlanetType::Planet->value)
                ->pluck('planet')
                ->all();
            $nextOccupiedMap = array_flip(array_map('intval', $nextOccupied));
            foreach ($preferredSlots as $slot) {
                if (!isset($nextOccupiedMap[$slot])) {
                    $coord = new Coordinate($nextGalaxy, $originCoords->system, $slot);
                    $candidates[] = [
                        'coordinate' => $coord,
                        'type' => PlanetType::Planet->value,
                        'label' => $emptyTag . ' [' . $coord->asString() . ']',
                        'is_moon' => false,
                        'has_debris' => false,
                    ];
                    break;
                }
            }
        }

        return $candidates;
    }

    /**
     * Gather nearby Debris Field coordinates (prioritizing live non-empty DFs plus distance bands).
     *
     * @return list<array{coordinate: Coordinate, type: int, label: string, is_moon: bool, has_debris: bool}>
     */
    private function resolveHarvestCandidates(PlanetService $originPlanet): array
    {
        $originCoords = $originPlanet->getPlanetCoordinates();
        $candidates = [];
        $seen = [];

        $activeDfTag = (string)__('t_ingame.fleet_calc.fs_active_df_tag');
        $dfShort = (string)__('t_ingame.fleet_calc.type_debris');

        // Query live non-empty debris fields in the origin galaxy first.
        $liveDebris = DebrisField::where('galaxy', $originCoords->galaxy)
            ->whereRaw('(metal + crystal + deuterium) > 0')
            ->limit(30)
            ->get(['galaxy', 'system', 'planet']);

        foreach ($liveDebris as $df) {
            $coord = new Coordinate((int)$df->galaxy, (int)$df->system, (int)$df->planet);
            $key = $coord->asString();
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $candidates[] = [
                    'coordinate' => $coord,
                    'type' => PlanetType::DebrisField->value,
                    'label' => $activeDfTag . ' [' . $key . ']',
                    'is_moon' => false,
                    'has_debris' => true,
                ];
            }
        }

        // Always include same-system DF at origin coordinates + an alternate slot in same system, plus distance bands.
        $altPos = $originCoords->position === 8 ? 7 : 8;
        $fallbackCoords = [
            new Coordinate($originCoords->galaxy, $originCoords->system, $originCoords->position),
            new Coordinate($originCoords->galaxy, $originCoords->system, $altPos),
        ];
        foreach ([1, 2, 4, 8, 15, 30, 60, 120, 240] as $offset) {
            $fallbackCoords[] = new Coordinate($originCoords->galaxy, $this->wrapSystem($originCoords->system + $offset), 8);
        }

        foreach ($fallbackCoords as $coord) {
            $key = $coord->asString();
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $candidates[] = [
                    'coordinate' => $coord,
                    'type' => PlanetType::DebrisField->value,
                    'label' => $dfShort . ' [' . $key . ']',
                    'is_moon' => false,
                    'has_debris' => false,
                ];
            }
        }

        return $candidates;
    }

    private function classifyFleetsaveSafety(bool $originIsMoon, string $mode, bool $targetIsMoon): string
    {
        if ($mode === 'moon' || ($mode === 'deployment' && $targetIsMoon)) {
            return $originIsMoon ? 'safe' : 'partial';
        }

        if ($mode === 'deployment') {
            return 'recall_safe';
        }

        return $originIsMoon ? 'safe' : 'visible';
    }

    private function wrapSystem(int $system): int
    {
        $max = UniverseConstants::MAX_SYSTEM_COUNT;

        return (($system - 1) % $max + $max) % $max + 1;
    }
}
