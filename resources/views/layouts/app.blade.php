<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Miners' }} · {{ config('app.name') }}</title>
    <style>
        :root { --bg:#f5f6f8; --card:#fff; --ink:#1d2330; --muted:#6b7280; --line:#e3e6eb; --accent:#c2410c; --ok:#15803d; --err:#b91c1c; }
        * { box-sizing:border-box; }
        body { margin:0; font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background:var(--bg); color:var(--ink); }
        header { background:var(--ink); color:#fff; }
        header .wrap { display:flex; align-items:center; gap:1.25rem; padding:.8rem 1rem; }
        header a { color:#fff; text-decoration:none; opacity:.85; } header a:hover { opacity:1; }
        header .brand { font-weight:700; opacity:1; margin-right:auto; }
        header img { width:28px; height:28px; border-radius:50%; object-fit:cover; vertical-align:middle; }
        .wrap { max-width:920px; margin:0 auto; padding:1.5rem 1rem; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:1.25rem 1.5rem; margin-bottom:1.25rem; }
        .narrow { max-width:420px; margin:3rem auto; }
        h1 { font-size:1.4rem; margin:0 0 1rem; } h2 { font-size:1.1rem; margin:0 0 .75rem; }
        label { display:block; font-weight:600; margin:.75rem 0 .25rem; }
        input[type=text], input[type=email], input[type=password], input[type=file] { width:100%; padding:.55rem .7rem; border:1px solid var(--line); border-radius:6px; font:inherit; background:#fff; }
        button, .btn { display:inline-block; background:var(--accent); color:#fff; border:0; border-radius:6px; padding:.55rem 1rem; font:inherit; font-weight:600; cursor:pointer; text-decoration:none; margin-top:1rem; }
        button.secondary, .btn.secondary { background:#fff; color:var(--ink); border:1px solid var(--line); }
        button.link { background:none; color:#fff; padding:0; margin:0; font-weight:400; opacity:.85; }
        table { width:100%; border-collapse:collapse; } th, td { text-align:left; padding:.55rem .5rem; border-bottom:1px solid var(--line); vertical-align:top; }
        th { font-size:.8rem; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); }
        code { font-size:.88em; background:#f1f2f4; padding:.1rem .3rem; border-radius:4px; word-break:break-all; }
        .muted { color:var(--muted); } .hint { color:var(--muted); font-size:.85rem; margin-top:.25rem; }
        .status { background:#ecfdf3; border:1px solid #bbf7d0; color:var(--ok); padding:.6rem .9rem; border-radius:6px; margin-bottom:1rem; }
        .errors { background:#fef2f2; border:1px solid #fecaca; color:var(--err); padding:.6rem .9rem; border-radius:6px; margin-bottom:1rem; }
        .errors ul { margin:0; padding-left:1.1rem; }
        .row { display:flex; justify-content:space-between; align-items:center; gap:1rem; }
        .avatar-lg { width:96px; height:96px; border-radius:50%; object-fit:cover; border:1px solid var(--line); background:#eee; }
        .codes { columns:2; font-family:ui-monospace, monospace; }
    </style>
</head>
<body>
<header>
    <div class="wrap" style="padding-top:.8rem;padding-bottom:.8rem">
        <a class="brand" href="{{ url('/') }}">⛏ {{ config('app.name') }}</a>
        @auth
            <a href="{{ route('miners.index') }}">Miners</a>
            <a href="{{ route('profile.show') }}">
                @if (auth()->user()->avatar_path)
                    <img src="{{ route('profile.avatar') }}" alt="">
                @endif
                {{ auth()->user()->name }}
            </a>
            <form method="POST" action="{{ route('logout') }}" style="margin:0">
                @csrf
                <button class="link" type="submit">Log out</button>
            </form>
        @else
            <a href="{{ route('login') }}">Log in</a>
            <a href="{{ route('register') }}">Register</a>
        @endauth
    </div>
</header>
<main class="wrap">
    @if (session('status') && ! str_starts_with(session('status'), 'two-factor'))
        <div class="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>
</body>
</html>
