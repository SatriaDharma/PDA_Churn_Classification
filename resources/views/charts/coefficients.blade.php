{{-- Koefisien Logistic Regression dengan tanda (TC-28). $scores: [['feature'=>..., 'value'=>beta], ...] --}}
@php
    $items = collect($scores)->sortByDesc(fn ($s) => abs($s['value']))->values();
    $max = max(0.0001, $items->max(fn ($s) => abs($s['value'])));
    $rowH = 22; $W = 620; $L = 230; $R = 16; $mid = $L + ($W - $L - $R) / 2; $half = ($W - $L - $R) / 2 - 46;
    $H = $items->count() * $rowH + 26;
@endphp
<svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Koefisien Logistic Regression">
    <text x="{{ $mid - 8 }}" y="12" text-anchor="end" font-size="11" fill="#61616b">← menurunkan peluang churn</text>
    <text x="{{ $mid + 8 }}" y="12" font-size="11" fill="#61616b">menaikkan peluang churn →</text>
    <line x1="{{ $mid }}" x2="{{ $mid }}" y1="18" y2="{{ $H }}" stroke="#111114"/>
    @foreach ($items as $i => $it)
        @php
            $y = $i * $rowH + 20; $v = $it['value']; $w = $half * abs($v) / $max;
            $x = $v >= 0 ? $mid : $mid - $w;
        @endphp
        <text x="{{ $L - 10 }}" y="{{ $y + 14 }}" text-anchor="end" font-size="12.5">{{ $it['feature'] }}</text>
        <rect x="{{ round($x, 2) }}" y="{{ $y + 3 }}" width="{{ max(1, round($w, 2)) }}" height="{{ $rowH - 8 }}" fill="{{ $v >= 0 ? '#111114' : '#ffffff' }}" stroke="#111114"/>
        <text x="{{ $v >= 0 ? $mid + $w + 5 : $mid - $w - 5 }}" y="{{ $y + 14 }}" font-size="12" text-anchor="{{ $v >= 0 ? 'start' : 'end' }}" style="font-variant-numeric:tabular-nums">{{ \App\Services\EvaluationReport::f($v, 3, true) }}</text>
    @endforeach
</svg>
