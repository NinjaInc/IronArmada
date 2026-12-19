<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $pair_key
 * @property int $initiator_alliance_id
 * @property int $target_alliance_id
 * @property string $type
 * @property string $status
 * @property string|null $note
 * @property int|null $declared_by_user_id
 * @property Carbon|null $started_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Alliance $initiator
 * @property-read Alliance $target
 */
#[Fillable([
    'pair_key',
    'initiator_alliance_id',
    'target_alliance_id',
    'type',
    'status',
    'note',
    'declared_by_user_id',
    'started_at',
])]
#[Table(name: 'alliance_relations')]
class AllianceRelation extends Model
{
    public const TYPE_ALLIED = 'allied';
    public const TYPE_NAP = 'nap';
    public const TYPE_WAR = 'war';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';

    public static function pairKey(int $allianceAId, int $allianceBId): string
    {
        return min($allianceAId, $allianceBId) . ':' . max($allianceAId, $allianceBId);
    }

    protected function casts(): array
    {
        return [
            'initiator_alliance_id' => 'integer',
            'target_alliance_id' => 'integer',
            'declared_by_user_id' => 'integer',
            'started_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'initiator_alliance_id');
    }

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'target_alliance_id');
    }
}
