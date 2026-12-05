@extends('layouts.app', ['title' => 'My miners'])

@section('content')
<div class="row">
    <h1>My miners</h1>
    <a class="btn" href="{{ route('miners.create') }}" style="margin-top:0">+ Add miner</a>
</div>
<div class="card">
    @if ($miners->isEmpty())
        <p class="muted">You have no miners yet.</p>
    @else
        <table>
            <thead><tr><th>Name</th><th>IP address</th><th>Pool URL</th><th>Worker</th><th></th></tr></thead>
            <tbody>
            @foreach ($miners as $miner)
                <tr>
                    <td>{{ $miner->name }}</td>
                    <td><code>{{ $miner->ip_address }}</code></td>
                    <td><code>{{ $miner->pool_url }}</code></td>
                    <td>{{ $miner->worker_name }}</td>
                    <td><a href="{{ route('miners.pool.edit', $miner) }}">Change pool</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
