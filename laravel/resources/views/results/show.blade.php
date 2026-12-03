@extends('layouts.app')
@section('title', 'Detail Prediksi')
@php
    $raw = $p->input_data['raw'] ?? [];
    $der = $p->input_data['derived'] ?? [];
    $fields = \App\Services\ChurnSchema::fields();
    $back = auth()->user()->isAnalis() ? route('predictions.index') : route('results.index');
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Hasil prediksi #{{ $p->pred_id }}</div>
        <h1>Nasabah {{ $p->customer_id ?? 'tanpa ID' }}</h1>
        <p>{{ $p->predicted_at->translatedFormat('j F Y, H:i') }} WITA · {{ $p->source === 'csv' ? 'CSV batch' : 'Form input manual' }} · oleh {{ $p->user?->name }}</p>
    </div>
    <div class="page-actions"><a class="btn btn-ghost" href="{{ $back }}">← Kembali</a></div>
</div>
<div class="grid grid-pred">
    <section class="panel">
        <div class="panel-head"><h2>Data masukan</h2></div>
        <div class="table-wrap">
            <table class="table-compact">
                <thead><tr><th>Atribut</th><th>Kolom</th><th class="num">Nilai</th></tr></thead>
                <tbody>
                @foreach ($fields as $k => $f)
                    <tr><td>{{ $f['label'] }}</td><td class="mono faint">{{ $k }}</td><td class="num mono">{{ $raw[$k] ?? '(kosong)' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
    <div class="stack">
        <section class="panel">
            <div class="panel-body">
                <div class="result-pair" style="margin-top:0">
                    <div class="result-box"><div class="k">Klasifikasi</div><div class="v">■ {{ $p->predicted_label ? 'Churn' : 'Tidak churn' }}</div></div>
                    <div class="result-box"><div class="k">Probabilitas</div><div class="v">{{ number_format($p->churn_probability, 3, ',', '.') }}</div></div>
                </div>
                <div class="row-between" style="margin-top:14px"><span class="muted">Tingkat risiko</span><b>{{ $p->riskLabel() }}</b></div>
                <div class="meter thick"><i style="width: {{ round($p->churn_probability * 100, 1) }}%"></i></div>
                <div class="row-between" style="margin-top:10px"><span class="muted">Model</span><span>{{ $p->model?->label() }}</span></div>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Hasil preprocessing</h2></div>
            <div class="panel-body">
                <ul class="derived">
                    <li><span>gender dipakai</span><span>{{ $raw['gender'] ?? 'Unknown' }}</span></li>
                    <li><span>occupation dipakai</span><span>{{ $raw['occupation'] ?? 'Unknown' }}</span></li>
                    <li><span>dependents</span><span>{{ $der['dependents'] ?? '–' }}{{ ($raw['dependents'] ?? null) === null ? ' (median)' : '' }}</span></li>
                    <li><span>city</span><span>{{ $der['city'] ?? '–' }}{{ ($raw['city'] ?? null) === null ? ' (median)' : '' }}</span></li>
                    <li><span>days_since_last_transaction</span><span>{{ $der['days_since_last_transaction'] ?? '–' }}{{ empty($raw['last_transaction']) ? ' (tanpa transaksi)' : '' }}</span></li>
                </ul>
            </div>
        </section>
    </div>
</div>
@endsection
