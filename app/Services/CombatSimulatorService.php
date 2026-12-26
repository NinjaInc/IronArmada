<?php

namespace OGame\Services;

use OGame\Enums\CharacterClass;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;

/**
 * Runs multi-iteration battle simulations using Iron Armada's real BattleEngine (Rust or PHP).
 */
class CombatSimulatorService
{
    public const MAX_ITERATIONS = 10;

    public const MAX_UNITS_PER_TYPE = 500000;

    public const MAX_TOTAL_UNITS = 2000000;

    public const LARGE_BATTLE_UNIT_THRESHOLD = 50000;

    /**
     * Ship machine names that cannot participate as attacking fleet ships.
     *
     * @var list<string>
     */
    private const NON_ATTACKING_SHIPS = [
        'solar_satellite',
        'crawler',
    ];

    /**
     * Defense machine names that never participate in fleet combat.
     *
     * @var list<string>
     */
    private const EXCLUDED_DEFENSES = [
        'interplanetary_missile',
        'anti_ballistic_missile',
    ];

    public function __construct(
        private PlayerServiceFactory $playerServiceFactory,
        private SettingsService $settingsService,
        private RaidWavePlannerService $raidWavePlanner,
    ) {
    }

    /**
     * @return array<int, array{id: int, machine_name: string, title: string}>
     */
    public function getAttackerShipCatalog(): array
    {
        $catalog = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            if (in_array($ship->machine_name, self::NON_ATTACKING_SHIPS, true)) {
                continue;
            }
            $catalog[] = [
                'id' => $ship->id,
                'machine_name' => $ship->machine_name,
                'title' => $ship->title,
            ];
        }

