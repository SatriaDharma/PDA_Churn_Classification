@extends('layouts.app')
@section('title', 'Dashboard')

@php
    use App\Services\EvaluationReport as ER;
    $fmt = fn ($x) => number_format($x, 0, ',', '.');
    $pct = fn ($a) => $stats['total'] ? number_format($a / $stats['total'] * 100, 1, ',', '.').'%' : '–';
    $e = $best?->evaluation;
@endphp

@section('content')
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p>Ringkasan data nasabah, performa model terbaik, dan aktivitas terakhir.</p>
    </div>
    <div class="page-actions">
        <span class="badge">{{ $stats['source'] === 'dataset' ? 'Sumber: dataset aktif' : 'Belum ada dataset aktif' }}</span>
        @if (auth()->user()->isAnalis())
            <a class="btn" href="{{ route('predictions.index') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
                Prediksi Churn
            </a>
        @else
            <a class="btn btn-outline" href="{{ route('predictions.index') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
                Prediksi Churn
            </a>
            <a class="btn" href="{{ route('results.export') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0-5-5m5 5 5-5M4 21h16"/></svg>
                Ekspor Hasil Prediksi
            </a>
        @endif
    </div>
</div>

<div class="grid grid-3">
    <div class="stat">
        <div class="stat-top"><span class="stat-label">Total Nasabah</span>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-5.5 6.5-5.5s6.5 1.9 6.5 5.5"/><circle cx="17.5" cy="9" r="2.5"/><path d="M17 14.6c2.6.2 4.5 1.8 4.5 4.6"/></svg>
        </div>
        <div class="stat-value">{{ $fmt($stats['total']) }}</div>
        <div class="stat-note">{{ $stats['source'] === 'dataset' ? 'Baris pada dataset aktif' : 'Unggah dataset di menu Dataset' }}</div>
    </div>
    <div class="stat">
        <div class="stat-top"><span class="stat-label">Nasabah Churn</span><span class="badge badge-outline">{{ $pct($stats['churn']) }}</span></div>
        <div class="stat-value">{{ $fmt($stats['churn']) }}</div>
        <div class="stat-note">Berhenti menggunakan layanan bank</div>
    </div>
    <div class="stat">
        <div class="stat-top"><span class="stat-label">Nasabah Tetap</span><span class="badge badge-outline">{{ $pct($stats['stay']) }}</span></div>
        <div class="stat-value">{{ $fmt($stats['stay']) }}</div>
        <div class="stat-note">Masih aktif menggunakan layanan</div>
    </div>
</div>

<div class="grid grid-dash" style="margin-top:28px">
    <section class="panel">
        <div class="panel-head">
            <h2>Informasi Dataset</h2>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>
        </div>
        <div class="panel-body">
            <dl class="kv">
                <div><dt>File aktif</dt><dd class="mono"><b>{{ $dataset?->file_name ?? '–' }}</b></dd></div>
                <div><dt>Jumlah data</dt><dd>{{ $fmt($stats['total']) }} baris • 21 kolom atribut</dd></div>
                <div><dt>Status integritas</dt><dd><span class="dot"></span>
                    @if ($stats['source'] === 'dataset')
                        {{ $stats['missing'] ? $fmt($stats['missing']).' nilai kosong, ditangani saat preprocessing' : 'Lengkap, siap digunakan' }}
                    @else
                        Belum ada dataset
                    @endif
                </dd></div>
                <div><dt>Waktu unggah</dt><dd>{{ $dataset ? $dataset->uploaded_at->translatedFormat('j F Y, H:i').' WITA' : '–' }}</dd></div>
            </dl>
            @if (auth()->user()->isAnalis())
                <a class="btn btn-ghost btn-block" style="margin-top:18px" href="{{ route('datasets.index') }}">Kelola Dataset</a>
            @endif
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Performa Model <small>(data uji {{ $e ? $fmt(array_sum($e->confusion_matrix)) : '' }} baris)</small></h2>
            @if ($best)<span class="badge badge-outline">Model: {{ $best->scenario }} {{ $best->algorithm }}{{ $best->usesSmote() ? ' + SMOTE' : '' }}</span>@endif
        </div>
        <div class="panel-body">
            @if ($e)
                <div class="metric-tiles">
                    @foreach ([['F1-score', $e->f1_score], ['Recall', $e->recall], ['Precision', $e->precision_score], ['ROC-AUC', $e->roc_auc]] as [$k, $v])
                        <div class="metric-tile">
                            <div class="k">{{ $k }}</div>
                            <div class="v">{{ ER::f($v) }}</div>
                            <div class="meter"><i style="width: {{ round($v * 100, 1) }}%"></i></div>
                        </div>
                    @endforeach
                </div>
                <div class="grid grid-2" style="margin-top:20px;align-items:center">
                    @include('charts.roc', ['id' => 'dash', 'curves' => [$best->scenario => ['points' => $e->roc_curve, 'auc' => $e->roc_auc, 'label' => $best->scenario.' '.$best->algorithm]]])
                    <div>
                        @php $c = $e->confusion_matrix; @endphp
                        <div class="cm" style="border:0;padding:0">
                            <h4>Confusion matrix {{ $best->scenario }}</h4>
                            <table>
                                <thead><tr><th></th><th>Prediksi churn</th><th>Prediksi tidak churn</th></tr></thead>
                                <tbody>
                                <tr><th>Churn</th><td class="hit"><b>{{ $fmt($c['TP']) }}</b><small>TP</small></td><td><b>{{ $fmt($c['FN']) }}</b><small>FN</small></td></tr>
                                <tr><th>Tidak churn</th><td><b>{{ $fmt($c['FP']) }}</b><small>FP</small></td><td class="hit"><b>{{ $fmt($c['TN']) }}</b><small>TN</small></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="muted" style="font-size:13px;margin-top:12px">Model mendeteksi {{ $fmt($c['TP']) }} dari {{ $fmt($c['TP'] + $c['FN']) }} nasabah churn pada data uji. Accuracy {{ ER::f($e->accuracy) }} hanya informasi pendukung karena kelas tidak seimbang.</p>
                        <p style="margin-top:14px"><a class="btn btn-outline btn-sm" href="{{ auth()->user()->isAnalis() ? route('training.index') : route('evaluation.index') }}">Lihat perbandingan 4 skenario →</a></p>
                    </div>
                </div>
            @else
                <div class="empty">Model belum tersedia. Latih model di menu Model Training.</div>
            @endif
        </div>
    </section>
</div>

<section class="panel" style="margin-top:28px">
    <div class="panel-head">
        <h2>Aktivitas Terakhir</h2>
        <span class="muted" style="font-size:13px">{{ $fmt($predictionCount) }} prediksi tersimpan · {{ $fmt($predictedChurn) }} diprediksi churn</span>
    </div>
    @if ($activities)
        <div class="table-wrap">
            <table>
                <thead><tr><th style="width:240px">Waktu</th><th>Aktivitas</th><th style="width:140px">Status</th></tr></thead>
                <tbody>
                @foreach ($activities as [$t, $text])
                    <tr><td class="mono">{{ $t->translatedFormat('j M Y, H:i') }}</td><td>{{ $text }}</td><td><span class="badge">Selesai</span></td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty">Belum ada aktivitas.</div>
    @endif
</section>
@endsection
