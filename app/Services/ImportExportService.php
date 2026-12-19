<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\ImportExportOffer;
use OGame\Models\Resources;
use OGame\Models\User;

/**
 * Business logic for Merchant Import / Export daily mystery supply containers.
 *
 * Resource valuation follows OGame's standard Auction/Import-Export ratios:
 * - 1 Metal = 1.0 unit
 * - 1 Crystal = 1.5 units
 * - 1 Deuterium = 3.0 units
 */
class ImportExportService
{
    public const CRYSTAL_WEIGHT = 1.5;
    public const DEUTERIUM_WEIGHT = 3.0;
    public const MAX_REROLLS = 2;

    /**
     * Dark Matter cost for each re-roll attempt (1st = 500 DM, 2nd = 1,500 DM).
     *
     * @var array<int, int>
     */
    public const REROLL_COSTS = [
        0 => 500,
        1 => 1500,
    ];

    public function __construct(
        private DarkMatterService $darkMatterService,
        private SettingsService $settingsService,
    ) {
    }

    public function getTodayDate(): string
    {
        return Date::now('UTC')->format('Y-m-d');
    }

    /**
     * Retrieve or lazily generate today's container offer for the player.
     */
    public function getTodayOffer(User $user): ImportExportOffer
    {
        $today = $this->getTodayDate();
        $existing = ImportExportOffer::where('user_id', $user->id)
            ->where('offer_date', $today)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        // Deterministic daily tier & cost seeded by user + date so reloading never changes the price.
        $seed = abs(crc32($user->id . ':' . $today . ':iron-armada-ie'));
        $tierRoll = $seed % 100;
        if ($tierRoll < 55) {
            $tier = ImportExportOffer::TIER_BRONZE;
            $costUnits = 15000 + (($seed >> 4) % 16) * 1000; // 15k..30k
        } elseif ($tierRoll < 88) {
            $tier = ImportExportOffer::TIER_SILVER;
            $costUnits = 45000 + (($seed >> 4) % 31) * 1000; // 45k..75k
        } else {
            $tier = ImportExportOffer::TIER_GOLD;
            $costUnits = 100000 + (($seed >> 4) % 61) * 1000; // 100k..160k
        }

        $reward = $this->rollReward($tier);

        return ImportExportOffer::firstOrCreate(
            ['user_id' => $user->id, 'offer_date' => $today],
            [
                'tier' => $tier,
                'cost_units' => $costUnits,
                'reward_type' => $reward['type'],
                'reward_payload' => $reward['payload'],
                'status' => ImportExportOffer::STATUS_AVAILABLE,
                'rerolls' => 0,
            ]
        );
    }

    public function calculateResourceValue(int $metal, int $crystal, int $deuterium): int
    {
        return (int)floor($metal + ($crystal * self::CRYSTAL_WEIGHT) + ($deuterium * self::DEUTERIUM_WEIGHT));
    }

    public function getNextRerollCost(ImportExportOffer $offer): int|null
    {
        return self::REROLL_COSTS[$offer->rerolls] ?? null;
    }

    /**
     * Purchase today's mystery container using Metal / Crystal / Deuterium from the active planet.
     *
     * @throws Exception
     */
    public function purchaseOffer(User $user, PlanetService $planet, int $metal, int $crystal, int $deuterium): ImportExportOffer
    {
        $metal = max(0, $metal);
        $crystal = max(0, $crystal);
        $deuterium = max(0, $deuterium);

        $today = $this->getTodayDate();
        // Ensure today's row exists before locking inside the transaction.
        $this->getTodayOffer($user);

        return DB::transaction(function () use ($user, $planet, $today, $metal, $crystal, $deuterium): ImportExportOffer {
            $offer = ImportExportOffer::where('user_id', $user->id)
                ->where('offer_date', $today)
                ->lockForUpdate()
                ->firstOrFail();

            if ($offer->status !== ImportExportOffer::STATUS_AVAILABLE) {
                throw new Exception(__('t_merchant.ie_already_purchased'));
            }

            $totalValue = $this->calculateResourceValue($metal, $crystal, $deuterium);
            if ($totalValue < $offer->cost_units) {
                throw new Exception(__('t_merchant.ie_insufficient_offer_value'));
            }

            $planet->reloadPlanet();
            $payment = new Resources($metal, $crystal, $deuterium, 0);
            if (!$planet->hasResources($payment)) {
                throw new Exception(__('t_merchant.not_enough_resources'));
            }

            $planet->deductResources($payment);

            $offer->status = ImportExportOffer::STATUS_PURCHASED;
            $offer->purchased_at = Date::now();
            $offer->save();

            return $offer;
        });
    }

