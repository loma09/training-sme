<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Training SME</title>
    <link rel="stylesheet" href="{{ asset('css/member.css') }}">
    @stack('head')
</head>
<body>
    <a class="skip" href="#main">Lewati ke isi</a>
    <header class="site-header">
        <div class="wrap header-inner">
            <a class="brand" href="{{ route('member.index') }}">
                <img src="{{ asset('images/brand/otsuka.png') }}" width="78" height="34" alt="Otsuka">
                <span>Training SME</span>
            </a>
            @if (auth()->user()?->role === \App\Enums\TrainingRole::Member)
                <form method="post" action="{{ route('member.logout') }}">
                    @csrf
                    <button type="submit" class="plain">Keluar</button>
                </form>
            @endif
        </div>
    </header>
    <main id="main" class="wrap main">
        @yield('content')
    </main>
</body>
</html>
