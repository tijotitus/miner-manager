@extends('layouts.app', ['title' => 'Log in'])

@section('content')
<div class="card narrow">
    <h1>Log in</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
        <label style="font-weight:400"><input type="checkbox" name="remember"> Remember me</label>
        <button type="submit">Log in</button>
    </form>
    <p class="muted">No account? <a href="{{ route('register') }}">Register</a></p>
</div>
@endsection
