{{-- Kurva ROC beberapa skenario dalam satu grafik (TC-27). $curves: [kode => ['points'=>[[fpr,tpr],...], 'auc'=>float, 'label'=>string]] --}}
@php
    $W = 560; $H = 440; $L = 58; $R = 18; $T = 18; $B = 56;
    $pw = $W - $L - $R; $ph = $H - $T - $B;
    $sx = fn ($x) => round($L + $x * $pw, 2);
    $sy = fn ($y) => round($T + (1 - $y) * $ph, 2);
    $style = [
        'S1' => ['#f59e0b', '6 5', 2.2],
        'S2' => ['#0ea5e9', '', 2.2],
        'S3' => ['#7c3aed', '8 5', 2.2],
        'S4' => ['#e11d48', '', 3],
    ];
@endphp
<figure style="margin:0">
    <svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-labelledby="roc-title-{{ $id ?? 'x' }}">
        <title id="roc-title-{{ $id ?? 'x' }}">Kurva ROC {{ implode(', ', array_keys($curves)) }} pada data uji</title>
        @foreach ([0, 0.2, 0.4, 0.6, 0.8, 1] as $t)
            <line x1="{{ $sx(0) }}" x2="{{ $sx(1) }}" y1="{{ $sy($t) }}" y2="{{ $sy($t) }}" stroke="#e6e9f7"/>
            <line y1="{{ $sy(0) }}" y2="{{ $sy(1) }}" x1="{{ $sx($t) }}" x2="{{ $sx($t) }}" stroke="#e6e9f7"/>
            <text x="{{ $L - 10 }}" y="{{ $sy($t) + 4 }}" text-anchor="end" font-size="12">{{ number_format($t, 1, ',', '') }}</text>
            <text x="{{ $sx($t) }}" y="{{ $H - $B + 20 }}" text-anchor="middle" font-size="12">{{ number_format($t, 1, ',', '') }}</text>
        @endforeach
        <rect x="{{ $L }}" y="{{ $T }}" width="{{ $pw }}" height="{{ $ph }}" fill="none" stroke="#c4c9e6"/>
        <line x1="{{ $sx(0) }}" y1="{{ $sy(0) }}" x2="{{ $sx(1) }}" y2="{{ $sy(1) }}" stroke="#9aa0c7" stroke-dasharray="2 4"/>
        <text x="{{ $sx(0.62) }}" y="{{ $sy(0.55) }}" font-size="11" fill="#8d8d97" transform="rotate(-38 {{ $sx(0.62) }} {{ $sy(0.55) }})">tebakan acak (AUC 0,5)</text>
        @foreach ($curves as $code => $c)
            @php
                $pts = $c['points'];
                if ($pts[0] !== [0, 0] && $pts[0] !== [0.0, 0.0]) { array_unshift($pts, [0, 0]); }
                $d = collect($pts)->map(fn ($p, $i) => ($i ? 'L' : 'M').$sx($p[0]).' '.$sy($p[1]))->implode(' ');
                [$col, $dash, $w] = $style[$code] ?? ['#4f46e5', '', 2];
            @endphp
            <path d="{{ $d }}" fill="none" stroke="{{ $col }}" stroke-width="{{ $w }}" @if ($dash) stroke-dasharray="{{ $dash }}" @endif stroke-linejoin="round"/>
        @endforeach
        <text x="{{ $L + $pw / 2 }}" y="{{ $H - 12 }}" text-anchor="middle" font-size="13">False Positive Rate</text>
        <text x="16" y="{{ $T + $ph / 2 }}" text-anchor="middle" font-size="13" transform="rotate(-90 16 {{ $T + $ph / 2 }})">True Positive Rate (recall)</text>
    </svg>
    <figcaption class="legend" style="margin-top:8px">
        @foreach ($curves as $code => $c)
            @php [$col, $dash, $w] = $style[$code] ?? ['#4f46e5', '', 2]; @endphp
            <span><i style="border-top: {{ $w }}px {{ $dash ? 'dashed' : 'solid' }} {{ $col }}"></i>{{ $c['label'] }} · AUC {{ \App\Services\EvaluationReport::f($c['auc']) }}</span>
        @endforeach
    </figcaption>
</figure>
