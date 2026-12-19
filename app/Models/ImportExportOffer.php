<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $offer_date
 * @property string $tier
 * @property int $cost_units
 * @property string $reward_type
 * @property array<string, mixed> $reward_payload
 * @property string $status
 * @property int $rerolls
 * @property Carbon|null $purchased_at
 * @property Carbon|null $claimed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'offer_date',
    'tier',
    'cost_units',
    'reward_type',
    'reward_payload',
    'status',
    'rerolls',
    'purchased_at',
    'claimed_at',
])]
#[Table(name: 'import_export_offers')]
class ImportExportOffer extends Model
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_PURCHASED = 'purchased';
    public const STATUS_CLAIMED = 'claimed';

    public const TIER_BRONZE = 'bronze';
    public const TIER_SILVER = 'silver';
    public const TIER_GOLD = 'gold';

    public const REWARD_RESOURCES = 'resources';
    public const REWARD_SHIPS = 'ships';
    public const REWARD_DARK_MATTER = 'dark_matter';

    protected function casts(): array
    {
        return [
            'cost_units' => 'integer',
            'reward_payload' => 'array',
            'rerolls' => 'integer',
            'purchased_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }
}
