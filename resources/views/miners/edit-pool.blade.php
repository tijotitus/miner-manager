@extends('layouts.app', ['title' => 'Change pool'])

@section('content')
<div class="card" style="max-width:560px">
    <h1>Change pool: {{ $miner->name }}</h1>
    <p class="muted">Worker <strong>{{ $miner->worker_name }}</strong> at <code>{{ $miner->ip_address }}</code></p>
    <form method="POST" action="{{ route('miners.pool.update', $miner) }}">
        @csrf
        @method('PUT')
        <label for="pool_url">Pool URL</label>
        <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url', $miner->pool_url) }}" required>
        <div class="hint">stratum+tcp://host:port or stratum+ssl://host:port</div>
        <button type="submit">Update pool</button>
        <a class="btn secondary" href="{{ route('miners.index') }}">Back</a>
    </form>
</div>

<div class="card">
    <h2>Pool change history</h2>
    @if ($changes->isEmpty())
        <p class="muted">No changes recorded yet.</p>
    @else
        <table>
            <thead><tr><th>When (UTC)</th><th>User</th><th>Old</th><th>New</th><th>IP</th></tr></thead>
            <tbody>
            @foreach ($changes as $change)
                <tr>
                    <td>{{ $change->created_at->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $change->user?->name ?? 'deleted user' }}</td>
                    <td><code>{{ $change->old_pool_url }}</code></td>
                    <td><code>{{ $change->new_pool_url }}</code></td>
                    <td><code>{{ $change->ip_address }}</code></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
