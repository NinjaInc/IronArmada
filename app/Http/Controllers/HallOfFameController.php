<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use OGame\Models\BattleReport;
use OGame\Models\User;
use OGame\Services\DiscordCommunityService;
use OGame\Services\ObjectService;
use Throwable;

class HallOfFameController extends OGameController
{
    /**
     * In-game Hall of Fame leaderboard showing the biggest battles of all time or the last 7 days.
     */
    public function index(Request $request, DiscordCommunityService $communityService): View
    {
        $this->setBodyId('halloffame');

        $scope = $request->query('scope') === 'week' ? 'week' : 'all';
        $hofThreshold = $communityService->hofMinLoss();

        $query = BattleReport::query()->orderByDesc('id');
        if ($scope === 'week') {
            $query->where('created_at', '>=', Date::now()->subDays(7));
        }

        // Load recent/notable battle reports and rank by combined resource destruction.
        $reports = $query->limit(500)->get();

        $ranked = [];
        $userIds = [];
        foreach ($reports as $report) {
            $attackerLoss = (int)($report->attacker['resource_loss'] ?? 0);
            $defenderLoss = (int)($report->defender['resource_loss'] ?? 0);
            $totalLoss = $attackerLoss + $defenderLoss;
            if ($totalLoss <= 0) {
                continue;
            }

            $attackerId = (int)($report->attacker['player_id'] ?? 0);
            $defenderId = (int)($report->defender['player_id'] ?? ($report->planet_user_id ?? 0));
            if ($attackerId > 0) {
                $userIds[] = $attackerId;
            }
            if ($defenderId > 0) {
                $userIds[] = $defenderId;
            }

            $loot = (int)($report->loot['metal'] ?? 0)
                + (int)($report->loot['crystal'] ?? 0)
                + (int)($report->loot['deuterium'] ?? 0);
            $debris = (int)($report->debris['metal'] ?? 0)
                + (int)($report->debris['crystal'] ?? 0)
                + (int)($report->debris['deuterium'] ?? 0);

            $ranked[] = [
                'id' => $report->id,
                'attacker_id' => $attackerId,
                'defender_id' => $defenderId,
                'coords' => sprintf('[%d:%d:%d]', $report->planet_galaxy, $report->planet_system, $report->planet_position),
                'galaxy' => $report->planet_galaxy,
                'system' => $report->planet_system,
                'attacker_loss' => $attackerLoss,
                'defender_loss' => $defenderLoss,
                'total_loss' => $totalLoss,
                'loot' => $loot,
                'debris' => $debris,
                'moon_created' => (bool)($report->general['moon_created'] ?? false),
                'is_hof' => $totalLoss >= $hofThreshold,
                'created_at' => $report->created_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        usort($ranked, static fn (array $a, array $b): int => $b['total_loss'] <=> $a['total_loss']);
        $limit = $scope === 'week' ? 10 : 20;
        $topBattles = array_slice($ranked, 0, $limit);

        $usernames = User::whereIn('id', array_unique($userIds))->pluck('username', 'id');
        foreach ($topBattles as &$entry) {
            $entry['attacker_name'] = (string)($usernames[$entry['attacker_id']] ?? __('t_ingame.messages.spy_unknown'));
            $entry['defender_name'] = (string)($usernames[$entry['defender_id']] ?? __('t_ingame.messages.spy_unknown'));
        }
        unset($entry);

        return view('ingame.halloffame.index', [
            'scope' => $scope,
            'battles' => $topBattles,
            'hof_threshold' => $hofThreshold,
        ]);
    }

    /**
     * Read-only detail view for a Hall of Fame battle report.
     */
    public function show(int $battleReportId): View
    {
        $this->setBodyId('halloffame');

        $report = BattleReport::findOrFail($battleReportId);

        return view('ingame.halloffame.show', self::formatBattleSummary($report));
    }

    /**
     * Format a BattleReport into a clean read-only view payload shared between Hall of Fame
     * and signed public shared battle report pages.
     *
     * @return array<string, mixed>
     */
    public static function formatBattleSummary(BattleReport $report): array
    {
        $attackerId = (int)($report->attacker['player_id'] ?? 0);
        $defenderId = (int)($report->defender['player_id'] ?? ($report->planet_user_id ?? 0));

        $users = User::whereIn('id', array_filter([$attackerId, $defenderId]))->pluck('username', 'id');
        $attackerName = (string)($users[$attackerId] ?? __('t_ingame.messages.spy_unknown'));
        $defenderName = (string)($users[$defenderId] ?? __('t_ingame.messages.spy_unknown'));

        $attackerLoss = (int)($report->attacker['resource_loss'] ?? 0);
        $defenderLoss = (int)($report->defender['resource_loss'] ?? 0);

        $formatUnits = static function (mixed $rawUnits): array {
            if (!is_array($rawUnits)) {
                return [];
            }
            $formatted = [];
            foreach ($rawUnits as $machineName => $amount) {
                $qty = (int)$amount;
                if ($qty <= 0) {
                    continue;
                }
                try {
                    $label = ObjectService::getObjectByMachineName((string)$machineName)->title;
                } catch (Throwable) {
                    $label = str_replace('_', ' ', ucfirst((string)$machineName));
                }
                $formatted[] = ['name' => $label, 'amount' => $qty];
            }

            return $formatted;
        };

        $rounds = is_array($report->rounds) ? $report->rounds : [];
        $lastRound = !empty($rounds) ? end($rounds) : null;

        return [
            'report' => $report,
            'attacker_id' => $attackerId,
            'defender_id' => $defenderId,
            'attacker_name' => $attackerName,
            'defender_name' => $defenderName,
            'coords' => sprintf('[%d:%d:%d]', $report->planet_galaxy, $report->planet_system, $report->planet_position),
            'attacker_loss' => $attackerLoss,
            'defender_loss' => $defenderLoss,
            'total_loss' => $attackerLoss + $defenderLoss,
            'attacker_units_start' => $formatUnits($report->attacker['units'] ?? []),
            'defender_units_start' => $formatUnits($report->defender['units'] ?? []),
            'attacker_units_end' => is_array($lastRound) ? $formatUnits($lastRound['attacker_ships'] ?? []) : [],
            'defender_units_end' => is_array($lastRound) ? $formatUnits($lastRound['defender_ships'] ?? []) : [],
            'round_count' => count($rounds),
            'loot_metal' => (int)($report->loot['metal'] ?? 0),
            'loot_crystal' => (int)($report->loot['crystal'] ?? 0),
            'loot_deuterium' => (int)($report->loot['deuterium'] ?? 0),
            'loot_total' => (int)($report->loot['metal'] ?? 0) + (int)($report->loot['crystal'] ?? 0) + (int)($report->loot['deuterium'] ?? 0),
            'debris_metal' => (int)($report->debris['metal'] ?? 0),
            'debris_crystal' => (int)($report->debris['crystal'] ?? 0),
            'debris_deuterium' => (int)($report->debris['deuterium'] ?? 0),
            'debris_total' => (int)($report->debris['metal'] ?? 0) + (int)($report->debris['crystal'] ?? 0) + (int)($report->debris['deuterium'] ?? 0),
            'moon_created' => (bool)($report->general['moon_created'] ?? false),
            'moon_chance' => (int)($report->general['moon_chance'] ?? 0),
            'created_at' => $report->created_at?->format('Y-m-d H:i:s') ?? '',
            'share_url' => URL::signedRoute('reports.shared.battle', ['battleReport' => $report->id]),
        ];
    }
}
