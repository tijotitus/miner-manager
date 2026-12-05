@extends('layouts.app', ['title' => 'Profile'])

@section('content')
<h1>Profile</h1>

<div class="card">
    <h2>Profile picture</h2>
    <div class="row" style="justify-content:flex-start">
        @if ($user->avatar_path)
            <img class="avatar-lg" src="{{ route('profile.avatar') }}" alt="Your profile picture">
        @else
            <div class="avatar-lg"></div>
        @endif
        <form method="POST" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data" style="flex:1">
            @csrf
            <label for="avatar">Upload a new picture</label>
            <input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
            <div class="hint">JPEG, PNG or WebP, max 2&nbsp;MB. It is re-encoded and resized to 512&nbsp;px.</div>
            <button type="submit">Upload</button>
        </form>
    </div>
</div>

<div class="card">
    <h2>Two-factor authentication (TOTP)</h2>

    @if (! $user->two_factor_secret)
        <p>2FA is <strong>off</strong>. Turn it on to require a code from an authenticator app (Google Authenticator, 1Password, Authy …) when you log in.</p>
        <form method="POST" action="{{ route('two-factor.enable') }}">
            @csrf
            <button type="submit">Enable 2FA</button>
        </form>

    @elseif (! $user->two_factor_confirmed_at)
        <p>Scan this QR code with your authenticator app, then enter the 6-digit code to finish setup.</p>
        <div>{!! $user->twoFactorQrCodeSvg() !!}</div>
        <p class="muted">Setup key: <code>{{ decrypt($user->two_factor_secret) }}</code></p>

        @if ($errors->confirmTwoFactorAuthentication->any())
            <div class="errors">{{ $errors->confirmTwoFactorAuthentication->first('code') }}</div>
        @endif

        <form method="POST" action="{{ route('two-factor.confirm') }}">
            @csrf
            <label for="code">Code</label>
            <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required>
            <button type="submit">Confirm</button>
        </form>
        <form method="POST" action="{{ route('two-factor.disable') }}">
            @csrf
            @method('DELETE')
            <button class="secondary" type="submit">Cancel</button>
        </form>

    @else
        <p>2FA is <strong>on</strong>.</p>

        @if (in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated']))
            <p>Store these recovery codes somewhere safe. Each can be used once if you lose your device:</p>
            <div class="card codes">
                @foreach ($user->recoveryCodes() as $code)<div>{{ $code }}</div>@endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}" style="display:inline">
            @csrf
            <button class="secondary" type="submit">Regenerate recovery codes</button>
        </form>
        <form method="POST" action="{{ route('two-factor.disable') }}" style="display:inline">
            @csrf
            @method('DELETE')
            <button type="submit">Disable 2FA</button>
        </form>
    @endif
</div>
@endsection
