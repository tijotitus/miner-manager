<?php

namespace App\Models;

use Database\Factories\MinerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Miner extends Model
{
    /** @use HasFactory<MinerFactory> */
    use HasFactory;

    /**
     * user_id is intentionally NOT fillable. Ownership is always set through
     * the relationship ($user->miners()->create(...)), so a client cannot
     * inject user_id=<someone else> into the request.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'ip_address',
        'pool_url',
        'worker_name',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChangeAudit::class)->latest('created_at')->latest('id');
    }
}
