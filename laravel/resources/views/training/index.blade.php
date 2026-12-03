@extends('layouts.app')
@section('title', 'Model Training & Evaluasi')
@php
    $ready = $dataset && $run;
    $running = $job?->isRunning();
    $v = fn ($k) => old($k, $form[$k]);
    $statusLabel = ['running' => 'Berjalan', 'finished' => 'Selesai', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan'];
    $statusClass = ['running' => 'badge-info', 'finished' => 'badge-ok', 'failed' => 'badge-err', 'cancelled' => 'badge-warn'];
    $p = $job?->progress ?? [];
    $pct = ($p['total'] ?? 0) > 0 ? min(100, round(($p['done'] ?? 0) / $p['total'] * 100)) : 0;
@endphp

@section('content')
<div class="page-head">
    <div>
        <h1>Model Training &amp; Evaluasi</h1>
        <p>Atur ruang pencarian hyperparameter. Keempat skenario (S1–S4) dituning dan dilatih otomatis, lalu model terbaik dipilih sistem.</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $mlOnline ? 'badge-ok' : 'badge-warn' }}" title="{{ config('services.ml.url') }}">Layanan ML: {{ $mlOnline ? 'terhubung' : 'tidak terhubung' }}</span>
    </div>
</div>

<section class="panel">
    <div class="panel-head plain">
        <h2 class="section-title">1. Konfigurasi Hyperparameter Tuning</h2>
        <span class="badge {{ $running ? 'badge-info' : ($ready ? 'badge-ok' : 'badge-warn') }}">{{ $running ? 'STATUS: PELATIHAN BERJALAN' : ($ready ? 'STATUS: SIAP DILATIH' : 'STATUS: MENUNGGU PREPROCESSING') }}</span>
    </div>
    <form method="POST" action="{{ route('training.store') }}" class="panel-body" novalidate id="train-form">
        @csrf
        <div class="form-grid three">
            <label class="field">Dataset
                <input type="text" value="{{ $dataset?->file_name ?? 'Belum ada dataset terpilih' }}" readonly>
                <span class="hint">{{ $run ? 'Preprocessing 7 tahap selesai · '.number_format($run->stage_results['split']['n_train'] ?? 0, 0, ',', '.').' data latih' : 'Belum diproses di halaman Preprocessing' }}</span>
            </label>
            <label class="field">Skenario
                <input type="text" value="S1, S2, S3, S4 (otomatis)" readonly>
                <span class="hint">LR dan RF, masing-masing tanpa dan dengan SMOTE</span>
            </label>
            <label class="field">Jumlah kandidat per skenario (n_iter)
                <input type="text" inputmode="numeric" name="n_iter" value="{{ $v('n_iter') }}" @error('n_iter') aria-invalid="true" @enderror>
                <span class="hint">Bilangan bulat 1–100 (notebook memakai 10)</span>
                @error('n_iter')<span class="field-error">{{ $message }}</span>@enderror
            </label>
        </div>

        <fieldset class="fs-lr" style="margin-top:24px">
            <legend>Ruang pencarian Logistic Regression</legend>
            <div class="form-grid three">
                <label class="field">C minimum
                    <input type="text" inputmode="decimal" name="lr_c_min" value="{{ $v('lr_c_min') }}" @error('lr_c_min') aria-invalid="true" @enderror>
                    <span class="hint">C diambil acak skala log di antara minimum dan maksimum</span>
                    @error('lr_c_min')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">C maksimum
                    <input type="text" inputmode="decimal" name="lr_c_max" value="{{ $v('lr_c_max') }}" @error('lr_c_max') aria-invalid="true" @enderror>
                    <span class="hint">Lebih dari 0, paling besar 1000</span>
                    @error('lr_c_max')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_iter
                    <input type="text" inputmode="numeric" name="lr_max_iter" value="{{ $v('lr_max_iter') }}" @error('lr_max_iter') aria-invalid="true" @enderror>
                    <span class="hint">Iterasi Newton–Raphson, 10–1000</span>
                    @error('lr_max_iter')<span class="field-error">{{ $message }}</span>@enderror
                </label>
            </div>
        </fieldset>

        <fieldset class="fs-rf" style="margin-top:24px">
            <legend>Ruang pencarian Random Forest</legend>
            <div class="form-grid three">
                <label class="field">n_estimators
                    <input type="text" name="rf_n_estimators" value="{{ $v('rf_n_estimators') }}" placeholder="50, 100, 150" @error('rf_n_estimators') aria-invalid="true" @enderror>
                    <span class="hint">Daftar nilai dipisah koma, masing-masing 1–1000</span>
                    @error('rf_n_estimators')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_depth
                    <input type="text" name="rf_max_depth" value="{{ $v('rf_max_depth') }}" placeholder="None, 10, 15, 20, 30" @error('rf_max_depth') aria-invalid="true" @enderror>
                    <span class="hint">Daftar nilai dipisah koma; None = tumbuh penuh</span>
                    @error('rf_max_depth')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_features
                    <input type="text" name="rf_max_features" value="{{ $v('rf_max_features') }}" placeholder="sqrt, log2, 0.3" @error('rf_max_features') aria-invalid="true" @enderror>
                    <span class="hint">sqrt, log2, atau pecahan 0–1</span>
                    @error('rf_max_features')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">min_samples_leaf minimum
                    <input type="text" inputmode="numeric" name="rf_leaf_min" value="{{ $v('rf_leaf_min') }}" @error('rf_leaf_min') aria-invalid="true" @enderror>
                    <span class="hint">Diambil acak bilangan bulat di antara minimum dan maksimum</span>
                    @error('rf_leaf_min')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">min_samples_leaf maksimum
                    <input type="text" inputmode="numeric" name="rf_leaf_max" value="{{ $v('rf_leaf_max') }}" @error('rf_leaf_max') aria-invalid="true" @enderror>
                    <span class="hint">1–200</span>
                    @error('rf_leaf_max')<span class="field-error">{{ $message }}</span>@enderror
                </label>
            </div>
        </fieldset>

        <div class="note" style="margin-top:22px">
            Random search dengan cross-validation 5 lipatan stratified, metrik penentu F1-score kelas churn, SMOTE k = 5 rasio 1:1 hanya pada data latih (S2 dan S4), ambang klasifikasi 0,5, random_state 42, criterion gini.
            Total <b id="fit-count">–</b> pelatihan model selama tuning, ditambah 4 model akhir. Random Forest dengan banyak pohon dan kandidat dapat memakan waktu puluhan menit.
        </div>

        <div class="form-actions">
            @if (! $mlOnline)<span class="badge badge-warn">Layanan ML belum berjalan</span>@endif
            <button class="btn" type="submit" @disabled($running || ! $ready) id="train-btn">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>
                Mulai Tuning &amp; Latih Model
            </button>
        </div>
    </form>
