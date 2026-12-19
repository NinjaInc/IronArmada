<?php

namespace OGame\Services;

use OGame\Models\Alliance;
use OGame\Models\Auction;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Highscore;
use OGame\Models\ImportExportOffer;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserDirective;
use OGame\Models\UserTech;

/**
 * Aggregates career combat, economic, and community stats for a Commander's public dossier.
 * Never exposes coordinates, planet contents, or private resources.
 */
class CommanderProfileService
{
    public function __construct(
        private CharacterClassService $characterClassService,
        private DiscordCommunityService $discordCommunityService,
        private AchievementService $achievementService,
    ) {
    }

    /**
     * Build the full read-only dossier array for a commander.
     *
     * @return array<string, mixed>
     */
    public function buildProfile(User $user): array
    {
        $characterClass = $this->characterClassService->getCharacterClass($user);
        $alliance = $user->alliance_id !== null ? Alliance::find($user->alliance_id) : null;
        $allianceClass = $alliance?->getAllianceClass();

        $planetsCount = Planet::where('user_id', $user->id)
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->count();
        $moonsCount = Planet::where('user_id', $user->id)
            ->where('planet_type', PlanetType::Moon->value)
            ->where('destroyed', 0)
            ->count();

        $highscore = Highscore::where('player_id', $user->id)->first();

        // Scan battle reports where this commander was defender or attacker.
        // Uses a bounded recent/notable scan to keep queries fast even on huge universes.
        $reports = BattleReport::where('planet_user_id', $user->id)
            ->orWhere('attacker->player_id', $user->id)
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $battlesFought = 0;
        $attacksWon = 0;
        $defensesWon = 0;
        $draws = 0;
        $totalDestruction = 0;
        $enemyDestroyed = 0;
        $totalLootPlundered = 0;
        $totalDebrisCreated = 0;
        $moonsCreated = 0;
        $hofThreshold = $this->discordCommunityService->hofMinLoss();
        $hofCount = 0;
        $notableBattles = [];

        $otherUserIds = [];
        foreach ($reports as $report) {
            $atkId = (int)($report->attacker['player_id'] ?? 0);
            $defId = (int)$report->planet_user_id;
            if ($atkId > 0 && $atkId !== $user->id) {
                $otherUserIds[$atkId] = true;
            }
            if ($defId > 0 && $defId !== $user->id) {
                $otherUserIds[$defId] = true;
            }
        }
        $usernames = $otherUserIds !== []
            ? User::whereIn('id', array_keys($otherUserIds))->pluck('username', 'id')->all()
            : [];

        foreach ($reports as $report) {
            $atkId = (int)($report->attacker['player_id'] ?? 0);
            $defId = (int)$report->planet_user_id;
            $isAttacker = $atkId === $user->id;
            $isDefender = $defId === $user->id;

            if (!$isAttacker && !$isDefender) {
                continue;
            }

            $battlesFought++;

            $atkLoss = (int)($report->attacker['resource_loss'] ?? 0);
            $defLoss = (int)($report->defender['resource_loss'] ?? 0);
            $combinedLoss = $atkLoss + $defLoss;
            $totalDestruction += $combinedLoss;

            if ($isAttacker) {
                $enemyDestroyed += $defLoss;
            }
            if ($isDefender) {
                $enemyDestroyed += $atkLoss;
            }

            $lootTotal = (int)($report->loot['metal'] ?? 0)
                + (int)($report->loot['crystal'] ?? 0)
                + (int)($report->loot['deuterium'] ?? 0);
            if ($isAttacker) {
                $totalLootPlundered += $lootTotal;
            }

            $debrisTotal = (int)($report->debris['metal'] ?? 0)
                + (int)($report->debris['crystal'] ?? 0)
                + (int)($report->debris['deuterium'] ?? 0);
            $totalDebrisCreated += $debrisTotal;

            if ((bool)($report->general['moon_created'] ?? false)) {
                $moonsCreated++;
            }

            // Outcome heuristic from rounds/loot:
            $rounds = is_array($report->rounds) ? $report->rounds : [];
            $lastRound = $rounds !== [] ? end($rounds) : null;
            $atkRem = is_array($lastRound) && is_array($lastRound['attacker_ships'] ?? null)
                ? array_sum(array_map('intval', $lastRound['attacker_ships']))
                : ($lootTotal > 0 ? 1 : 0);
            $defRem = is_array($lastRound) && is_array($lastRound['defender_ships'] ?? null)
                ? array_sum(array_map('intval', $lastRound['defender_ships']))
                : 0;

            if ($defRem === 0 && ($atkRem > 0 || $lootTotal > 0)) {
                if ($isAttacker) {
                    $attacksWon++;
                }
            } elseif ($atkRem === 0 && $defRem > 0) {
                if ($isDefender) {
                    $defensesWon++;
                }
            } else {
                $draws++;
            }

            $isHof = $combinedLoss >= $hofThreshold;
            if ($isHof) {
                $hofCount++;
            }

            $opponentId = $isAttacker ? $defId : $atkId;
            $opponentName = $opponentId > 0
                ? (string)($usernames[$opponentId] ?? 'Unknown')
                : 'NPC';

            $notableBattles[] = [
                'id' => $report->id,
                'role' => $isAttacker ? 'attacker' : 'defender',
                'opponent_id' => $opponentId,
                'opponent_name' => $opponentName,
                'total_loss' => $combinedLoss,
                'loot_total' => $lootTotal,
                'debris_total' => $debrisTotal,
                'is_hof' => $isHof,
                'date' => $report->created_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        usort($notableBattles, static fn (array $a, array $b): int => $b['total_loss'] <=> $a['total_loss']);
        $topBattles = array_slice($notableBattles, 0, 5);

        $directivesCompleted = UserDirective::where('user_id', $user->id)
            ->where('claimed', true)
            ->count();

        $auctionsWon = Auction::where('winner_user_id', $user->id)
            ->where('status', Auction::STATUS_SETTLED)
            ->count();

        $containersOpened = ImportExportOffer::where('user_id', $user->id)
            ->where('status', ImportExportOffer::STATUS_CLAIMED)
            ->count();

        $astrophysics = (int)(UserTech::where('user_id', $user->id)->value('astrophysics') ?? 0);

        $generalPoints = (int)($highscore->general ?? 0);
        $economyPoints = (int)($highscore->economy ?? 0);

        $achievements = $this->achievementService->syncAndGetForUser($user, [
            'attacks_won' => $attacksWon,
            'defenses_won' => $defensesWon,
            'enemy_destroyed' => $enemyDestroyed,
            'hof_count' => $hofCount,
            'moons_created' => $moonsCreated,
            'planets_count' => $planetsCount,
            'moons_count' => $moonsCount,
            'astrophysics' => $astrophysics,
            'economy_points' => $economyPoints,
            'total_loot_plundered' => $totalLootPlundered,
            'auctions_won' => $auctionsWon,
            'containers_opened' => $containersOpened,
            'directives_completed' => $directivesCompleted,
            'general_points' => $generalPoints,
        ]);

        return [
            'user_id' => $user->id,
            'username' => $user->username,
            'is_bot' => (bool)$user->is_bot,
            'joined_at' => $user->created_at?->format('M j, Y') ?? '—',
            'character_class_name' => $characterClass?->getName(),
            'character_class_machine' => $characterClass?->getMachineName(),
            'alliance' => $alliance !== null ? [
                'id' => $alliance->id,
                'tag' => $alliance->alliance_tag,
                'name' => $alliance->alliance_name,
                'class_name' => $allianceClass?->getName(),
                'class_machine' => $allianceClass?->getMachineName(),
            ] : null,
            'planets_count' => $planetsCount,
            'moons_count' => $moonsCount,
            'highscore' => [
                'general' => $generalPoints,
                'general_rank' => (int)($highscore->general_rank ?? 0),
                'economy' => $economyPoints,
                'economy_rank' => (int)($highscore->economy_rank ?? 0),
                'research' => (int)($highscore->research ?? 0),
                'research_rank' => (int)($highscore->research_rank ?? 0),
                'military' => (int)($highscore->military ?? 0),
                'military_rank' => (int)($highscore->military_rank ?? 0),
            ],
            'combat' => [
                'battles_fought' => $battlesFought,
                'attacks_won' => $attacksWon,
                'defenses_won' => $defensesWon,
                'draws' => $draws,
                'total_destruction' => $totalDestruction,
                'enemy_destroyed' => $enemyDestroyed,
                'total_loot_plundered' => $totalLootPlundered,
                'total_debris_created' => $totalDebrisCreated,
                'moons_created' => $moonsCreated,
                'hof_count' => $hofCount,
            ],
            'activity' => [
                'directives_completed' => $directivesCompleted,
                'auctions_won' => $auctionsWon,
                'containers_opened' => $containersOpened,
            ],
            'achievements' => $achievements,
            'top_battles' => $topBattles,
        ];
    }
}
