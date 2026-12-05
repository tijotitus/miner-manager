@extends('layouts.app', ['title' => 'Add miner'])

@section('content')
<div class="card" style="max-width:560px">
    <h1>Add miner</h1>
    <form method="POST" action="{{ route('miners.store') }}">
        @csrf
        <label for="name">Name</label>
        <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="100" required>
        <label for="ip_address">IP address</label>
        <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address') }}" placeholder="192.168.1.50" required>
        <label for="pool_url">Pool URL</label>
        <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url') }}" placeholder="stratum+tcp://pool.example.com:3333" required>
        <div class="hint">Must start with stratum+tcp:// or stratum+ssl:// and include a port.</div>
        <label for="worker_name">Worker name</label>
        <input id="worker_name" type="text" name="worker_name" value="{{ old('worker_name') }}" maxlength="64" placeholder="rig01" required>
        <button type="submit">Save miner</button>
        <a class="btn secondary" href="{{ route('miners.index') }}">Cancel</a>
    </form>
</div>
@endsection
