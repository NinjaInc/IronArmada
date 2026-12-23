<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use OGame\Enums\CharacterClass;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\CombatSimulatorService;
use OGame\Services\EspionageIntelService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\RaidWavePlannerService;
use OGame\Services\SimulatorFleetPresetService;

class CombatSimulatorController extends OGameController
{
    public function index(
        Request $request,
        PlayerService $player,
        CombatSimulatorService $simulator,
        CharacterClassService $characterClassService,
        EspionageIntelService $intelService,
        RaidWavePlannerService $raidWavePlanner,
        SimulatorFleetPresetService $presetService,
    ): View {
        $this->setBodyId('simulator');

        $currentPlanet = $player->planets->current();
        $planetShips = [];
        foreach ($simulator->getAttackerShipCatalog() as $ship) {
            $amount = $currentPlanet->getObjectAmount($ship['machine_name']);
            if ($amount > 0) {
                $planetShips[$ship['machine_name']] = $amount;
            }
        }

        $attackerClass = $characterClassService->getCharacterClass($player->getUser());

        $prefill = [
            'report_id' => null,
            'target_label' => null,
            'galaxy' => null,
            'system' => null,
            'position' => null,
            'planet_type' => PlanetType::Planet->value,
            'defender_is_moon' => false,
            'defender_weapon' => 0,
            'defender_shield' => 0,
            'defender_armor' => 0,
            'defender_class' => null,
            'defender_metal' => 0,
            'defender_crystal' => 0,
            'defender_deuterium' => 0,
            'defender_ships' => [],
            'defender_defenses' => [],
        ];

        $reportId = (int)$request->query('espionage_report', 0);
        if ($reportId > 0 && $intelService->canAccessEspionageReport($player, $reportId)) {
            $report = EspionageReport::find($reportId);
            if ($report !== null) {
                $targetUser = User::find($report->planet_user_id);
                $targetClass = $targetUser !== null ? $characterClassService->getCharacterClass($targetUser) : null;
                $isMoon = (int)$report->planet_type === PlanetType::Moon->value;

                $prefill['report_id'] = $report->id;
                $prefill['target_label'] = ($targetUser !== null ? $targetUser->username : 'Target')
                    . ' [' . $report->planet_galaxy . ':' . $report->planet_system . ':' . $report->planet_position . ']';
                $prefill['galaxy'] = $report->planet_galaxy;
                $prefill['system'] = $report->planet_system;
                $prefill['position'] = $report->planet_position;
                $prefill['planet_type'] = $report->planet_type;
                $prefill['defender_is_moon'] = $isMoon;
                $prefill['defender_metal'] = (int)($report->resources['metal'] ?? 0);
                $prefill['defender_crystal'] = (int)($report->resources['crystal'] ?? 0);
                $prefill['defender_deuterium'] = (int)($report->resources['deuterium'] ?? 0);
                $prefill['defender_ships'] = is_array($report->ships) ? $report->ships : [];
                $prefill['defender_defenses'] = is_array($report->defense) ? $report->defense : [];
                $prefill['defender_weapon'] = (int)($report->research['weapon_technology'] ?? 0);
                $prefill['defender_shield'] = (int)($report->research['shielding_technology'] ?? 0);
                $prefill['defender_armor'] = (int)($report->research['armor_technology'] ?? 0);
                $prefill['defender_class'] = $targetClass?->value;
            }
        }

        $smallCargoCap = max(
            1,
            (int)ObjectService::getUnitObjectByMachineName('small_cargo')->properties->capacity->calculate($player)->totalValue
        );
        $largeCargoCap = max(
            1,
            (int)ObjectService::getUnitObjectByMachineName('large_cargo')->properties->capacity->calculate($player)->totalValue
        );
        $lootPercentage = (int)round($characterClassService->getInactiveLootPercentage($player->getUser()) * 100);

        $prefillCoords = ($prefill['galaxy'] !== null && $prefill['system'] !== null && $prefill['position'] !== null)
            ? [
                'galaxy' => (int)$prefill['galaxy'],
                'system' => (int)$prefill['system'],
                'position' => (int)$prefill['position'],
                'planet_type' => (int)$prefill['planet_type'],
            ]
            : null;

        $prefillWavePlan = ($prefill['defender_metal'] + $prefill['defender_crystal'] + $prefill['defender_deuterium']) > 0
            ? $raidWavePlanner->buildPlan(
                (int)$prefill['defender_metal'],
                (int)$prefill['defender_crystal'],
                (int)$prefill['defender_deuterium'],
                $lootPercentage,
                $smallCargoCap,
                $largeCargoCap,
                RaidWavePlannerService::MAX_WAVES,
                $prefillCoords
            )
            : null;

        return view('ingame.simulator.index', [
            'attacker_ships_catalog' => $simulator->getAttackerShipCatalog(),
            'defender_ships_catalog' => $simulator->getDefenderShipCatalog(),
            'defender_defenses_catalog' => $simulator->getDefenderDefenseCatalog(),
            'character_classes' => CharacterClass::cases(),
            'attacker_defaults' => [
                'weapon' => $player->getResearchLevel('weapon_technology'),
                'shield' => $player->getResearchLevel('shielding_technology'),
                'armor' => $player->getResearchLevel('armor_technology'),
                'hyperspace' => $player->getResearchLevel('hyperspace_technology'),
                'class' => $attackerClass?->value,
                'planet_ships' => $planetShips,
                'small_cargo_cap' => $smallCargoCap,
                'large_cargo_cap' => $largeCargoCap,
                'loot_percentage' => $lootPercentage,
            ],
            'current_planet_summary' => [
                'name' => $currentPlanet->getPlanetName(),
                'coords' => $currentPlanet->getPlanetCoordinates()->asString(),
                'total_ships' => array_sum($planetShips),
            ],
            'fleet_presets' => $presetService->listForUser($player->getUser()),
            'max_presets' => SimulatorFleetPresetService::MAX_PRESETS,
            'prefill' => $prefill,
            'prefill_wave_plan' => $prefillWavePlan,
        ]);
    }

