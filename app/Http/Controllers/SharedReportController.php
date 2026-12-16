<?php

namespace OGame\Http\Controllers;

use Illuminate\View\View;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\User;
use OGame\Services\ObjectService;
use Throwable;

/**
 * Read-only signed share pages for Combat Reports and Espionage Reports.
 * Protected by Laravel's 'signed' middleware so reports are only accessible via an explicit share link.
 */
class SharedReportController extends Controller
{
    public function battle(BattleReport $battleReport): View
    {
        return view('shared.battle_report', HallOfFameController::formatBattleSummary($battleReport));
    }

    public function espionage(EspionageReport $espionageReport): View
    {
        $targetName = (string)(User::where('id', $espionageReport->planet_user_id)->value('username')
            ?? ($espionageReport->player_info['player_name'] ?? __('t_ingame.messages.spy_unknown')));

        $formatSection = static function (mixed $raw): array|null {
            if (!is_array($raw)) {
                return null;
            }
            $items = [];
            foreach ($raw as $machineName => $amount) {
                $qty = (int)$amount;
                if ($qty <= 0) {
                    continue;
                }
                try {
                    $label = ObjectService::getObjectByMachineName((string)$machineName)->title;
                } catch (Throwable) {
                    $label = str_replace('_', ' ', ucfirst((string)$machineName));
                }
                $items[] = ['name' => $label, 'amount' => $qty];
            }

            return $items;
        };

        $metal = (int)($espionageReport->resources['metal'] ?? 0);
        $crystal = (int)($espionageReport->resources['crystal'] ?? 0);
        $deuterium = (int)($espionageReport->resources['deuterium'] ?? 0);
        $energy = (int)($espionageReport->resources['energy'] ?? 0);

        return view('shared.espionage_report', [
            'report' => $espionageReport,
            'target_name' => $targetName,
            'coords' => sprintf('[%d:%d:%d]', $espionageReport->planet_galaxy, $espionageReport->planet_system, $espionageReport->planet_position),
            'metal' => $metal,
            'crystal' => $crystal,
            'deuterium' => $deuterium,
            'energy' => $energy,
            'resources_total' => $metal + $crystal + $deuterium,
            'debris_metal' => (int)($espionageReport->debris['metal'] ?? 0),
            'debris_crystal' => (int)($espionageReport->debris['crystal'] ?? 0),
            'debris_deuterium' => (int)($espionageReport->debris['deuterium'] ?? 0),
            'ships' => $formatSection($espionageReport->ships),
            'defense' => $formatSection($espionageReport->defense),
            'buildings' => $formatSection($espionageReport->buildings),
            'research' => $formatSection($espionageReport->research),
            'counter_espionage_chance' => (int)($espionageReport->counter_espionage_chance ?? 0),
            'created_at' => $espionageReport->created_at?->format('Y-m-d H:i:s') ?? '',
        ]);
    }
}
