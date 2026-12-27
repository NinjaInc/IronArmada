<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Opt-in espionage report shared by an alliance member into the Alliance Intel Board.
 *
 * @property int $id
 * @property int $alliance_id
 * @property int $espionage_report_id
 * @property int $shared_by_user_id
 * @property string|null $note
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Alliance $alliance
 * @property-read EspionageReport $espionageReport
 * @property-read User $sharedBy
 * @method static Builder<static>|AllianceSharedIntel newModelQuery()
 * @method static Builder<static>|AllianceSharedIntel newQuery()
 * @method static Builder<static>|AllianceSharedIntel query()
 * @mixin \Eloquent
 */
#[Fillable([
    'alliance_id',
    'espionage_report_id',
    'shared_by_user_id',
    'note',
    'expires_at',
])]
#[Table(name: 'alliance_shared_intels')]
class AllianceSharedIntel extends Model
{
    public const DEFAULT_TTL_HOURS = 48;

    /** @var array<int, int> */
    public const ALLOWED_TTL_HOURS = [24, 48, 72, 168];

    /** @var array<int, int> */
    public const ALLOWED_EXTEND_HOURS = [24, 48];

    public const MAX_TTL_HOURS = 168;

    public const MAX_NOTE_LENGTH = 160;

    /**
     * @return BelongsTo<Alliance, $this>
     */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_id');
    }

    /**
     * @return BelongsTo<EspionageReport, $this>
     */
    public function espionageReport(): BelongsTo
    {
        return $this->belongsTo(EspionageReport::class, 'espionage_report_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sharedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }
}
