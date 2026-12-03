@extends('layouts.app')
@section('title', 'Hasil Prediksi & Ekspor')
@section('content')
<div class="page-head">
    <div>
        <h1>Hasil Prediksi &amp; Ekspor</h1>
        <p>Riwayat prediksi churn nasabah yang dijalankan Analis Data, siap diekspor sebagai laporan CSV.</p>
    </div>
</div>
<div class="grid grid-3" style="margin-bottom:28px">
    <div class="stat"><div class="stat-label">Total prediksi</div><div class="stat-value">{{ number_format($totals['all'], 0, ',', '.') }}</div><div class="stat-note">Form dan CSV batch</div></div>
    <div class="stat"><div class="stat-label">Diprediksi churn</div><div class="stat-value">{{ number_format($totals['churn'], 0, ',', '.') }}</div><div class="stat-note">Probabilitas ≥ 0,50 — prioritas program retensi</div></div>
    <div class="stat"><div class="stat-label">Diprediksi tidak churn</div><div class="stat-value">{{ number_format($totals['all'] - $totals['churn'], 0, ',', '.') }}</div><div class="stat-note">Probabilitas &lt; 0,50</div></div>
</div>
@include('results._table')
@endsection
