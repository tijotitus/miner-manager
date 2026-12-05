<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdatePoolRequest;
use App\Models\Miner;
use App\Services\PoolChanger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        return view('miners.index', [
            // Always scope to the current user; never Miner::all().
            'miners' => $request->user()->miners()->latest()->get(),
        ]);
    }

    public function create(): View
    {
        return view('miners.create');
    }

    public function store(StoreMinerRequest $request): RedirectResponse
    {
        // Ownership comes from the relationship, not from request input.
        $request->user()->miners()->create($request->validated());

        return redirect()->route('miners.index')->with('status', 'Miner added.');
    }

    public function editPool(Miner $miner): View
    {
        Gate::authorize('update', $miner);

        return view('miners.edit-pool', [
            'miner' => $miner,
            'changes' => $miner->poolChanges()->with('user:id,name')->limit(20)->get(),
        ]);
    }

    /**
     * Authorization (owner only) is enforced by UpdatePoolRequest::authorize(),
     * validation by UpdatePoolRequest::rules(), rate limiting by the
     * "throttle:pool-updates" route middleware.
     */
    public function updatePool(UpdatePoolRequest $request, Miner $miner, PoolChanger $poolChanger): RedirectResponse
    {
        $audit = $poolChanger->change(
            miner: $miner,
            newPoolUrl: $request->validated('pool_url'),
            actor: $request->user(),
            ip: (string) $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('miners.pool.edit', $miner)
            ->with('status', $audit ? 'Pool URL updated.' : 'Pool URL unchanged.');
    }
}
