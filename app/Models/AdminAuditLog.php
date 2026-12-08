<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Audit trail entry for an admin panel write action.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $username
 * @property string $action
 * @property string $method
 * @property string $path
 * @property string|null $ip
 * @property string|null $summary
 * @property Carbon $created_at
 */
#[Fillable([
    'user_id',
    'username',
    'action',
    'method',
    'path',
    'ip',
    'summary',
    'created_at',
])]
#[Table(name: 'admin_audit_logs')]
#[WithoutTimestamps]
class AdminAuditLog extends Model
{
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
