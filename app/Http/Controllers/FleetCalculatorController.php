<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetCalculatorService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class FleetCalculatorController extends OGameController
{
    public function index(
        Request $request,
        PlayerService $player,
        FleetCalculatorService $calculatorService,
        SettingsService $settingsService,
    ): View {
        $this->setBodyId('fleet1');

        $context = $calculatorService->getContext($player);
        $consolidation = $calculatorService->buildEmpireConsolidationPlan(
            $player,
            $player->planets->current(),
            0,
        );

        $initialTab = (string)$request->query('tab', 'flight');
        if (!in_array($initialTab, ['flight', 'transport', 'consolidate'], true)) {
            $initialTab = 'flight';
        }

        $maxGalaxies = max(1, $settingsService->numberOfGalaxies());
        $defaultPlanet = $context['planets'][0] ?? ['galaxy' => 1, 'system' => 1, 'position' => 1];

        $hasTargetPrefill = $request->query->has('galaxy')
            || $request->query->has('system')
            || $request->query->has('position');

        $prefillGalaxy = max(1, min($maxGalaxies, (int)$request->query('galaxy', (string)$defaultPlanet['galaxy'])));
        $prefillSystem = max(1, min(UniverseConstants::MAX_SYSTEM_COUNT, (int)$request->query('system', (string)$defaultPlanet['system'])));
        $defaultPosition = min(15, (int)$defaultPlanet['position'] + 1);
        $prefillPosition = max(1, min(16, (int)$request->query('position', (string)$defaultPosition)));

        $rawType = (int)$request->query('type', '1');
        $prefillType = in_array($rawType, [1, 2, 3], true) ? $rawType : 1;

        $rawMission = (int)$request->query('mission', '3');
        $allowedMissions = [1, 3, 4, 5, 6, 7, 8, 9, 15];
        $prefillMission = in_array($rawMission, $allowedMissions, true) ? $rawMission : 3;

        $prefill = [
            'has_target' => $hasTargetPrefill,
            'galaxy' => $prefillGalaxy,
            'system' => $prefillSystem,
            'position' => $prefillPosition,
            'type' => $prefillType,
            'mission' => $prefillMission,
        ];

        return view('ingame.fleet.calculator', [
            'context' => $context,
            'consolidation' => $consolidation,
            'initialTab' => $initialTab,
            'prefill' => $prefill,
        ]);
    }

    public function calculateFlight(
        Request $request,
        PlayerService $player,
        FleetCalculatorService $calculatorService,
        SettingsService $settingsService,
    ): JsonResponse {
        try {
            $originPlanet = $this->resolveOwnedPlanet($player, (int)$request->input('origin_planet_id'));
            $target = $this->parseCoordinate($request, $settingsService);
            $targetType = (int)$request->input('target_type', 1);
            $missionType = (int)$request->input('mission_type', 1);
            $holdingHours = (int)$request->input('holding_hours', 0);

            $rawShips = $request->input('ships', []);
            $shipCounts = [];
            if (is_array($rawShips)) {
                foreach ($rawShips as $machineName => $amount) {
                    $shipCounts[(string)$machineName] = max(0, (int)$amount);
                }
            }

            $result = $calculatorService->calculateFlight(
                $player,
                $originPlanet,
                $target,
                $targetType,
                $missionType,
                $shipCounts,
                $holdingHours,
            );

            return response()->json([
                'status' => 'success',
                'result' => $result,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function calculateTransport(
        Request $request,
        PlayerService $player,
        FleetCalculatorService $calculatorService,
        SettingsService $settingsService,
    ): JsonResponse {
        try {
            $originPlanet = $this->resolveOwnedPlanet($player, (int)$request->input('origin_planet_id'));
            $target = $this->parseCoordinate($request, $settingsService);
            $targetType = (int)$request->input('target_type', 1);
            $missionType = (int)$request->input('mission_type', 3);
            $speedPercent = (int)$request->input('speed_percent', 100);

            $metal = max(0, (int)$request->input('metal', 0));
            $crystal = max(0, (int)$request->input('crystal', 0));
            $deuterium = max(0, (int)$request->input('deuterium', 0));

            $result = $calculatorService->calculateTransportPlan(
                $player,
                $originPlanet,
                $target,
                $targetType,
                $missionType,
                $metal,
                $crystal,
                $deuterium,
                $speedPercent,
            );

            return response()->json([
                'status' => 'success',
                'result' => $result,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function consolidate(
        Request $request,
        PlayerService $player,
        FleetCalculatorService $calculatorService,
    ): JsonResponse {
        try {
            $destinationPlanet = $this->resolveOwnedPlanet($player, (int)$request->input('destination_planet_id'));
            $reserveDeuterium = max(0, (int)$request->input('reserve_deuterium', 0));

            $result = $calculatorService->buildEmpireConsolidationPlan(
                $player,
                $destinationPlanet,
                $reserveDeuterium,
            );

            return response()->json([
                'status' => 'success',
                'result' => $result,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function resolveOwnedPlanet(PlayerService $player, int $planetId): PlanetService
    {
        if ($planetId > 0) {
            foreach ($player->planets->all() as $planet) {
                if ($planet->getPlanetId() === $planetId) {
                    return $planet;
                }
            }
        }

        return $player->planets->current();
    }

    private function parseCoordinate(Request $request, SettingsService $settingsService): Coordinate
    {
        $maxGalaxy = max(1, $settingsService->numberOfGalaxies());
        $galaxy = max(1, min($maxGalaxy, (int)$request->input('galaxy', 1)));
        $system = max(1, min(UniverseConstants::MAX_SYSTEM_COUNT, (int)$request->input('system', 1)));
        $position = max(1, min(16, (int)$request->input('position', 1)));

        return new Coordinate($galaxy, $system, $position);
    }
}
