@extends('layouts.app')
@section('title', 'Hasil Evaluasi & Perbandingan')

@section('content')
<div class="page-head">
    <div>
        <h1>Hasil Evaluasi &amp; Perbandingan</h1>
        <p>Kinerja Logistic Regression dan Random Forest, tanpa dan dengan SMOTE, pada data uji yang sama.</p>
    </div>
    @if (! $report['empty'] && $report['best'])
        @php $b = $report['best']; @endphp
        <div class="page-actions"><span class="badge badge-solid">Model sistem: {{ $b['code'] }} {{ $b['algorithm'] }}{{ $b['smote'] ? ' + SMOTE' : '' }}</span></div>
    @endif
</div>

<div class="stack">
    @include('evaluation._report', ['report' => $report, 'n' => 1])
</div>
@endsection