</section>

@if ($job)
<section class="panel" style="margin-top:28px" id="job-box" data-running="{{ $running ? '1' : '0' }}" data-url="{{ route('training.status') }}">
    <div class="panel-head plain">
        <h2 class="section-title">Status Pelatihan</h2>
        <span class="badge {{ $statusClass[$job->status] ?? '' }}" id="job-status">{{ $statusLabel[$job->status] ?? $job->status }}</span>
    </div>
    <div class="panel-body">
        <div class="row-between"><span class="muted">Tahap</span><span id="job-stage">{{ $job->stage ?? '–' }}</span></div>
        @if ($running)
            <div class="progress" style="margin:10px 0 6px"><i id="job-bar" style="width: {{ $pct }}%"></i></div>
            <div class="row-between"><span class="muted">Kemajuan</span><span id="job-detail">{{ ($p['done'] ?? 0) }} dari {{ $p['total'] ?? '–' }} langkah</span></div>
        @endif
        <div class="row-between"><span class="muted">Lama berjalan</span><span id="job-elapsed">{{ $job->elapsed_seconds !== null ? number_format($job->elapsed_seconds, 0, ',', '.').' detik' : '–' }}</span></div>
        <div class="row-between"><span class="muted">Mulai</span><span>{{ $job->started_at->translatedFormat('j M Y, H:i') }}</span></div>
        @if ($job->message)<div class="row-between"><span class="muted">Keterangan</span><span class="right" id="job-message">{{ $job->message }}</span></div>@endif
        <div class="alert alert-error" id="job-warn" hidden style="margin:14px 0 0"><div class="alert-title" id="job-warn-text"></div></div>
        @if ($running)
            <form method="POST" action="{{ route('training.cancel') }}" style="margin-top:16px" onsubmit="return confirm('Batalkan pelatihan yang sedang berjalan?')">
                @csrf
                <button class="btn btn-ghost btn-sm" type="submit">Batalkan pelatihan</button>
            </form>
        @endif
    </div>
</section>
@endif

<div class="stack" style="margin-top:28px">
    @include('evaluation._report', ['report' => $report, 'n' => 2])
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Jumlah pelatihan model selama tuning: 4 skenario x n_iter kandidat x 5 lipatan
    var n = document.querySelector('[name=n_iter]'), out = document.getElementById('fit-count');
    function hitung() {
        var v = parseInt(n.value, 10);
        out.textContent = isNaN(v) ? '–' : (4 * v * 5).toLocaleString('id-ID');
    }
    n.addEventListener('input', hitung); hitung();

    var box = document.getElementById('job-box');
    if (!box || box.dataset.running !== '1') return;
    var $ = function (id) { return document.getElementById(id); };
    var warn = $('job-warn');
    function ubah(d) {
        $('job-stage').textContent = d.stage || '–';
        if (d.total) {
            $('job-bar').style.width = Math.min(100, Math.round(d.done / d.total * 100)) + '%';
            var t = d.done + ' dari ' + d.total + ' langkah';
            if (d.scenario && d.candidate) t = d.scenario + ' · kandidat ' + d.candidate + ' dari ' + d.n_candidates + ' · F1 CV terakhir ' + d.last_f1 + ' (' + t + ')';
            $('job-detail').textContent = t;
        }
        if (d.elapsed != null) {
            var s = Math.round(d.elapsed), m = Math.floor(s / 60);
            $('job-elapsed').textContent = m ? m + ' menit ' + (s % 60) + ' detik' : s + ' detik';
        }
    }
    function cek() {
        fetch(box.dataset.url, {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
            .then(function (x) {
                if (!x.ok) {
                    $('job-warn-text').textContent = x.d.error || 'Status pelatihan belum dapat diperiksa.';
                    warn.hidden = false;
                    return setTimeout(cek, 5000);
                }
                warn.hidden = true;
                ubah(x.d);
                if (x.d.status === 'running' || (x.d.status === 'finished' && !x.d.imported)) return setTimeout(cek, 3000);
                location.reload();
            })
            .catch(function () { setTimeout(cek, 5000); });
    }
    setTimeout(cek, 1500);
})();
</script>
@endpush
