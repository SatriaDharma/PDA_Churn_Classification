@extends('layouts.app')
@section('title', 'Preprocessing')
@php
    $fmt = fn ($x) => number_format($x, 0, ',', '.');
    $res = $run?->stage_results;
    $split = $res['split'] ?? null;
    $tone = [1 => 'c1', 2 => 'c2', 3 => 'c3', 4 => 'c4', 5 => 'c5', 6 => 'c6', 7 => 'c7'];
@endphp

@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Modul operasional</div>
        <h1>Preprocessing</h1>
        <p>Tujuh tahap tetap sesuai rancangan. Semua tahap selalu dijalankan oleh layanan Python, tidak ada yang perlu dipilih.</p>
    </div>
    <div class="page-actions">
        <span class="badge {{ $mlOnline ? 'badge-ok' : 'badge-warn' }}" title="{{ config('services.ml.url') }}">Layanan ML: {{ $mlOnline ? 'terhubung' : 'tidak terhubung' }}</span>
    </div>
</div>

<div class="panel info-bar">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
    <b>Dataset terpilih:</b>
    @if ($dataset)
        <span class="mono">{{ $dataset->file_name }}</span>
        <span class="muted">| {{ $fmt($dataset->total_rows) }} baris, 21 kolom</span>
    @else
        <span class="muted">Belum ada dataset terpilih.</span>
        <a class="link-btn" href="{{ route('datasets.index') }}">Pilih di halaman Dataset</a>
    @endif
</div>

<div class="grid grid-prep" style="margin-top:28px">
    <section class="panel">
        <div class="panel-head plain"><h2>Tahapan Preprocessing</h2><span class="faint" style="font-size:13px"></span></div>
        <div class="panel-body" style="padding-top:6px;padding-bottom:6px">
            @foreach ($stages as $no => [$name, $desc])
                <div class="check locked">
                    <span class="step-no {{ $tone[$no] }}" aria-hidden="true">{{ $no }}</span>
                    <div><b>{{ $name }}</b><span>{{ $desc }}</span></div>
                </div>
            @endforeach
        </div>
    </section>

    <div class="stack">
        <form method="POST" action="{{ route('preprocessing.store') }}" id="prep-form">
            @csrf
            <button type="submit" class="btn btn-block btn-xl" id="prep-btn" @disabled(! $dataset)>
                <span id="prep-label">Jalankan Preprocessing</span>
            </button>
        </form>

        <section class="panel">
            <div class="panel-head plain"><h2>Hasil &amp; Status</h2></div>
            <div class="panel-body">
                @if ($run)
                    <p class="status-line"><span class="dot dot-ok"></span>Status: Selesai</p>
                    <div style="margin-top:12px">
                        <div class="row-between"><span class="muted">Dataset</span><span>{{ $run->dataset?->file_name ?? '–' }}</span></div>
                        <div class="row-between"><span class="muted">Dijalankan</span><span>{{ $run->created_at->translatedFormat('j M Y, H:i') }}</span></div>
                        <div class="row-between"><span class="muted">Lama proses</span><span>{{ number_format($res['elapsed_seconds'] ?? 0, 1, ',', '.') }} detik</span></div>
                        @if ($split)
                            <div class="row-between"><span class="muted">Ukuran data</span><span class="right">Data latih: {{ $fmt($split['n_train']) }} baris<br>Data uji: {{ $fmt($split['n_test']) }} baris</span></div>
                        @endif
                        <div class="row-between"><span class="muted">Jumlah fitur</span><span>{{ count($run->feature_columns) }}</span></div>
                    </div>
                @else
                    <p class="status-line"><span class="dot hollow"></span>Belum diproses</p>
                    <p class="muted" style="margin-top:6px;font-size:14px">Pilih dataset di menu Dataset, lalu jalankan preprocessing.</p>
                @endif
            </div>
        </section>

        <div class="note">
            <h3>Catatan konfigurasi</h3>
            Pembagian data 80:20 secara stratified (random_state 42). Median, tanggal referensi, serta mean dan simpangan baku dihitung hanya dari data latih. SMOTE diterapkan khusus pada data latih dan dipakai oleh skenario S2 dan S4 saat pelatihan.
        </div>
    </div>
</div>

@if ($res)
<section class="panel" style="margin-top:28px">
    <div class="panel-head">
        <h2>Hasil per Tahap</h2>
        <span class="faint" style="font-size:13px">Dihitung layanan Python dari dataset yang diproses</span>
    </div>
    <div class="table-wrap">
        <table class="stage-table">
            <thead><tr><th>No</th><th>Tahap</th><th>Hasil</th></tr></thead>
            <tbody>
            @foreach ($stages as $no => [$name, $desc])
                @php $st = $res['stages'][$no]; @endphp
                <tr>
                    <td><span class="step-no {{ $tone[$no] }}">{{ $no }}</span></td>
                    <td><b>{{ $name }}</b><div class="muted" style="font-size:13px">{{ $desc }}</div></td>
                    <td>
                        <div>{{ $st['ringkas'] }}</div>
                        <ul class="rincian">
                            @foreach ($st['rincian'] as $r)
                                <li>{{ $r[0] }}: <b>{{ $r[1] }}</b></li>
                            @endforeach
                        </ul>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endsection

@push('scripts')
<script>
document.getElementById('prep-form').addEventListener('submit', function () {
    var b = document.getElementById('prep-btn');
    b.disabled = true;
    document.getElementById('prep-label').textContent = 'Memproses… mohon tunggu';
});
</script>
@endpush