    /**
     * Re-roll a purchased (not yet claimed) container for Dark Matter.
     *
     * @throws Exception
     */
    public function rerollOffer(User $user): ImportExportOffer
    {
        $today = $this->getTodayDate();

        return DB::transaction(function () use ($user, $today): ImportExportOffer {
            $offer = ImportExportOffer::where('user_id', $user->id)
                ->where('offer_date', $today)
                ->lockForUpdate()
                ->firstOrFail();

            if ($offer->status !== ImportExportOffer::STATUS_PURCHASED) {
                throw new Exception(__('t_merchant.ie_cannot_reroll'));
            }

            $cost = $this->getNextRerollCost($offer);
            if ($cost === null) {
                throw new Exception(__('t_merchant.ie_max_rerolls'));
            }

            if (!$this->darkMatterService->canAfford($user, $cost)) {
                throw new Exception(__('t_merchant.not_enough_dark_matter'));
            }

            $this->darkMatterService->debit(
                $user,
                $cost,
                DarkMatterTransactionType::MERCHANT->value,
                'Import/Export container re-roll (' . $offer->tier . ')'
            );

            $newReward = $this->rollReward($offer->tier, $offer->reward_type);
            $offer->reward_type = $newReward['type'];
            $offer->reward_payload = $newReward['payload'];
            $offer->rerolls = $offer->rerolls + 1;
            $offer->save();

            return $offer;
        });
    }

    /**
     * Claim and deliver the revealed container reward to the active planet (or DM balance).
     *
     * @throws Exception
     */
    public function claimOffer(User $user, PlanetService $planet): ImportExportOffer
    {
        $today = $this->getTodayDate();

        return DB::transaction(function () use ($user, $planet, $today): ImportExportOffer {
            $offer = ImportExportOffer::where('user_id', $user->id)
                ->where('offer_date', $today)
                ->lockForUpdate()
                ->firstOrFail();

            if ($offer->status !== ImportExportOffer::STATUS_PURCHASED) {
                throw new Exception(__('t_merchant.ie_nothing_to_claim'));
            }

            $payload = $offer->reward_payload;

            if ($offer->reward_type === ImportExportOffer::REWARD_RESOURCES) {
                $planet->reloadPlanet();
                $planet->addResources(new Resources(
                    (int)($payload['metal'] ?? 0),
                    (int)($payload['crystal'] ?? 0),
                    (int)($payload['deuterium'] ?? 0),
                    0
                ));
            } elseif ($offer->reward_type === ImportExportOffer::REWARD_SHIPS) {
                $planet->reloadPlanet();
                $shipName = (string)($payload['ship_machine_name'] ?? 'small_cargo');
                $amount = max(1, (int)($payload['amount'] ?? 1));
                $planet->addUnit($shipName, $amount);
            } elseif ($offer->reward_type === ImportExportOffer::REWARD_DARK_MATTER) {
                $dmAmount = max(1, (int)($payload['dark_matter'] ?? 2500));
                $this->darkMatterService->credit(
                    $user,
                    $dmAmount,
                    DarkMatterTransactionType::MERCHANT->value,
                    'Import/Export mystery container (' . $offer->tier . ')'
                );
            }

            $offer->status = ImportExportOffer::STATUS_CLAIMED;
            $offer->claimed_at = Date::now();
            $offer->save();

            return $offer;
        });
    }

