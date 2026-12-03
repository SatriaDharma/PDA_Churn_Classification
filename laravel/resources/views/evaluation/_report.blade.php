{{-- Hasil evaluasi & perbandingan keempat skenario. Dipakai halaman Training (Analis) dan Evaluasi (Manajer). --}}
@php use App\Services\EvaluationReport as ER; @endphp

@if ($report['empty'])
    <div class="panel"><div class="empty">Belum ada model yang dievaluasi.</div></div>
@else
@php
    $rows = $report['rows'];
    $best = $report['best'];
    $smoteLabel = fn ($r) => $r['smote'] ? 'Ya' : 'Tidak';
@endphp

<section class="panel" aria-labelledby="h-metrik">
    <div class="panel-head plain">
        <h2 class="section-title" id="h-metrik">{{ $n ?? 2 }}. Hasil Evaluasi Model</h2>
        <div class="page-actions">
            <span class="badge badge-outline" title="Job di layanan ML: {{ $report['job']->job_id }}">Random search {{ $report['selection']['n_iter'] ?? '–' }} kandidat · CV {{ $report['selection']['k_fold'] ?? 5 }} lipatan</span>
            <span class="faint" style="font-size:13px">Data uji: {{ number_format($report['test_total'], 0, ',', '.') }} baris · split 80/20 stratified</span>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Skenario</th><th>Algoritma</th><th>SMOTE</th>
                <th class="num">Accuracy</th><th class="num">Precision</th><th class="num">Recall</th>
                <th class="num">F1-score</th><th class="num">ROC-AUC</th><th class="num">F1 CV (rata-rata ± std)</th><th>Kelayakan</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $r)
                @php $e = $r['eval']; @endphp
                <tr class="{{ $r['best'] ? 'is-best' : '' }}">
                    <td><b>{{ $r['code'] }}</b></td>
                    <td>{{ $r['algorithm'] }}</td>
                    <td>{{ $smoteLabel($r) }}</td>
                    <td class="num">{{ ER::f($e->accuracy) }}</td>
                    <td class="num">{{ ER::f($e->precision_score) }}</td>
                    <td class="num">{{ ER::f($e->recall) }}</td>
                    <td class="num"><b>{{ ER::f($e->f1_score) }}</b></td>
                    <td class="num">{{ ER::f($e->roc_auc) }}</td>
                    <td class="num">{{ ER::f($r['cv']['f1_mean'] ?? null) }} ± {{ ER::f($r['cv']['f1_std'] ?? null) }}</td>
                    <td>
                        @if ($r['best'])
                            <span class="badge badge-solid">Terbaik</span>
                        @elseif ($r['equivalent'])
                            <span class="badge badge-info" title="F1 CV berada dalam 1 standard error dari model teratas">Setara</span>
                        @elseif ($r['eligible'])
                            <span class="badge">Layak</span>
                        @else
                            <span class="badge badge-outline" title="ROC-AUC CV ≤ 0,5 atau F1 CV tidak melebihi model pembanding sederhana">Tidak layak</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="panel-foot">
        <span>
            Kelas positif: churn (1) · ambang 0,5 · tiga desimal. Pemilihan model memakai hasil cross-validation data latih, bukan data uji:
            layak jika ROC-AUC CV &gt; 0,5 dan F1 CV &gt; {{ ER::f($report['baseline_f1']) }} (model yang menebak semua nasabah churn);
            model dengan F1 CV dalam 1 standard error dari yang tertinggi dianggap setara
            @if (($report['selection']['batas_setara'] ?? null) !== null)(batas {{ ER::f($report['selection']['batas_setara'], 4) }})@endif,
            lalu dipilih yang recall CV-nya tertinggi, kemudian ROC-AUC CV, kemudian skenario yang lebih sederhana. Accuracy tidak dipakai sebagai penentu.
        </span>
        @if ($best)
            <b style="letter-spacing:.06em">MODEL TERBAIK: {{ strtoupper($best['code'].' – '.$best['algorithm'].($best['smote'] ? ' dengan SMOTE' : ' tanpa SMOTE')) }}</b>
        @else
            <b style="letter-spacing:.06em">TIDAK ADA MODEL YANG LAYAK</b>
        @endif
    </div>
</section>

