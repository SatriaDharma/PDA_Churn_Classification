@php
    $user = auth()->user();
    $menu = $user->isAnalis()
        ? [
            ['dashboard', 'Dashboard', 'M3 12 12 4l9 8M5 10v10h5v-6h4v6h5V10'],
            ['datasets.index', 'Dataset', 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3'],
            ['preprocessing.index', 'Preprocessing', 'M4 6h16M7 12h10M10 18h4'],
            ['training.index', 'Model Training & Evaluasi', 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
            ['predictions.index', 'Prediksi Churn & Hasil', 'M13 2 4 14h7l-1 8 9-12h-7z'],
        ]
        : [
            ['dashboard', 'Dashboard', 'M3 12 12 4l9 8M5 10v10h5v-6h4v6h5V10'],
            ['evaluation.index', 'Hasil Evaluasi & Perbandingan', 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
            ['predictions.index', 'Prediksi Churn', 'M13 2 4 14h7l-1 8 9-12h-7z'],
            ['results.index', 'Hasil Prediksi & Ekspor', 'M12 3v12m0 0-5-5m5 5 5-5M4 21h16'],
        ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Sistem Klasifikasi Churn</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect width='16' height='16' fill='%234f46e5'/%3E%3Cpath d='M4 11l3-4 2 2 3-4' stroke='white' stroke-width='1.6' fill='none'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
        <div class="brand">
            <div class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17l5-6 4 4 7-9"/></svg></div>
            <div>
                <div class="brand-title">Sistem Klasifikasi Churn</div>
                <div class="brand-sub">{{ $user->isAnalis() ? 'Modul Analisis Data' : 'Modul Evaluasi' }}</div>
            </div>
        </div>
        <ul class="nav">
            @foreach ($menu as [$route, $label, $icon])
                <li><a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>{{ $label }}</a></li>
            @endforeach
        </ul>
        <form class="sidebar-foot" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Keluar</button>
        </form>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-btn" id="menu-btn" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                <div class="crumbs"><span>{{ $user->roleLabel() }}</span><span>@yield('title')</span></div>
            </div>
            <div class="user-chip">
                <div class="who"><b>{{ $user->name }}</b><small>{{ $user->email }}</small></div>
                <div class="avatar" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                </div>
            </div>
        </header>

        <main class="content" id="konten">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
<div class="scrim" id="scrim" aria-hidden="true"></div>
<script>
(function () {
    var b = document.body, btn = document.getElementById('menu-btn');
    function set(open) { b.classList.toggle('nav-open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    btn.addEventListener('click', function () { set(!b.classList.contains('nav-open')); });
    document.getElementById('scrim').addEventListener('click', function () { set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') set(false); });
    document.querySelectorAll('#sidebar a').forEach(function (a) { a.addEventListener('click', function () { set(false); }); });
})();
</script>
@stack('scripts')
</body>
</html>
