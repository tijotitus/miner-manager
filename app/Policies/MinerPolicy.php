<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

class MinerPolicy
{
    public function view(User $user, Miner $miner): bool
    {
        return $user->id === $miner->user_id;
    }

    public function update(User $user, Miner $miner): bool
    {
        return $user->id === $miner->user_id;
    }
}
