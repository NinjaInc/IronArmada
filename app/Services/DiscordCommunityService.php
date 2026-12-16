<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use OGame\Models\Auction;
use OGame\Models\BattleReport;
use OGame\Models\Highscore;
use OGame\Models\User;
use Throwable;

/**
 * Community Discord announcements:
 *  - Live Hall of Fame battle posts when a battle involving a human player exceeds the loss threshold.
 *  - Weekly leaderboard, biggest battles, and salvage auction digest.
 */
class DiscordCommunityService
{
    public const HOF_ENABLED_KEY = 'discord_hof_enabled';
    public const HOF_MIN_LOSS_KEY = 'discord_hof_min_loss';
    public const WEEKLY_DIGEST_ENABLED_KEY = 'discord_weekly_digest_enabled';

    public const DEFAULT_HOF_MIN_LOSS = 500000;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly DiscordNotifier $discord,
    ) {
    }

    public function hofEnabled(): bool
    {
        return $this->settings->get(self::HOF_ENABLED_KEY, 1) === '1';
    }

    public function hofMinLoss(): int
    {
        return max(1, (int)$this->settings->get(self::HOF_MIN_LOSS_KEY, self::DEFAULT_HOF_MIN_LOSS));
    }

    public function weeklyDigestEnabled(): bool
    {
        return $this->settings->get(self::WEEKLY_DIGEST_ENABLED_KEY, 1) === '1';
    }

    /**
     * Announce a battle in Discord if it involves a human player and exceeds the Hall of Fame
     * combined resource loss threshold. Never throws.
     */
    public function announceBattleIfHallOfFame(
        BattleReport $report,
        string $attackerName,
        string $defenderName,
        bool $involvesHuman,
    ): bool {
        try {
            if (!$involvesHuman || !$this->discord->enabled() || !$this->hofEnabled()) {
                return false;
            }

            $attackerLoss = (int)($report->attacker['resource_loss'] ?? 0);
            $defenderLoss = (int)($report->defender['resource_loss'] ?? 0);
            $totalLoss = $attackerLoss + $defenderLoss;

            if ($totalLoss < $this->hofMinLoss()) {
                return false;
            }

            $lootMetal = (int)($report->loot['metal'] ?? 0);
            $lootCrystal = (int)($report->loot['crystal'] ?? 0);
            $lootDeut = (int)($report->loot['deuterium'] ?? 0);
            $totalLoot = $lootMetal + $lootCrystal + $lootDeut;

            $debrisMetal = (int)($report->debris['metal'] ?? 0);
            $debrisCrystal = (int)($report->debris['crystal'] ?? 0);
            $debrisDeut = (int)($report->debris['deuterium'] ?? 0);
            $totalDebris = $debrisMetal + $debrisCrystal + $debrisDeut;

            $coords = sprintf('[%d:%d:%d]', $report->planet_galaxy, $report->planet_system, $report->planet_position);
            $moonCreated = (bool)($report->general['moon_created'] ?? false);

            $lines = [
                ':trophy: **Hall of Fame Battle** at ' . $coords,
                '**' . $attackerName . '** vs **' . $defenderName . '**',
                'Total destruction: **' . number_format($totalLoss) . '** resources (Attacker lost ' . number_format($attackerLoss) . ' | Defender lost ' . number_format($defenderLoss) . ')',
            ];

            if ($totalLoot > 0) {
                $lines[] = 'Loot plundered: **' . number_format($totalLoot) . '** (' . number_format($lootMetal) . ' M / ' . number_format($lootCrystal) . ' C / ' . number_format($lootDeut) . ' D)';
            }
            if ($totalDebris > 0) {
                $lines[] = 'Debris field: **' . number_format($totalDebris) . '** (' . number_format($debrisMetal) . ' M / ' . number_format($debrisCrystal) . ' C' . ($debrisDeut > 0 ? ' / ' . number_format($debrisDeut) . ' D' : '') . ')';
            }
            if ($moonCreated) {
                $lines[] = ':full_moon: A new moon formed from the wreckage!';
            }
            if ($report->id > 0) {
                $lines[] = 'Report: ' . URL::signedRoute('reports.shared.battle', ['battleReport' => $report->id]);
            }

            $this->discord->send(implode("\n", $lines));

            return true;
        } catch (Throwable $e) {
            Log::info('Hall of Fame Discord announcement failed: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Build and send the weekly leaderboard, Hall of Fame battles, and Salvage Auction recap.
     */
    public function sendWeeklyDigest(bool $force = false): bool
    {
        if (!$this->discord->enabled()) {
            return false;
        }
        if (!$force && !$this->weeklyDigestEnabled()) {
            return false;
        }

        $message = $this->buildWeeklyDigestMessage();
        if ($message === '') {
            return false;
        }

        $this->discord->send($message);

        return true;
    }

    /**
     * Format the weekly universe digest text for Discord.
     */
    public function buildWeeklyDigestMessage(): string
    {
        $sections = [':newspaper: **Iron Armada — Weekly Universe Digest**'];

        // 1. Top 5 Overall Highscores
        $topGeneral = Highscore::validRanks()
            ->with('player')
            ->orderBy('general_rank')
            ->limit(5)
            ->get();

        if ($topGeneral->isNotEmpty()) {
            $lines = ['**Top Commanders (Points)**'];
            foreach ($topGeneral as $row) {
                $name = $row->player->username ?? ('Commander #' . $row->player_id);
                $lines[] = sprintf('#%d **%s** — %s pts', $row->general_rank, $name, number_format((int)$row->general));
            }
            $sections[] = implode("\n", $lines);
        }

        // 2. Top 3 Military Highscores
        $topMilitary = Highscore::validRanks()
            ->with('player')
            ->where('military', '>', 0)
            ->orderBy('military_rank')
            ->limit(3)
            ->get();

        if ($topMilitary->isNotEmpty()) {
            $lines = ['**Top Fleet Powers (Military)**'];
            foreach ($topMilitary as $row) {
                $name = $row->player->username ?? ('Commander #' . $row->player_id);
                $lines[] = sprintf('#%d **%s** — %s military pts', $row->military_rank, $name, number_format((int)$row->military));
            }
            $sections[] = implode("\n", $lines);
        }

        // 3. Biggest battles of the last 7 days
        $since = Date::now()->subDays(7);
        $recentBattles = BattleReport::where('created_at', '>=', $since)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $rankedBattles = [];
        foreach ($recentBattles as $battle) {
            $loss = (int)($battle->attacker['resource_loss'] ?? 0) + (int)($battle->defender['resource_loss'] ?? 0);
            if ($loss <= 0) {
                continue;
            }
            $rankedBattles[] = [
                'report' => $battle,
                'loss' => $loss,
                'attacker_id' => (int)($battle->attacker['player_id'] ?? 0),
                'defender_id' => (int)($battle->defender['player_id'] ?? ($battle->planet_user_id ?? 0)),
            ];
        }

        usort($rankedBattles, fn (array $a, array $b): int => $b['loss'] <=> $a['loss']);
        $topBattles = array_slice($rankedBattles, 0, 3);

        if (!empty($topBattles)) {
            $userIds = [];
            foreach ($topBattles as $entry) {
                if ($entry['attacker_id'] > 0) {
                    $userIds[] = $entry['attacker_id'];
                }
                if ($entry['defender_id'] > 0) {
                    $userIds[] = $entry['defender_id'];
                }
            }
            $usernames = User::whereIn('id', array_unique($userIds))->pluck('username', 'id');

            $lines = ['**Biggest Battles of the Week**'];
            foreach ($topBattles as $idx => $entry) {
                /** @var BattleReport $rep */
                $rep = $entry['report'];
                $atk = (string)($usernames[$entry['attacker_id']] ?? 'Unknown');
                $def = (string)($usernames[$entry['defender_id']] ?? 'Unknown');
                $coords = sprintf('[%d:%d:%d]', $rep->planet_galaxy, $rep->planet_system, $rep->planet_position);
                $lines[] = sprintf(
                    '%d. **%s** vs **%s** at %s — %s total loss',
                    $idx + 1,
                    $atk,
                    $def,
                    $coords,
                    number_format($entry['loss'])
                );
            }
            $sections[] = implode("\n", $lines);
        }

        // 4. Salvage Auction recap (last 7 days)
        $sinceTs = (int)$since->timestamp;
        $settledAuctions = Auction::where('status', Auction::STATUS_SETTLED)
            ->where('settled_at', '>=', $sinceTs)
            ->orderByDesc('final_price')
            ->get();

        if ($settledAuctions->isNotEmpty()) {
            $topAuction = $settledAuctions->first();
            $winnerName = 'Unknown';
            if ($topAuction->winner_user_id !== null) {
                $winnerName = (string)(User::where('id', $topAuction->winner_user_id)->value('username') ?? 'Unknown');
            }
            $topPrice = (int)($topAuction->final_price ?? 0);
            $sections[] = sprintf(
                "**Salvage Auctions**\n%d lots sold this week — top winning bid: **%s DM** by **%s**",
                $settledAuctions->count(),
                number_format($topPrice),
                $winnerName
            );
        }

        return implode("\n\n", $sections);
    }
}
