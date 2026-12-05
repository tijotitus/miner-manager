@extends('layouts.app', ['title' => 'Confirm password'])

@section('content')
<div class="card narrow">
    <h1>Confirm your password</h1>
    <p class="muted">This is a sensitive action. Please confirm your password to continue.</p>
    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required autofocus autocomplete="current-password">
        <button type="submit">Confirm</button>
    </form>
</div>
@endsection
