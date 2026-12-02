<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login · Sistem Klasifikasi Churn</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<main class="auth">
    <div class="auth-card">
        <h1>Login</h1>
        <p class="sub">Sistem Klasifikasi Churn</p>

        @if ($errors->has('login'))
            <div class="alert alert-error" role="alert" style="margin:24px 0 0"><div class="alert-title">{{ $errors->first('login') }}</div></div>
        @endif
        @if (session('success'))
            <div class="alert alert-success" role="status" style="margin:24px 0 0"><div class="alert-title">{{ session('success') }}</div></div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}" novalidate>
            @csrf
            <label class="field">Email
                <input type="email" name="email" value="{{ old('email') }}" placeholder="nama@perusahaan.com" autocomplete="username" autofocus @error('email') aria-invalid="true" @enderror>
                @error('email')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Password
                <input type="password" name="password" placeholder="••••••••" autocomplete="current-password" @error('password') aria-invalid="true" @enderror>
                @error('password')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <button class="btn btn-block" type="submit">Masuk</button>
        </form>
        <p class="auth-foot">Akses dibedakan untuk Analis Data dan Manajer Bank.</p>
    </div>
</main>
</body>
</html>
