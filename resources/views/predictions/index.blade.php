@extends('layouts.app')
@section('title', 'Prediksi Churn & Hasil')
@php
    use App\Services\ChurnSchema;
    $fields = ChurnSchema::fields();
    $groups = ChurnSchema::groups();
    $raw = $last?->input_data['raw'] ?? [];
    $der = $last?->input_data['derived'] ?? [];
@endphp

@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Modul operasional / Prediksi</div>
        <h1>Prediksi Churn &amp; Hasil</h1>
        <p>Lakukan prediksi untuk satu nasabah atau banyak nasabah sekaligus menggunakan model terbaik.</p>
    </div>
    <div class="page-actions">
        @if ($model)
            <span class="badge badge-outline">Model: {{ $model->label() }}</span>
        @else
            <span class="badge badge-outline">Model belum tersedia</span>
        @endif
    </div>
</div>

<div class="grid grid-pred">
    <section class="panel">
        <div class="panel-head plain">
            <h2>Input Data Nasabah</h2>
            <div class="tabs" role="tablist" aria-label="Cara input">
                <button class="tab" role="tab" id="tab-manual" aria-controls="panel-manual" aria-selected="{{ $tab !== 'batch' ? 'true' : 'false' }}">Input Manual</button>
                <button class="tab" role="tab" id="tab-batch" aria-controls="panel-batch" aria-selected="{{ $tab === 'batch' ? 'true' : 'false' }}">Upload CSV Batch</button>
            </div>
        </div>

        <div id="panel-manual" role="tabpanel" aria-labelledby="tab-manual" @if ($tab === 'batch') hidden @endif>
            <form method="POST" action="{{ route('predictions.manual') }}" class="panel-body" id="manual-form" novalidate>
                @csrf
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap">
                    <span class="muted" style="font-size:13px"><b style="color:var(--ink)">*</b> wajib diisi. Isian lain boleh dikosongkan dan diisi otomatis sesuai aturan preprocessing.</span>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px">Isi dengan data uji
                        <select id="sample-picker" style="min-height:34px;width:auto;font-size:13px;padding:4px 10px">
                            <option value="">— pilih —</option>
                            @foreach ($samples as $i => $s)
                                <option value="{{ $i }}">{{ $s['customer_id'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                @foreach ($groups as $g => $gLabel)
                    <fieldset>
                        <legend>{{ $gLabel }}</legend>
                        <div class="form-grid">
                            @foreach ($fields as $k => $f)
                                @continue($f['group'] !== $g)
                                <label class="field">
                                    <span>{{ $f['label'] }} @if ($f['req'])<span class="req">*</span>@endif <span class="mono faint" style="text-transform:none;letter-spacing:0;font-size:11px">{{ $k }}</span></span>
                                    @if ($f['kind'] === 'cat')
                                        <select name="{{ $k }}" @error($k) aria-invalid="true" @enderror>
                                            <option value="">(kosong → Unknown)</option>
                                            @foreach ($f['options'] as $o)
                                                <option value="{{ $o }}" @selected(old($k) === $o)>{{ $o }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($f['kind'] === 'date')
                                        <input type="date" name="{{ $k }}" value="{{ old($k) }}" @error($k) aria-invalid="true" @enderror>
                                        <span class="hint">{{ $f['min'] }} s.d. {{ $f['max'] }}; kosong = tidak ada transaksi</span>
                                    @else
                                        <input type="text" name="{{ $k }}" value="{{ old($k) }}"
                                               inputmode="{{ $f['kind'] === 'num' ? 'decimal' : 'numeric' }}"
                                               @if ($f['kind'] !== 'id') placeholder="{{ ChurnSchema::fmt($f['min']) }} – {{ ChurnSchema::fmt($f['max']) }}" @endif
                                               @error($k) aria-invalid="true" @enderror>
                                        @if ($k === 'dependents')<span class="hint">Kosong → median data latih</span>@endif
                                        @if ($k === 'city')<span class="hint">Kosong → modus data latih (1020)</span>@endif
                                    @endif
                                    @error($k)<span class="field-error">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:24px">
                    <button type="reset" class="btn btn-ghost" id="reset-form">Kosongkan</button>
                    <button type="submit" class="btn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
                        Prediksi Churn
                    </button>
                </div>
            </form>
        </div>

        <div id="panel-batch" role="tabpanel" aria-labelledby="tab-batch" @if ($tab !== 'batch') hidden @endif>
            <form method="POST" action="{{ route('predictions.batch') }}" enctype="multipart/form-data" class="panel-body">
                @csrf
                <label class="dropzone" for="batch-file">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M12 18v-6m0 0-2.5 2.5M12 12l2.5 2.5"/></svg>
                    <b>Unggah CSV data nasabah</b>
                    <span class="muted">Kolom mengikuti template (20 atribut tanpa churn). Setiap baris mendapat label dan probabilitas.</span>
                    <span class="chosen" id="batch-chosen" hidden></span>
                    <small>Format .csv · maksimal {{ number_format(\App\Http\Controllers\PredictionController::MAX_BATCH_ROWS, 0, ',', '.') }} baris</small>
                </label>
                <input class="sr-only" type="file" id="batch-file" name="file" accept=".csv,text/csv">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:18px;flex-wrap:wrap">
                    <div style="display:flex;gap:16px;font-size:14px;flex-wrap:wrap">
                        <a href="{{ route('predictions.template') }}">Unduh template CSV</a>
                        <a href="{{ route('predictions.sample') }}">Unduh contoh 10 data uji (TA-03)</a>
                    </div>
                    <button type="submit" class="btn">Prediksi Batch</button>
                </div>
            </form>
        </div>
    </section>

    <aside class="panel" aria-labelledby="h-last">
        <div class="panel-head plain">
            <h2 id="h-last" style="font-size:15px;letter-spacing:.08em;text-transform:uppercase">Hasil Prediksi Terakhir</h2>
            <span class="badge">Form</span>
        </div>
        <div class="panel-body">
            @if ($last)
                <div class="result-id"><div class="k">Customer ID</div><div class="v mono">{{ $last->customer_id ?? '(tanpa ID)' }}</div></div>
                <div class="result-pair">
                    <div class="result-box"><div class="k">Klasifikasi</div><div class="v">■ {{ $last->predicted_label ? 'Churn' : 'Tidak churn' }}</div></div>
                    <div class="result-box"><div class="k">Probabilitas</div><div class="v">{{ number_format($last->churn_probability, 3, ',', '.') }}</div></div>
                </div>
                <div class="row-between" style="margin-top:16px;padding-bottom:4px"><span>Tingkat risiko churn</span><b>{{ $last->riskLabel() }}</b></div>
                <div class="meter thick"><i style="width: {{ round($last->churn_probability * 100, 1) }}%"></i></div>
                <div class="note" style="margin-top:18px">
                    <h3>Catatan prediksi</h3>
                    Nasabah diprediksi churn jika probabilitas ≥ 0,50. Nilai yang dipakai model setelah preprocessing:
                    <ul class="derived" style="margin-top:8px">
                        <li><span>dependents</span><span>{{ $der['dependents'] ?? '–' }}{{ ($raw['dependents'] ?? null) === null ? ' (median)' : '' }}</span></li>
                        <li><span>city</span><span>{{ $der['city'] ?? '–' }}{{ ($raw['city'] ?? null) === null ? ' (modus)' : '' }}</span></li>
                        <li><span>gender / occupation</span><span>{{ $raw['gender'] ?? 'Unknown' }} / {{ $raw['occupation'] ?? 'Unknown' }}</span></li>
                        <li><span>days_since_last_transaction</span><span>{{ $der['days_since_last_transaction'] ?? '–' }}</span></li>
                    </ul>
                </div>
                <p style="margin-top:14px;font-size:13px"><a href="{{ route('results.show', $last) }}">Lihat detail lengkap →</a></p>
            @else
                <div class="empty" style="padding:30px 0">Belum ada prediksi melalui form.</div>
            @endif
        </div>
    </aside>
</div>

<div style="margin-top:28px">
    @include('results._table')
</div>
@endsection

@push('scripts')
<script>
(function () {
    var tabs = document.querySelectorAll('[role="tab"]');
    tabs.forEach(function (t) {
        t.addEventListener('click', function () {
            tabs.forEach(function (o) {
                var on = o === t;
                o.setAttribute('aria-selected', on ? 'true' : 'false');
                document.getElementById(o.getAttribute('aria-controls')).hidden = !on;
            });
        });
    });
    var samples = @json($samples);
    var form = document.getElementById('manual-form');
    document.getElementById('sample-picker').addEventListener('change', function () {
        var s = samples[this.value];
        if (!s) return;
        Object.keys(s).forEach(function (k) {
            var el = form.elements[k];
            if (el) el.value = s[k] === null ? '' : s[k];
        });
    });
    document.getElementById('reset-form').addEventListener('click', function (e) {
        e.preventDefault();
        Array.prototype.forEach.call(form.elements, function (el) { if (el.name && el.name !== '_token') el.value = ''; });
    });
    var bf = document.getElementById('batch-file'), bc = document.getElementById('batch-chosen');
    bf.addEventListener('change', function () { if (bf.files.length) { bc.hidden = false; bc.textContent = bf.files[0].name; } });
})();
</script>
@endpush