        return $catalog;
    }

    /**
     * @return array<int, array{id: int, machine_name: string, title: string}>
     */
    public function getDefenderShipCatalog(): array
    {
        $catalog = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $catalog[] = [
                'id' => $ship->id,
                'machine_name' => $ship->machine_name,
                'title' => $ship->title,
            ];
        }

        return $catalog;
    }

    /**
     * @return array<int, array{id: int, machine_name: string, title: string}>
     */
    public function getDefenderDefenseCatalog(): array
    {
        $catalog = [];
        foreach (ObjectService::getDefenseObjects() as $defense) {
            if (in_array($defense->machine_name, self::EXCLUDED_DEFENSES, true)) {
                continue;
            }
            $catalog[] = [
                'id' => $defense->id,
                'machine_name' => $defense->machine_name,
                'title' => $defense->title,
            ];
        }

        return $catalog;
    }

    /**
     * Run a combat simulation and return aggregated statistics across iterations.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function simulate(array $params, PlanetService $contextPlanet): array
    {
        $attackerWeapon = $this->clampInt($params['attacker_weapon'] ?? 0, 0, 50);
        $attackerShield = $this->clampInt($params['attacker_shield'] ?? 0, 0, 50);
        $attackerArmor = $this->clampInt($params['attacker_armor'] ?? 0, 0, 50);
        $attackerHyperspace = $this->clampInt($params['attacker_hyperspace'] ?? 0, 0, 50);
        $attackerClass = $this->parseClassValue($params['attacker_class'] ?? null);

        $defenderWeapon = $this->clampInt($params['defender_weapon'] ?? 0, 0, 50);
        $defenderShield = $this->clampInt($params['defender_shield'] ?? 0, 0, 50);
        $defenderArmor = $this->clampInt($params['defender_armor'] ?? 0, 0, 50);
        $defenderClass = $this->parseClassValue($params['defender_class'] ?? null);
        $defenderIsMoon = (bool)($params['defender_is_moon'] ?? false);

        $defenderMetal = max(0, (int)($params['defender_metal'] ?? 0));
        $defenderCrystal = max(0, (int)($params['defender_crystal'] ?? 0));
        $defenderDeuterium = max(0, (int)($params['defender_deuterium'] ?? 0));

        $rawAttackerUnits = is_array($params['attacker_units'] ?? null) ? $params['attacker_units'] : [];
        $rawDefenderShips = is_array($params['defender_ships'] ?? null) ? $params['defender_ships'] : [];
        $rawDefenderDefenses = is_array($params['defender_defenses'] ?? null) ? $params['defender_defenses'] : [];

        $attackerCollection = new UnitCollection();
        $totalUnits = 0;
        foreach (ObjectService::getShipObjects() as $ship) {
            if (in_array($ship->machine_name, self::NON_ATTACKING_SHIPS, true)) {
                continue;
            }
            $amount = $this->clampInt($rawAttackerUnits[$ship->machine_name] ?? 0, 0, self::MAX_UNITS_PER_TYPE);
            if ($amount > 0) {
                $amount = min($amount, max(0, self::MAX_TOTAL_UNITS - $totalUnits));
                if ($amount > 0) {
                    $attackerCollection->addUnit($ship, $amount);
                    $totalUnits += $amount;
                }
            }
        }

        $defenderShipCollection = new UnitCollection();
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = $this->clampInt($rawDefenderShips[$ship->machine_name] ?? 0, 0, self::MAX_UNITS_PER_TYPE);
            if ($amount > 0) {
                $amount = min($amount, max(0, self::MAX_TOTAL_UNITS - $totalUnits));
                if ($amount > 0) {
                    $defenderShipCollection->addUnit($ship, $amount);
                    $totalUnits += $amount;
                }
            }
        }

        $defenderDefenseCollection = new UnitCollection();
        foreach (ObjectService::getDefenseObjects() as $defense) {
            if (in_array($defense->machine_name, self::EXCLUDED_DEFENSES, true)) {
                continue;
            }
            $amount = $this->clampInt($rawDefenderDefenses[$defense->machine_name] ?? 0, 0, self::MAX_UNITS_PER_TYPE);
            if ($amount > 0) {
                $amount = min($amount, max(0, self::MAX_TOTAL_UNITS - $totalUnits));
                if ($amount > 0) {
                    $defenderDefenseCollection->addUnit($defense, $amount);
                    $totalUnits += $amount;
                }
            }
        }

        $requestedIterations = $this->clampInt($params['iterations'] ?? 3, 1, self::MAX_ITERATIONS);
        $iterations = $totalUnits > self::LARGE_BATTLE_UNIT_THRESHOLD ? 1 : $requestedIterations;

        $attackerPlayer = new SimulatedPlayerService(
            -10,
            'Attacker',
            $attackerWeapon,
            $attackerShield,
            $attackerArmor,
            $attackerHyperspace,
            $attackerClass,
        );
        $defenderPlayer = new SimulatedPlayerService(
            -20,
            'Defender',
            $defenderWeapon,
            $defenderShield,
            $defenderArmor,
            0,
            $defenderClass,
        );

        $defenderResources = new Resources($defenderMetal, $defenderCrystal, $defenderDeuterium, 0);

        $attackerWins = 0;
        $defenderWins = 0;
        $draws = 0;
        $roundsSum = 0;
        $attackerLossM = 0.0;
        $attackerLossC = 0.0;
        $attackerLossD = 0.0;
        $defenderLossM = 0.0;
        $defenderLossC = 0.0;
        $defenderLossD = 0.0;
        $lootM = 0.0;
        $lootC = 0.0;
        $lootD = 0.0;
        $debrisM = 0.0;
        $debrisC = 0.0;
        $debrisD = 0.0;
        $moonChanceSum = 0.0;
        $supremacyRatio = 1;

        /** @var array<string, int> $attackerSurvivorSums */
        $attackerSurvivorSums = [];
        /** @var array<string, int> $defenderSurvivorSums */
        $defenderSurvivorSums = [];
        /** @var list<array<string, int>> $sampleRounds */
        $sampleRounds = [];

        $usePhpEngine = $this->settingsService->battleEngine() === 'php'
            || !file_exists(base_path('storage/rust-libs/libbattle_engine_ffi.so'));

        for ($i = 0; $i < $iterations; $i++) {
            $attackerFleet = new AttackerFleet();
            $attackerFleet->units = clone $attackerCollection;
            $attackerFleet->player = $attackerPlayer;
            $attackerFleet->fleetMissionId = 1;
            $attackerFleet->ownerId = $attackerPlayer->getId();
            $attackerFleet->cargoResources = new Resources(0, 0, 0, 0);
            $attackerFleet->isInitiator = true;
            $attackerFleet->fleetMission = null;

            $simPlanet = new SimulatedPlanetService(
                $this->playerServiceFactory,
                $this->settingsService,
                $defenderPlayer,
                clone $defenderShipCollection,
                clone $defenderDefenseCollection,
                clone $defenderResources,
                $defenderIsMoon,
                $contextPlanet->getPlanetId(),
            );

            $defenders = [DefenderFleet::fromPlanet($simPlanet)];

            $battleEngine = $usePhpEngine
                ? new PhpBattleEngine([$attackerFleet], $simPlanet, $defenders, $this->settingsService)
                : new RustBattleEngine([$attackerFleet], $simPlanet, $defenders, $this->settingsService);

            $result = $battleEngine->simulateBattle();

            $atkLeft = $result->attackerUnitsResult->getAmount();
            $defLeft = $result->defenderUnitsResult->getAmount();

            if ($defLeft === 0 && $atkLeft > 0) {
                $attackerWins++;
            } elseif ($atkLeft === 0 && $defLeft > 0) {
                $defenderWins++;
            } else {
                $draws++;
            }

            $roundsSum += count($result->rounds);
            $attackerLossM += $result->attackerResourceLoss->metal->get();
            $attackerLossC += $result->attackerResourceLoss->crystal->get();
            $attackerLossD += $result->attackerResourceLoss->deuterium->get();

            $defenderLossM += $result->defenderResourceLoss->metal->get();
            $defenderLossC += $result->defenderResourceLoss->crystal->get();
            $defenderLossD += $result->defenderResourceLoss->deuterium->get();

            $lootM += $result->loot->metal->get();
            $lootC += $result->loot->crystal->get();
            $lootD += $result->loot->deuterium->get();

            $debrisM += $result->debris->metal->get();
            $debrisC += $result->debris->crystal->get();
            $debrisD += $result->debris->deuterium->get();

            $moonChanceSum += $result->moonChance;
            $supremacyRatio = $result->tacticalRetreatRatio;

            foreach ($result->attackerUnitsResult->units as $entry) {
                $name = $entry->unitObject->machine_name;
                $attackerSurvivorSums[$name] = ($attackerSurvivorSums[$name] ?? 0) + $entry->amount;
            }
            foreach ($result->defenderUnitsResult->units as $entry) {
                $name = $entry->unitObject->machine_name;
                $defenderSurvivorSums[$name] = ($defenderSurvivorSums[$name] ?? 0) + $entry->amount;
            }

            if ($i === 0) {
                foreach ($result->rounds as $idx => $round) {
                    $sampleRounds[] = [
                        'round' => $idx + 1,
                        'attacker_ships' => $round->attackerShips->getAmount(),
                        'defender_units' => $round->defenderShips->getAmount(),
                        'attacker_shots' => $round->hitsAttacker,
                        'attacker_damage' => $round->fullStrengthAttacker,
                        'defender_absorbed' => $round->absorbedDamageDefender,
                        'defender_shots' => $round->hitsDefender,
                        'defender_damage' => $round->fullStrengthDefender,
                        'attacker_absorbed' => $round->absorbedDamageAttacker,
                    ];
                }
            }
        }

        $avgAttackerLossM = (int)round($attackerLossM / $iterations);
        $avgAttackerLossC = (int)round($attackerLossC / $iterations);
        $avgAttackerLossD = (int)round($attackerLossD / $iterations);
        $avgAttackerLossTotal = $avgAttackerLossM + $avgAttackerLossC + $avgAttackerLossD;

        $avgDefenderLossM = (int)round($defenderLossM / $iterations);
        $avgDefenderLossC = (int)round($defenderLossC / $iterations);
        $avgDefenderLossD = (int)round($defenderLossD / $iterations);
        $avgDefenderLossTotal = $avgDefenderLossM + $avgDefenderLossC + $avgDefenderLossD;

        $avgLootM = (int)round($lootM / $iterations);
        $avgLootC = (int)round($lootC / $iterations);
        $avgLootD = (int)round($lootD / $iterations);
        $avgLootTotal = $avgLootM + $avgLootC + $avgLootD;

        $avgDebrisM = (int)round($debrisM / $iterations);
        $avgDebrisC = (int)round($debrisC / $iterations);
        $avgDebrisD = (int)round($debrisD / $iterations);
        $avgDebrisTotal = $avgDebrisM + $avgDebrisC + $avgDebrisD;

        $recyclerObj = ObjectService::getUnitObjectByMachineName('recycler');
        $recyclerCap = max(1, $recyclerObj->properties->capacity->calculate($attackerPlayer)->totalValue);
        $recyclersNeeded = $avgDebrisTotal > 0 ? (int)ceil($avgDebrisTotal / $recyclerCap) : 0;

        $smallCargoObj = ObjectService::getUnitObjectByMachineName('small_cargo');
        $largeCargoObj = ObjectService::getUnitObjectByMachineName('large_cargo');
        $smallCargoCap = max(1, $smallCargoObj->properties->capacity->calculate($attackerPlayer)->totalValue);
        $largeCargoCap = max(1, $largeCargoObj->properties->capacity->calculate($attackerPlayer)->totalValue);

        $characterClassService = app(CharacterClassService::class);
        $lootPct = $characterClassService->getInactiveLootPercentage($attackerPlayer->getUser());
        $potentialLoot = (int)(
            floor($defenderMetal * $lootPct)
            + floor($defenderCrystal * $lootPct)
            + floor($defenderDeuterium * $lootPct)
        );
        $smallCargosNeeded = $potentialLoot > 0 ? (int)ceil($potentialLoot / $smallCargoCap) : 0;
        $largeCargosNeeded = $potentialLoot > 0 ? (int)ceil($potentialLoot / $largeCargoCap) : 0;

        $attackerBreakdown = [];
        foreach ($attackerCollection->units as $entry) {
            $name = $entry->unitObject->machine_name;
            $avgSurvived = (int)round(($attackerSurvivorSums[$name] ?? 0) / $iterations);
            $attackerBreakdown[] = [
                'machine_name' => $name,
                'title' => $entry->unitObject->title,
                'start' => $entry->amount,
                'survived' => $avgSurvived,
                'lost' => max(0, $entry->amount - $avgSurvived),
            ];
        }

        $defenderStartCombined = new UnitCollection();
        $defenderStartCombined->addCollection($defenderShipCollection);
        $defenderStartCombined->addCollection($defenderDefenseCollection);
        $defenderBreakdown = [];
        foreach ($defenderStartCombined->units as $entry) {
            $name = $entry->unitObject->machine_name;
            $avgSurvived = (int)round(($defenderSurvivorSums[$name] ?? 0) / $iterations);
            $defenderBreakdown[] = [
                'machine_name' => $name,
                'title' => $entry->unitObject->title,
                'start' => $entry->amount,
                'survived' => $avgSurvived,
                'lost' => max(0, $entry->amount - $avgSurvived),
            ];
        }

        $targetGalaxy = $this->clampInt($params['target_galaxy'] ?? 0, 0, $this->settingsService->numberOfGalaxies());
        $targetSystem = $this->clampInt($params['target_system'] ?? 0, 0, 499);
        $targetPosition = $this->clampInt($params['target_position'] ?? 0, 0, 16);
        $targetPlanetType = $defenderIsMoon ? PlanetType::Moon->value : PlanetType::Planet->value;
        $targetCoords = ($targetGalaxy > 0 && $targetSystem > 0 && $targetPosition > 0)
            ? [
                'galaxy' => $targetGalaxy,
                'system' => $targetSystem,
                'position' => $targetPosition,
                'planet_type' => $targetPlanetType,
            ]
            : null;

        $wave1ActualLoot = ($attackerWins > 0 && $avgLootTotal > 0)
            ? [
                'metal' => $avgLootM,
                'crystal' => $avgLootC,
                'deuterium' => $avgLootD,
            ]
            : null;

        $raidWaves = $this->raidWavePlanner->buildPlan(
            $defenderMetal,
            $defenderCrystal,
            $defenderDeuterium,
            (int)round($lootPct * 100),
            (int)$smallCargoCap,
            (int)$largeCargoCap,
            RaidWavePlannerService::MAX_WAVES,
            $targetCoords,
            $wave1ActualLoot
        );

        $recycleDispatchUrl = ($avgDebrisTotal > 0 && $recyclersNeeded > 0 && $targetCoords !== null)
            ? route('fleet.index', [
                'galaxy' => $targetCoords['galaxy'],
                'system' => $targetCoords['system'],
                'position' => $targetCoords['position'],
                'type' => PlanetType::DebrisField->value,
                'mission' => 8,
                'am209' => $recyclersNeeded,
            ])
            : null;

        $launchDispatchUrl = $this->buildLaunchDispatchUrl($attackerCollection, $targetCoords);

        $attackFuel = 0;
        $recyclerFuel = 0;
        $totalFuel = 0;
        $flightDurationSeconds = null;
        $fuelEstimated = false;
        $contextPlayer = $contextPlanet->getPlayer();

        if ($targetCoords !== null && $contextPlayer !== null && $attackerCollection->getAmount() > 0) {
            $targetCoordinate = new Coordinate(
                $targetCoords['galaxy'],
                $targetCoords['system'],
                $targetCoords['position'],
            );
            $fleetMissionService = app()->makeWith(FleetMissionService::class, ['player' => $contextPlayer]);
            $attackFuel = max(0, (int)$fleetMissionService->calculateConsumption(
                $contextPlanet,
                $attackerCollection,
                $targetCoordinate,
                0,
                10.0,
            ));
            $flightDurationSeconds = $fleetMissionService->calculateFleetMissionDuration(
                $contextPlanet,
                $targetCoordinate,
                $attackerCollection,
                null,
                10.0,
            );

            if ($avgDebrisTotal > 0 && $recyclersNeeded > 0) {
                $recyclerCollection = new UnitCollection();
                $recyclerCollection->addUnit($recyclerObj, $recyclersNeeded);
                $recyclerFuel = max(0, (int)$fleetMissionService->calculateConsumption(
                    $contextPlanet,
                    $recyclerCollection,
                    $targetCoordinate,
                    0,
                    10.0,
                ));
            }

            $totalFuel = $attackFuel + $recyclerFuel;
            $fuelEstimated = true;
        }

        /** @var array<string, int> $attackerUnitsSummary */
        $attackerUnitsSummary = [];
        foreach ($attackerCollection->units as $entry) {
            if ($entry->amount > 0) {
                $attackerUnitsSummary[$entry->unitObject->machine_name] = $entry->amount;
            }
        }

        $targetCoordsString = $targetCoords !== null
            ? ($targetCoords['galaxy'] . ':' . $targetCoords['system'] . ':' . $targetCoords['position'])
            : null;

        return [
            'iterations' => $iterations,
            'engine' => $usePhpEngine ? 'php' : 'rust',
            'launch_dispatch_url' => $launchDispatchUrl,
            'outcomes' => [
                'attacker_wins' => $attackerWins,
                'defender_wins' => $defenderWins,
                'draws' => $draws,
                'attacker_win_pct' => (int)round(($attackerWins / $iterations) * 100),
                'defender_win_pct' => (int)round(($defenderWins / $iterations) * 100),
                'draw_pct' => (int)round(($draws / $iterations) * 100),
            ],
            'avg_rounds' => round($roundsSum / $iterations, 1),
            'supremacy_ratio' => $supremacyRatio,
            'attacker_loss' => [
                'metal' => $avgAttackerLossM,
                'crystal' => $avgAttackerLossC,
                'deuterium' => $avgAttackerLossD,
                'total' => $avgAttackerLossTotal,
            ],
            'defender_loss' => [
                'metal' => $avgDefenderLossM,
                'crystal' => $avgDefenderLossC,
                'deuterium' => $avgDefenderLossD,
                'total' => $avgDefenderLossTotal,
            ],
            'loot' => [
                'metal' => $avgLootM,
                'crystal' => $avgLootC,
                'deuterium' => $avgLootD,
                'total' => $avgLootTotal,
                'small_cargos_needed' => $smallCargosNeeded,
                'large_cargos_needed' => $largeCargosNeeded,
            ],
            'debris' => [
                'metal' => $avgDebrisM,
                'crystal' => $avgDebrisC,
                'deuterium' => $avgDebrisD,
                'total' => $avgDebrisTotal,
                'recyclers_needed' => $recyclersNeeded,
                'recycle_dispatch_url' => $recycleDispatchUrl,
            ],
            'fuel' => [
                'estimated' => $fuelEstimated,
                'origin_coords' => $contextPlanet->getPlanetCoordinates()->asString(),
                'target_coords' => $targetCoordsString,
                'attack' => $attackFuel,
                'recycler' => $recyclerFuel,
                'total' => $totalFuel,
                'flight_duration_seconds' => $flightDurationSeconds,
            ],
            'moon_chance' => (int)round($moonChanceSum / $iterations),
            'profit' => [
                'without_debris' => $avgLootTotal - $avgAttackerLossTotal,
                'with_debris' => $avgLootTotal + $avgDebrisTotal - $avgAttackerLossTotal,
                'without_debris_after_fuel' => $avgLootTotal - $avgAttackerLossTotal - $attackFuel,
                'with_debris_after_fuel' => $avgLootTotal + $avgDebrisTotal - $avgAttackerLossTotal - $totalFuel,
            ],
            'input_summary' => [
                'attacker_tech' => [
                    'weapon' => $attackerWeapon,
                    'shield' => $attackerShield,
                    'armor' => $attackerArmor,
                    'hyperspace' => $attackerHyperspace,
                    'class' => $attackerClass,
                ],
                'defender_tech' => [
                    'weapon' => $defenderWeapon,
                    'shield' => $defenderShield,
                    'armor' => $defenderArmor,
                    'class' => $defenderClass,
                    'is_moon' => $defenderIsMoon,
                ],
                'attacker_total_ships' => $attackerCollection->getAmount(),
                'attacker_units' => $attackerUnitsSummary,
                'target_coords' => $targetCoordsString,
            ],
            'raid_waves' => $raidWaves,
            'attacker_breakdown' => $attackerBreakdown,
            'defender_breakdown' => $defenderBreakdown,
            'sample_rounds' => $sampleRounds,
        ];
    }

    /**
     * Build a 1-click Fleet Dispatch URL pre-filled with all configured attacker ships
     * (am{shipId}) and optional target coordinates + Attack mission.
     *
     * @param array{galaxy: int, system: int, position: int, planet_type: int}|null $targetCoords
     */
    public function buildLaunchDispatchUrl(UnitCollection $attackerUnits, array|null $targetCoords = null): string|null
    {
        if ($attackerUnits->getAmount() <= 0) {
            return null;
        }

        $query = [];
        if ($targetCoords !== null) {
            $query['galaxy'] = $targetCoords['galaxy'];
            $query['system'] = $targetCoords['system'];
            $query['position'] = $targetCoords['position'];
            $query['type'] = $targetCoords['planet_type'];
            $query['mission'] = 1;
        }

        foreach ($attackerUnits->units as $entry) {
            if ($entry->amount > 0) {
                $query['am' . $entry->unitObject->id] = $entry->amount;
            }
        }

        return route('fleet.index', $query);
    }

    private function clampInt(mixed $value, int $min, int $max): int
    {
        $int = is_numeric($value) ? (int)$value : 0;

        return max($min, min($max, $int));
    }

    private function parseClassValue(mixed $value): int|null
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $int = (int)$value;

        return CharacterClass::tryFrom($int) !== null ? $int : null;
    }
}