    public function run(
        Request $request,
        PlayerService $player,
        CombatSimulatorService $simulator,
    ): JsonResponse {
        $attackerUnits = $request->input('attacker_units', []);
        $hasAttackerUnits = false;
        if (is_array($attackerUnits)) {
            foreach ($attackerUnits as $amount) {
                if ((int)$amount > 0) {
                    $hasAttackerUnits = true;
                    break;
                }
            }
        }

        if (!$hasAttackerUnits) {
            return response()->json([
                'status' => 'error',
                'message' => __('t_ingame.simulator.error_no_attacker_ships'),
            ], 422);
        }

        $result = $simulator->simulate($request->all(), $player->planets->current());

        return response()->json([
            'status' => 'success',
            'result' => $result,
        ]);
    }

    public function savePreset(
        Request $request,
        PlayerService $player,
        SimulatorFleetPresetService $presetService,
    ): JsonResponse {
        $name = (string)$request->input('name', '');
        $units = $request->input('units', []);
        $presetId = $request->filled('preset_id') ? (string)$request->input('preset_id') : null;

        try {
            $saved = $presetService->saveForUser(
                $player->getUser(),
                $name,
                is_array($units) ? $units : [],
                $presetId
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => __('t_ingame.simulator.preset_saved', ['name' => $saved['preset']['name']]),
            'preset' => $saved['preset'],
            'presets' => $saved['presets'],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    public function deletePreset(
        string $presetId,
        PlayerService $player,
        SimulatorFleetPresetService $presetService,
    ): JsonResponse {
        try {
            $presets = $presetService->deleteForUser($player->getUser(), $presetId);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => __('t_ingame.simulator.preset_deleted'),
            'presets' => $presets,
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
