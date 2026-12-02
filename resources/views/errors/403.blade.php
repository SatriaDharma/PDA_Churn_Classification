@auth
    @extends('layouts.app')
    @section('title', 'Akses ditolak')
    @section('content')
        <div class="panel denied" role="alert">
            <div class="code">403 · AKSES DITOLAK</div>
            <h1>Anda tidak memiliki hak akses</h1>
            <p class="muted">Halaman ini hanya dapat dibuka oleh {{ auth()->user()->isAnalis() ? 'Manajer Bank' : 'Analis Data' }}. Anda masuk sebagai {{ auth()->user()->roleLabel() }}.</p>
            <p style="margin-top:22px"><a class="btn" href="{{ route('dashboard') }}">Kembali ke Dashboard</a></p>
        </div>
    @endsection
@else
    <!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Akses ditolak</title><link rel="stylesheet" href="{{ asset('css/app.css') }}"></head>
    <body><main class="auth"><div class="auth-card"><h1>Akses ditolak</h1><p class="sub">Anda tidak memiliki hak akses ke halaman ini.</p><p style="margin-top:20px"><a class="btn" href="{{ route('login') }}">Ke halaman login</a></p></div></main></body></html>
@endauth
