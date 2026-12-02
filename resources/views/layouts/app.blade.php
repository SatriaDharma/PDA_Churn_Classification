@php
    $user = auth()->user();
    $menu = $user->isAnalis()
        ? [
            ['dashboard', 'Dashboard'],
            ['datasets.index', 'Dataset'],
            ['preprocessing.index', 'Preprocessing'],
            ['training.index', 'Model Training & Evaluasi'],
            ['predictions.index', 'Prediksi Churn & Hasil'],
        ]
        : [
            ['dashboard', 'Dashboard'],
            ['evaluation.index', 'Hasil Evaluasi & Perbandingan'],
            ['results.index', 'Hasil Prediksi & Ekspor'],
        ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Sistem Klasifikasi Churn</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect width='16' height='16' fill='%23111114'/%3E%3Cpath d='M4 11l3-4 2 2 3-4' stroke='white' stroke-width='1.6' fill='none'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="app">
    <aside class="sidebar" aria-label="Navigasi utama">
        <div class="brand">
            <div class="brand-title">Sistem Klasifikasi Churn</div>
            <div class="brand-sub">{{ $user->isAnalis() ? 'Modul Analisis Data' : 'Modul Evaluasi' }}</div>
        </div>
        <ul class="nav">
            @foreach ($menu as [$route, $label])
                <li><a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
        <form class="sidebar-foot" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Keluar</button>
        </form>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="crumbs"><span>{{ $user->roleLabel() }}</span><span>@yield('title')</span></div>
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
@stack('scripts')
</body>
</html>
