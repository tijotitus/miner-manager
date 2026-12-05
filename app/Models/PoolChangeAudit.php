<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of a pool URL change.
 *
 * The model refuses updates and deletes so application code cannot rewrite
 * history by accident. In production I would also REVOKE UPDATE/DELETE on this
 * table from the app's DB user and ship the rows to an external log store.
 */
class PoolChangeAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'miner_id',
        'old_pool_url',
        'new_pool_url',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit records are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit records are immutable.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function miner(): BelongsTo
    {
        return $this->belongsTo(Miner::class);
    }
}
