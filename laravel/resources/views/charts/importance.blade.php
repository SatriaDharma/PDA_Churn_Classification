{{-- Feature importance Random Forest, terurut menurun (TC-28). $scores: [['feature'=>..., 'value'=>...], ...] --}}
@php
    $items = collect($scores)->sortByDesc('value')->values();
    $max = max(0.0001, $items->max('value'));
    $rowH = 22; $L = 230; $W = 620; $R = 64;
    $H = $items->count() * $rowH + 10;
@endphp
<svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Feature importance Random Forest">
    @foreach ($items as $i => $it)
        @php $y = $i * $rowH + 4; $w = ($W - $L - $R) * $it['value'] / $max; @endphp
        <text x="{{ $L - 10 }}" y="{{ $y + 14 }}" text-anchor="end" font-size="12.5">{{ $it['feature'] }}</text>
        <rect x="{{ $L }}" y="{{ $y + 3 }}" width="{{ max(1, round($w, 2)) }}" height="{{ $rowH - 8 }}" fill="{{ $i < 5 ? '#7c3aed' : '#b7a6ee' }}" rx="3"/>
        <text x="{{ $L + $w + 6 }}" y="{{ $y + 14 }}" font-size="12" style="font-variant-numeric:tabular-nums">{{ \App\Services\EvaluationReport::f($it['value']) }}</text>
    @endforeach
</svg>
