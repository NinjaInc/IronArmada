<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $attacker_alliance_id
 * @property int $defender_alliance_id
 * @property int|null $declared_by_user_id
 * @property string|null $reason
 * @property string $status
 * @property int $attacker_destruction
 * @property int $defender_destruction
 * @property int $attacker_loot
 * @property int $defender_loot
 * @property int $battles_count
 * @property int|null $peace_proposed_by_alliance_id
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 * @property int|null $winner_alliance_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Alliance $attackerAlliance
 * @property-read Alliance $defenderAlliance
 * @property-read Alliance|null $winnerAlliance
 */
#[Fillable([
    'attacker_alliance_id',
    'defender_alliance_id',
    'declared_by_user_id',
    'reason',
    'status',
    'attacker_destruction',
    'defender_destruction',
    'attacker_loot',
    'defender_loot',
    'battles_count',
    'peace_proposed_by_alliance_id',
    'started_at',
    'ended_at',
    'end_reason',
    'winner_alliance_id',
])]
#[Table(name: 'alliance_wars')]
class AllianceWar extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ENDED = 'ended';

    public const END_MUTUAL_PEACE = 'mutual_peace';
    public const END_SURRENDER = 'surrender';

    protected function casts(): array
    {
        return [
            'attacker_alliance_id' => 'integer',
            'defender_alliance_id' => 'integer',
            'declared_by_user_id' => 'integer',
            'attacker_destruction' => 'integer',
            'defender_destruction' => 'integer',
            'attacker_loot' => 'integer',
            'defender_loot' => 'integer',
            'battles_count' => 'integer',
            'peace_proposed_by_alliance_id' => 'integer',
            'winner_alliance_id' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function attackerAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'attacker_alliance_id');
    }

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function defenderAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'defender_alliance_id');
    }

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function winnerAlliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'winner_alliance_id');
    }
}
