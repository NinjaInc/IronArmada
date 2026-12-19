<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\User;
use OGame\Models\UserAchievement;

/**
 * Defines Iron Armada's Commander Service Medals / Achievements, evaluates unlock progress
 * against live career stats, persists newly earned medals idempotently, and handles
 * one-time Dark Matter medal honorarium claims.
 */
class AchievementService
{
    public const TIER_BRONZE = 'bronze';
    public const TIER_SILVER = 'silver';
    public const TIER_GOLD = 'gold';
    public const TIER_MYTHIC = 'mythic';

    public const CATEGORY_COMBAT = 'combat';
    public const CATEGORY_EMPIRE = 'empire';
    public const CATEGORY_ECONOMY = 'economy';
    public const CATEGORY_COMMAND = 'command';

    /**
     * Full catalog of Commander Service Medals.
     *
     * @var array<string, array{category: string, tier: string, metric: string, target: int, reward_dm: int, badge: string}>
     */
    public const DEFINITIONS = [
        // Combat Medals
        'first_blood' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_BRONZE,
            'metric' => 'attacks_won',
            'target' => 1,
            'reward_dm' => 500,
            'badge' => '⚔',
        ],
        'iron_bastion' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_BRONZE,
            'metric' => 'defenses_won',
            'target' => 1,
            'reward_dm' => 750,
            'badge' => '🛡',
        ],
        'fleet_wrecker' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_SILVER,
            'metric' => 'enemy_destroyed',
            'target' => 1000000,
            'reward_dm' => 1500,
            'badge' => '💥',
        ],
        'galactic_scourge' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_GOLD,
            'metric' => 'enemy_destroyed',
            'target' => 25000000,
            'reward_dm' => 3000,
            'badge' => '☠',
        ],
        'hall_of_fame_legend' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_MYTHIC,
            'metric' => 'hof_count',
            'target' => 1,
            'reward_dm' => 5000,
            'badge' => '★',
        ],
        'lunar_architect' => [
            'category' => self::CATEGORY_COMBAT,
            'tier' => self::TIER_SILVER,
            'metric' => 'moons_created',
            'target' => 1,
            'reward_dm' => 1500,
            'badge' => '☾',
        ],

        // Empire & Exploration Medals
        'colonial_pioneer' => [
            'category' => self::CATEGORY_EMPIRE,
            'tier' => self::TIER_BRONZE,
            'metric' => 'planets_count',
            'target' => 3,
            'reward_dm' => 500,
            'badge' => '◉',
        ],
        'star_empire' => [
            'category' => self::CATEGORY_EMPIRE,
            'tier' => self::TIER_SILVER,
            'metric' => 'planets_count',
            'target' => 7,
            'reward_dm' => 1500,
            'badge' => '✦',
        ],
        'lunar_sovereign' => [
            'category' => self::CATEGORY_EMPIRE,
            'tier' => self::TIER_SILVER,
            'metric' => 'moons_count',
            'target' => 1,
            'reward_dm' => 1000,
            'badge' => '◑',
        ],
        'deep_space_explorer' => [
            'category' => self::CATEGORY_EMPIRE,
            'tier' => self::TIER_BRONZE,
            'metric' => 'astrophysics',
            'target' => 4,
            'reward_dm' => 750,
            'badge' => '☄',
        ],

        // Economy & Trade Medals
        'industrial_titan' => [
            'category' => self::CATEGORY_ECONOMY,
            'tier' => self::TIER_SILVER,
            'metric' => 'economy_points',
            'target' => 50000,
            'reward_dm' => 1500,
            'badge' => '⚙',
        ],
        'corsair_plunder' => [
            'category' => self::CATEGORY_ECONOMY,
            'tier' => self::TIER_SILVER,
            'metric' => 'total_loot_plundered',
            'target' => 5000000,
            'reward_dm' => 1250,
            'badge' => '◆',
        ],
        'salvage_broker' => [
            'category' => self::CATEGORY_ECONOMY,
            'tier' => self::TIER_BRONZE,
            'metric' => 'auctions_won',
            'target' => 1,
            'reward_dm' => 750,
            'badge' => '⚖',
        ],
        'supply_quartermaster' => [
            'category' => self::CATEGORY_ECONOMY,
            'tier' => self::TIER_BRONZE,
            'metric' => 'containers_opened',
            'target' => 3,
            'reward_dm' => 750,
            'badge' => '▣',
        ],

        // Command & Service Medals
        'directive_veteran' => [
            'category' => self::CATEGORY_COMMAND,
            'tier' => self::TIER_SILVER,
            'metric' => 'directives_completed',
            'target' => 10,
            'reward_dm' => 1250,
            'badge' => '◈',
        ],
        'armada_centurion' => [
            'category' => self::CATEGORY_COMMAND,
            'tier' => self::TIER_GOLD,
            'metric' => 'general_points',
            'target' => 250000,
            'reward_dm' => 3000,
            'badge' => '♛',
        ],
    ];

    /**
     * Evaluate all medals against the user's career metrics, persist newly unlocked rows
     * idempotently, and return medal cards plus summary counters.
     *
     * @param array<string, int> $metrics
     * @return array{
     *     medals: list<array<string, mixed>>,
     *     unlocked_count: int,
     *     total_count: int,
     *     unclaimed_count: int,
     *     total_unclaimed_dm: int,
     * }
     */
    public function syncAndGetForUser(User $user, array $metrics): array
    {
        $existing = UserAchievement::where('user_id', $user->id)
            ->get()
            ->keyBy('achievement_key');

        $now = Date::now();
        $toInsert = [];

        foreach (self::DEFINITIONS as $key => $def) {
            if ($existing->has($key)) {
                continue;
            }
            $currentVal = max(0, (int)($metrics[$def['metric']] ?? 0));
            if ($currentVal >= $def['target']) {
                $toInsert[] = [
                    'user_id' => $user->id,
                    'achievement_key' => $key,
                    'unlocked_at' => $now,
                    'reward_claimed_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($toInsert !== []) {
            UserAchievement::insertOrIgnore($toInsert);
            $existing = UserAchievement::where('user_id', $user->id)
                ->get()
                ->keyBy('achievement_key');
        }

        $medals = [];
        $unlockedCount = 0;
        $unclaimedCount = 0;
        $totalUnclaimedDm = 0;

        foreach (self::DEFINITIONS as $key => $def) {
            /** @var UserAchievement|null $row */
            $row = $existing->get($key);
            $currentVal = max(0, (int)($metrics[$def['metric']] ?? 0));
            $target = $def['target'];
            $unlocked = $row !== null;
            $claimed = $row !== null && $row->reward_claimed_at !== null;
            $claimable = $unlocked && !$claimed;

            if ($unlocked) {
                $unlockedCount++;
            }
            if ($claimable) {
                $unclaimedCount++;
                $totalUnclaimedDm += $def['reward_dm'];
            }

            $progressCurrent = $unlocked ? max($target, $currentVal) : min($target, $currentVal);
            $percent = $unlocked ? 100 : (int)min(99, floor(($progressCurrent / max(1, $target)) * 100));

            $medals[] = [
                'key' => $key,
                'category' => $def['category'],
                'tier' => $def['tier'],
                'badge' => $def['badge'],
                'name' => __('t_ingame.medals.' . $key . '_name'),
                'description' => __('t_ingame.medals.' . $key . '_desc'),
                'reward_dm' => $def['reward_dm'],
                'current' => $progressCurrent,
                'target' => $target,
                'percent' => $percent,
                'unlocked' => $unlocked,
                'unlocked_at' => $row?->unlocked_at->format('M j, Y'),
                'claimed' => $claimed,
                'claimable' => $claimable,
            ];
        }

        return [
            'medals' => $medals,
            'unlocked_count' => $unlockedCount,
            'total_count' => count(self::DEFINITIONS),
            'unclaimed_count' => $unclaimedCount,
            'total_unclaimed_dm' => $totalUnclaimedDm,
        ];
    }

    /**
     * Claim the one-time Dark Matter honorarium for a single unlocked service medal.
     *
     * @throws Exception
     */
    public function claimReward(User $user, string $achievementKey): int
    {
        if (!isset(self::DEFINITIONS[$achievementKey])) {
            throw new Exception(__('t_ingame.medals.error_unknown'));
        }

        $rewardDm = self::DEFINITIONS[$achievementKey]['reward_dm'];

        return DB::transaction(function () use ($user, $achievementKey, $rewardDm): int {
            $row = UserAchievement::where('user_id', $user->id)
                ->where('achievement_key', $achievementKey)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new Exception(__('t_ingame.medals.error_not_unlocked'));
            }

            if ($row->reward_claimed_at !== null) {
                throw new Exception(__('t_ingame.medals.error_already_claimed'));
            }

            $row->reward_claimed_at = Date::now();
            $row->save();

            User::where('id', $user->id)->increment('dark_matter', $rewardDm);

            return $rewardDm;
        });
    }

    /**
     * Claim all unlocked, unclaimed service medals for the user in one atomic transaction.
     *
     * @return array{claimed_count: int, total_dm: int}
     * @throws Exception
     */
    public function claimAllRewards(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $rows = UserAchievement::where('user_id', $user->id)
                ->whereNull('reward_claimed_at')
                ->lockForUpdate()
                ->get();

            $claimedCount = 0;
            $totalDm = 0;
            $now = Date::now();

            foreach ($rows as $row) {
                $def = self::DEFINITIONS[$row->achievement_key] ?? null;
                if ($def === null) {
                    continue;
                }
                $row->reward_claimed_at = $now;
                $row->save();
                $claimedCount++;
                $totalDm += $def['reward_dm'];
            }

            if ($claimedCount === 0) {
                throw new Exception(__('t_ingame.medals.error_nothing_to_claim'));
            }

            User::where('id', $user->id)->increment('dark_matter', $totalDm);

            return [
                'claimed_count' => $claimedCount,
                'total_dm' => $totalDm,
            ];
        });
    }
}
