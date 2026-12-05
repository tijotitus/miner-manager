<?php

namespace App\Services;

use App\Models\Miner;
use App\Models\PoolChangeAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PoolChanger
{
    /**
     * Change a miner's pool URL and write the audit record in the same
     * transaction: either both are saved or neither is.
     *
     * Returns null when the URL did not actually change (nothing to audit).
     */
    public function change(Miner $miner, string $newPoolUrl, User $actor, string $ip, ?string $userAgent): ?PoolChangeAudit
    {
        return DB::transaction(function () use ($miner, $newPoolUrl, $actor, $ip, $userAgent) {
            // Lock the row so two concurrent requests cannot both read the same
            // "old" value and produce a misleading audit trail.
            $locked = Miner::whereKey($miner->getKey())->lockForUpdate()->firstOrFail();

            $oldPoolUrl = $locked->pool_url;

            if ($oldPoolUrl === $newPoolUrl) {
                return null;
            }

            $locked->pool_url = $newPoolUrl;
            $locked->save();

            $miner->setRawAttributes($locked->getAttributes(), true);

            return PoolChangeAudit::create([
                'user_id' => $actor->id,
                'miner_id' => $locked->id,
                'old_pool_url' => $oldPoolUrl,
                'new_pool_url' => $newPoolUrl,
                'ip_address' => $ip,
                'user_agent' => $userAgent !== null ? Str::limit($userAgent, 500, '') : null,
            ]);
        });
    }
}