<section class="panel" aria-labelledby="h-hp">
    <div class="panel-head plain">
        <h2 class="section-title" id="h-hp">Hyperparameter Terbaik Hasil Tuning</h2>
        <span class="faint" style="font-size:13px">Dipilih dari F1 CV tertinggi per skenario</span>
    </div>
    <div class="table-wrap">
        <table class="table-compact">
            <thead><tr><th>Skenario</th><th>Hyperparameter</th><th class="num">ROC-AUC CV</th><th class="num">Recall CV</th><th class="num">Waktu latih</th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php
                    $hp = collect($r['model']->hyperparameters)->except(['threshold', 'random_state'])
                        ->map(fn ($v, $k) => $k.' = '.($v === null ? 'None' : (is_float($v) ? ER::f($v, 4) : $v)))->implode(' · ');
                @endphp
                <tr>
                    <td><b>{{ $r['code'] }}</b></td>
                    <td class="mono" style="font-size:13px">{{ $hp }}</td>
                    <td class="num">{{ ER::f($r['cv']['roc_auc_mean'] ?? null) }}</td>
                    <td class="num">{{ ER::f($r['cv']['recall_mean'] ?? null) }}</td>
                    <td class="num">{{ $r['model']->training_seconds !== null ? number_format($r['model']->training_seconds, 1, ',', '.').' dtk' : '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="panel" aria-labelledby="h-grafik">
    <div class="panel-head plain">
        <h2 class="section-title" id="h-grafik">{{ ($n ?? 2) + 1 }}. Grafik Perbandingan Model</h2>
    </div>
    <div class="panel-body grid grid-2" style="align-items:start">
        <div>
            <h3 style="font-size:15px;margin-bottom:10px">Kurva ROC keempat skenario</h3>
            @include('charts.roc', ['id' => 'eval', 'curves' => $rows->mapWithKeys(fn ($r) => [$r['code'] => [
                'points' => $r['eval']->roc_curve ?? [[0, 0], [1, 1]],
                'auc' => $r['eval']->roc_auc,
                'label' => $r['code'].' '.($r['algorithm'] === 'Random Forest' ? 'RF' : 'LR').($r['smote'] ? ' + SMOTE' : ''),
            ]])->all()])
        </div>
        <div>
            <h3 style="font-size:15px;margin-bottom:10px">Pengaruh SMOTE (dengan SMOTE − tanpa SMOTE)</h3>
            <div class="table-wrap" style="border:1px solid var(--line)">
                <table class="table-compact">
                    <thead><tr><th>Algoritma</th><th class="num">Δ Precision</th><th class="num">Δ Recall</th><th class="num">Δ F1</th><th class="num">Δ ROC-AUC</th></tr></thead>
                    <tbody>
                    @foreach ($report['effect'] as $ef)
                        <tr>
                            <td>{{ $ef['algorithm'] }}<br><small class="muted">{{ $ef['label'] }}</small></td>
                            @foreach (['precision_score', 'recall', 'f1_score', 'roc_auc'] as $k)
                                <td class="num">{{ ER::f($ef['diff'][$k], 3, true) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted" style="font-size:13px;margin-top:10px">Selisih positif berarti SMOTE menaikkan metrik tersebut.</p>

            <h3 style="font-size:15px;margin:24px 0 10px">Pemeriksaan overfitting (F1-score kelas churn)</h3>
            <div class="table-wrap" style="border:1px solid var(--line)">
                <table class="table-compact">
                    <thead><tr><th>Skenario</th><th class="num">Latih</th><th class="num">Uji</th><th class="num">Selisih</th><th>Indikasi</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>{{ $r['code'] }}</td>
                            <td class="num">{{ ER::f($r['eval']->f1_train) }}</td>
                            <td class="num">{{ ER::f($r['eval']->f1_score) }}</td>
                            <td class="num">{{ ER::f($r['gap'], 3, true) }}</td>
                            <td>{{ $r['gap'] !== null && $r['gap'] > 0.10 ? 'Ya' : 'Tidak' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted" style="font-size:13px;margin-top:10px">Selisih &gt; 0,10 dinyatakan indikasi overfitting.</p>
        </div>
    </div>
</section>

<section class="panel" aria-labelledby="h-cm">
    <div class="panel-head plain">
        <h2 class="section-title" id="h-cm">{{ ($n ?? 2) + 2 }}. Confusion Matrix</h2>
        <span class="faint" style="font-size:13px">Baris = kondisi sebenarnya, kolom = hasil prediksi</span>
    </div>
    <div class="panel-body cm-grid">
        @foreach ($rows as $r)
            @php $c = $r['eval']->confusion_matrix; $tot = array_sum($c); @endphp
            <div class="cm">
                <h4>{{ $r['code'] }}<small>{{ $r['algorithm'] }} {{ $r['smote'] ? 'dengan' : 'tanpa' }} SMOTE</small></h4>
                <table>
                    <thead><tr><th></th><th>Prediksi churn</th><th>Prediksi tidak churn</th></tr></thead>
                    <tbody>
                    <tr><th>Churn</th><td class="hit"><b>{{ number_format($c['TP'], 0, ',', '.') }}</b><small>TP</small></td><td><b>{{ number_format($c['FN'], 0, ',', '.') }}</b><small>FN</small></td></tr>
                    <tr><th>Tidak churn</th><td><b>{{ number_format($c['FP'], 0, ',', '.') }}</b><small>FP</small></td><td class="hit"><b>{{ number_format($c['TN'], 0, ',', '.') }}</b><small>TN</small></td></tr>
                    </tbody>
                </table>
                <div class="sum">Jumlah keempat sel: {{ number_format($tot, 0, ',', '.') }}</div>
            </div>
        @endforeach
    </div>
</section>

<section class="panel" aria-labelledby="h-fitur">
    <div class="panel-head plain">
        <h2 class="section-title" id="h-fitur">{{ ($n ?? 2) + 3 }}. Kepentingan Fitur</h2>
    </div>
    <div class="panel-body grid grid-2" style="align-items:start">
        <div>
            @if ($report['importance'])
                @php $imp = $report['importance']; $scores = $imp->evaluation->feature_scores; @endphp
                <h3 style="font-size:15px">Feature importance Random Forest ({{ $imp->scenario }})</h3>
                <p class="muted" style="font-size:13px;margin:2px 0 12px">Terurut menurun · jumlah seluruh nilai: <b>{{ ER::f(array_sum(array_column($scores, 'value'))) }}</b> (pembulatan tiga desimal)</p>
                @include('charts.importance', ['scores' => $scores])
            @else
                <p class="muted">Feature importance belum tersedia.</p>
            @endif
        </div>
        <div>
            @if ($report['coef'])
                @php $co = $report['coef']; @endphp
                <h3 style="font-size:15px">Koefisien Logistic Regression ({{ $co->scenario }})</h3>
                <p class="muted" style="font-size:13px;margin:2px 0 12px">Terurut berdasarkan nilai mutlak · tanda + menaikkan, − menurunkan peluang churn</p>
                @include('charts.coefficients', ['scores' => $co->evaluation->feature_scores])
            @else
                <p class="muted">Koefisien belum tersedia.</p>
            @endif
        </div>
    </div>
    <div class="panel-foot">
        <span>Fitur numerik telah distandarisasi, sehingga besar koefisien sebanding antar fitur. Kolom saldo saling berkaitan erat, jadi koefisien satu kolom saldo sebaiknya tidak ditafsirkan terpisah.</span>
    </div>
</section>

@if ($report['split'])
@php $sp = $report['split']; $af = $report['train_after']; $fmt = fn ($x) => number_format($x, 0, ',', '.'); @endphp
<section class="panel" aria-labelledby="h-dist">
    <div class="panel-head plain"><h2 class="section-title" id="h-dist">{{ ($n ?? 2) + 4 }}. Distribusi Kelas Data Latih dan Data Uji</h2></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Data</th><th class="num">Kelas 0 (tidak churn)</th><th class="num">Kelas 1 (churn)</th><th class="num">Total</th><th class="num">Proporsi churn</th></tr></thead>
            <tbody>
            @foreach ([
                ['Data latih tanpa SMOTE (S1, S3)', $sp['train'][0], $sp['train'][1]],
                ['Data latih dengan SMOTE (S2, S4)', $af[0], $af[1]],
                ['Data uji (semua skenario)', $sp['test'][0], $sp['test'][1]],
            ] as [$label, $c0, $c1])
                <tr><td>{{ $label }}</td><td class="num">{{ $fmt($c0) }}</td><td class="num">{{ $fmt($c1) }}</td><td class="num">{{ $fmt($c0 + $c1) }}</td><td class="num">{{ number_format($c1 / max(1, $c0 + $c1) * 100, 1, ',', '.') }}%</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endif