    /**
     * Format a human-readable reward summary for the UI.
     */
    public function describeReward(ImportExportOffer $offer): string
    {
        $payload = $offer->reward_payload;

        if ($offer->reward_type === ImportExportOffer::REWARD_RESOURCES) {
            $parts = [];
            if (!empty($payload['metal'])) {
                $parts[] = number_format((int)$payload['metal']) . ' ' . __('t_merchant.metal');
            }
            if (!empty($payload['crystal'])) {
                $parts[] = number_format((int)$payload['crystal']) . ' ' . __('t_merchant.crystal');
            }
            if (!empty($payload['deuterium'])) {
                $parts[] = number_format((int)$payload['deuterium']) . ' ' . __('t_merchant.deuterium');
            }

            return implode(' / ', $parts);
        }

        if ($offer->reward_type === ImportExportOffer::REWARD_SHIPS) {
            $shipName = (string)($payload['ship_machine_name'] ?? 'small_cargo');
            $amount = (int)($payload['amount'] ?? 1);
            $ship = ObjectService::getShipObjectByMachineName($shipName);

            return number_format($amount) . 'x ' . $ship->title;
        }

        return number_format((int)($payload['dark_matter'] ?? 0)) . ' ' . __('t_merchant.dark_matter');
    }

    /**
     * Roll a tier-appropriate reward. When re-rolling, prefers a different reward category when possible.
     *
     * @return array{type: string, payload: array<string, int|string>}
     */
    private function rollReward(string $tier, string|null $previousType = null): array
    {
        $econSpeed = max(1, $this->settingsService->economySpeed());
        $types = [
            ImportExportOffer::REWARD_RESOURCES,
            ImportExportOffer::REWARD_SHIPS,
            ImportExportOffer::REWARD_DARK_MATTER,
        ];

        if ($previousType !== null) {
            $alternatives = array_values(array_filter($types, static fn (string $t): bool => $t !== $previousType));
            $type = $alternatives !== []
                ? $alternatives[random_int(0, count($alternatives) - 1)]
                : ImportExportOffer::REWARD_RESOURCES;
        } else {
            $roll = random_int(1, 100);
            if ($roll <= 45) {
                $type = ImportExportOffer::REWARD_RESOURCES;
            } elseif ($roll <= 80) {
                $type = ImportExportOffer::REWARD_SHIPS;
            } else {
                $type = ImportExportOffer::REWARD_DARK_MATTER;
            }
        }

        if ($type === ImportExportOffer::REWARD_DARK_MATTER) {
            $dm = match ($tier) {
                ImportExportOffer::TIER_GOLD => random_int(12, 18) * 1000,
                ImportExportOffer::TIER_SILVER => random_int(5, 8) * 1000,
                default => random_int(2, 4) * 1000,
            };

            return [
                'type' => ImportExportOffer::REWARD_DARK_MATTER,
                'payload' => ['dark_matter' => $dm],
            ];
        }

        if ($type === ImportExportOffer::REWARD_SHIPS) {
            $shipPool = match ($tier) {
                ImportExportOffer::TIER_GOLD => [
                    ['battle_ship', random_int(4, 8)],
                    ['battlecruiser', random_int(3, 6)],
                    ['pathfinder', random_int(6, 12)],
                    ['recycler', random_int(10, 18)],
                ],
                ImportExportOffer::TIER_SILVER => [
                    ['cruiser', random_int(4, 8)],
                    ['large_cargo', random_int(6, 12)],
                    ['heavy_fighter', random_int(8, 16)],
                    ['recycler', random_int(4, 8)],
                ],
                default => [
                    ['small_cargo', random_int(8, 16)],
                    ['light_fighter', random_int(10, 20)],
                    ['large_cargo', random_int(3, 6)],
                    ['espionage_probe', random_int(25, 50)],
                ],
            };
            $picked = $shipPool[random_int(0, count($shipPool) - 1)];

            return [
                'type' => ImportExportOffer::REWARD_SHIPS,
                'payload' => [
                    'ship_machine_name' => $picked[0],
                    'amount' => $picked[1],
                ],
            ];
        }

        // Resource Cache scaled by tier & economy speed.
        $baseScale = match ($tier) {
            ImportExportOffer::TIER_GOLD => 75000 * min(5, $econSpeed),
            ImportExportOffer::TIER_SILVER => 35000 * min(5, $econSpeed),
            default => 15000 * min(5, $econSpeed),
        };

        $metal = (int)round($baseScale * (random_int(9, 13) / 10));
        $crystal = (int)round($baseScale * 0.6 * (random_int(9, 13) / 10));
        $deuterium = (int)round($baseScale * 0.25 * (random_int(9, 13) / 10));

        return [
            'type' => ImportExportOffer::REWARD_RESOURCES,
            'payload' => [
                'metal' => $metal,
                'crystal' => $crystal,
                'deuterium' => $deuterium,
            ],
        ];
    }
}
