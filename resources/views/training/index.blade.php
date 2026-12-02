@extends('layouts.app')
@section('title', 'Model Training & Evaluasi')
@php
    $algo = old('algorithm', 'rf');
    $ready = $dataset && $run;
@endphp

@section('content')
<div class="page-head">
    <div>
        <h1>Model Training &amp; Evaluasi</h1>
        <p>Konfigurasi parameter pembelajaran dan perbandingan performa model prediksi churn.</p>
    </div>
</div>

<section class="panel">
    <div class="panel-head plain">
        <h2 class="section-title">1. Konfigurasi &amp; Pemilihan Model</h2>
        <span class="badge">{{ $ready ? 'STATUS: SIAP DILATIH' : 'STATUS: MENUNGGU PREPROCESSING' }}</span>
    </div>
    <form method="POST" action="{{ route('training.store') }}" class="panel-body" novalidate>
        @csrf
        <div class="form-grid three">
            <label class="field">Dataset
                <input type="text" value="{{ $dataset?->file_name ?? 'Belum ada dataset terpilih' }}" readonly>
                <span class="hint">{{ $run ? 'Preprocessing terakhir: '.($run->usesSmote() ? 'dengan' : 'tanpa').' SMOTE' : 'Belum diproses di halaman Preprocessing' }}</span>
            </label>
            <label class="field">Algoritma
                <select name="algorithm" id="algorithm" @error('algorithm') aria-invalid="true" @enderror>
                    <option value="lr" @selected($algo === 'lr')>Logistic Regression</option>
                    <option value="rf" @selected($algo === 'rf')>Random Forest</option>
                </select>
                @error('algorithm')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Data latih
                <input type="text" value="{{ $run ? ($run->usesSmote() ? 'Dengan SMOTE (S2 / S4)' : 'Tanpa SMOTE (S1 / S3)') : '–' }}" readonly>
                <span class="hint">Diatur lewat centang tahap 7 SMOTE di Preprocessing</span>
            </label>
        </div>

        <fieldset data-algo="lr" style="margin-top:24px" @if ($algo !== 'lr') hidden @endif>
            <legend>Hyperparameter Logistic Regression</legend>
            <div class="form-grid three">
                <label class="field">C (regularisasi L2)
                    <input type="text" inputmode="decimal" name="C" value="{{ old('C', '1.0') }}" @error('C') aria-invalid="true" @enderror>
                    <span class="hint">Lebih dari 0, paling besar 1000</span>
                    @error('C')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_iter
                    <input type="text" inputmode="numeric" name="max_iter" value="{{ old('max_iter', '1000') }}" @error('max_iter') aria-invalid="true" @enderror>
                    <span class="hint">Bilangan bulat 100–10000</span>
                    @error('max_iter')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">solver · random_state
                    <input type="text" value="lbfgs · 42" readonly>
                    <span class="hint">Tetap sesuai Tabel 3.13</span>
                </label>
            </div>
        </fieldset>

        <fieldset data-algo="rf" style="margin-top:24px" @if ($algo !== 'rf') hidden @endif>
            <legend>Hyperparameter Random Forest</legend>
            <div class="form-grid three">
                <label class="field">n_estimators
                    <input type="text" inputmode="numeric" name="n_estimators" value="{{ old('n_estimators', '100') }}" @error('n_estimators') aria-invalid="true" @enderror>
                    <span class="hint">Bilangan bulat 1–1000</span>
                    @error('n_estimators')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_depth
                    <input type="text" inputmode="numeric" name="max_depth" value="{{ old('max_depth') }}" placeholder="None (tumbuh penuh)" @error('max_depth') aria-invalid="true" @enderror>
                    <span class="hint">Kosongkan untuk None, atau 1–100</span>
                    @error('max_depth')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label class="field">max_features
                    <select name="max_features" @error('max_features') aria-invalid="true" @enderror>
                        <option value="sqrt" @selected(old('max_features', 'sqrt') === 'sqrt')>sqrt</option>
                        <option value="log2" @selected(old('max_features') === 'log2')>log2</option>
                    </select>
                    <span class="hint">criterion gini · random_state 42</span>
                    @error('max_features')<span class="field-error">{{ $message }}</span>@enderror
                </label>
            </div>
        </fieldset>

        <div style="display:flex;justify-content:flex-end;gap:12px;align-items:center;margin-top:24px">
            <span class="temp-tag">Pelatihan sungguhan menyusul (layanan FastAPI)</span>
            <button class="btn" type="submit">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>
                Latih Model
            </button>
        </div>
    </form>
</section>

<div class="stack" style="margin-top:28px">
    @include('evaluation._report', ['report' => $report, 'n' => 2])
</div>
@endsection

@push('scripts')
<script>
(function () {
    var sel = document.getElementById('algorithm');
    sel.addEventListener('change', function () {
        document.querySelectorAll('fieldset[data-algo]').forEach(function (f) { f.hidden = f.dataset.algo !== sel.value; });
    });
})();
</script>
@endpush
