@extends('layouts.app')
@section('title', 'Preprocessing')
@php
    $fmt = fn ($x) => number_format($x, 0, ',', '.');
    $res = $run?->stage_results;
    $split = $res['split'] ?? null;
@endphp

@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Modul operasional</div>
        <h1>Preprocessing</h1>
    </div>
</div>

<div class="panel" style="padding:18px 24px;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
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

<form method="POST" action="{{ route('preprocessing.store') }}">
    @csrf
    <div class="grid grid-prep" style="margin-top:28px">
        <section class="panel">
            <div class="panel-head plain"><h2>Tahapan Preprocessing</h2><span class="faint" style="font-size:13px">Urutan sesuai Gambar 3.16</span></div>
            <div class="panel-body" style="padding-top:6px;padding-bottom:6px">
                @foreach ($stages as $no => [$name, $desc])
                    @if ($no < 7)
                        <div class="check locked">
                            <span class="check-locked" role="img" aria-label="{{ $name }} selalu dijalankan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                            <div><b>{{ $no }}. {{ $name }}</b><span>{{ $desc }}</span></div>
                        </div>
                    @else
                        <label class="check">
                            <input type="checkbox" name="smote" value="1" @checked(old('smote', $isReference ? true : $run?->usesSmote()))>
                            <div><b>{{ $no }}. {{ $name }} <span class="badge tag">Opsional · S2 dan S4</span></b><span>{{ $desc }}. Tidak dicentang untuk skenario S1 dan S3.</span></div>
                        </label>
                    @endif
                @endforeach
            </div>
        </section>

        <div class="stack">
            <button type="submit" class="btn btn-block btn-xl">Proses Preprocessing</button>

            <section class="panel">
                <div class="panel-head plain"><h2>Hasil &amp; Status</h2>@if ($isReference)<span class="temp-tag">Acuan notebook</span>@endif</div>
                <div class="panel-body">
                    <div class="k" style="font-size:12px;letter-spacing:.06em;text-transform:uppercase">Status eksekusi</div>
                    @if ($run)
                        <p style="font-size:17px;font-weight:600;margin:6px 0 12px"><span class="dot"></span>Status pemrosesan: Selesai (100%)</p>
                        <div class="progress"><i style="width:100%"></i></div>
                        <div style="margin-top:16px">
                            <div class="row-between"><span class="muted">Sumber</span><span>{{ $isReference ? 'Notebook (sebelum dataset diunggah)' : 'Dataset '.$run->dataset?->file_name }}</span></div>
                            <div class="row-between"><span class="muted">Waktu proses</span><span>{{ $run->created_at->translatedFormat('j M Y, H:i') }}</span></div>
                            <div class="row-between"><span class="muted">SMOTE</span><span>{{ $run->usesSmote() ? 'Dicentang' : 'Tidak dicentang' }}</span></div>
                            @if ($split)
                                <div class="row-between"><span class="muted">Ukuran data</span><span class="right">Data latih: {{ $fmt($split['n_train']) }} baris<br>Data uji: {{ $fmt($split['n_test']) }} baris</span></div>
                            @endif
                        </div>
                    @else
                        <p style="font-size:17px;font-weight:600;margin:6px 0 12px"><span class="dot hollow"></span>Belum diproses</p>
                        <div class="progress"><i style="width:0"></i></div>
                    @endif
                </div>
            </section>

            <div class="note">
                <h3>Catatan konfigurasi</h3>
                Rasio data latih dan uji 80:20 secara stratified (random_state 42). Median, modus, tanggal referensi, serta mean dan std scaler dihitung hanya dari data latih. SMOTE diterapkan khusus pada data latih untuk menghindari kebocoran data.
            </div>
        </div>
    </div>
</form>

@if ($res)
<section class="panel" style="margin-top:28px">
    <div class="panel-head">
        <h2>Hasil per Tahap</h2>
        <span class="temp-tag" title="Transformasi sungguhan dijalankan layanan Python pada tahap integrasi FastAPI">Nilai artefak dari notebook · proses sungguhan menyusul (FastAPI)</span>
    </div>
    <div class="table-wrap">
        <table class="stage-table">
            <thead><tr><th>No</th><th>Tahap</th><th>Hasil</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($stages as $no => [$name, $desc])
                @php $st = $res['stages'][$no]; $skipped = $no === 7 && ! $res['smote']; @endphp
                <tr>
                    <td>{{ $no }}</td>
                    <td><b>{{ $name }}</b><div class="muted" style="font-size:13px">{{ $desc }}</div></td>
                    <td>
                        <div>{{ $st['ringkas'] }}</div>
                        <ul class="rincian">
                            @foreach ($st['rincian'] as $r)
                                <li>
                                    @if (count($r) === 3)
                                        <b class="mono">{{ $r[0] }}</b>: {{ $fmt($r[1]) }} kosong → {{ $r[2] }}
                                    @else
                                        {{ $r[0] }}: <b>{{ $r[1] }}</b>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </td>
                    <td>@if ($skipped)<span class="badge">Dilewati</span>@else<span class="badge badge-solid">Selesai</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endsection
