@extends('layouts.app')
@section('title', 'Dataset')
@php $fmt = fn ($x) => number_format($x, 0, ',', '.'); @endphp

@section('content')
<form id="upload-form" method="POST" action="{{ route('datasets.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="page-head">
        <div>
            <h1>Dataset</h1>
            <p>Manajemen dan pemilihan berkas data nasabah untuk proses klasifikasi.</p>
        </div>
        <div class="page-actions">
            <label class="btn" for="file-input">+ Upload CSV</label>
        </div>
    </div>

    <label class="dropzone" id="dropzone" for="file-input">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M12 18v-6m0 0-2.5 2.5M12 12l2.5 2.5"/></svg>
        <b>Area Upload File CSV</b>
        <span class="muted">Seret dan lepas berkas CSV ke area ini, atau klik tombol Upload CSV di atas</span>
        <span class="chosen" id="chosen" hidden></span>
        <small>Format didukung: .csv &nbsp;|&nbsp; Maksimal ukuran: 25 MB &nbsp;|&nbsp; 21 kolom sesuai churn_prediction.csv</small>
    </label>
    <input class="sr-only" type="file" id="file-input" name="file" accept=".csv,text/csv">
</form>

<section class="panel" style="margin-top:28px">
    <div class="panel-head">
        <h2>Daftar Dataset</h2>
        <span class="muted" style="font-size:13px">Total: {{ $total }} berkas tersedia</span>
    </div>
    @if ($datasets->count())
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nama file</th><th class="num">Jumlah data</th><th>Tanggal upload</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                @foreach ($datasets as $d)
                    <tr>
                        <td><a class="cell-file" href="{{ route('datasets.index', ['lihat' => $d->dataset_id]) }}" style="text-decoration:none">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg>
                            <span>{{ $d->file_name }}</span></a></td>
                        <td class="num">{{ $fmt($d->total_rows) }} baris</td>
                        <td class="tabular">{{ $d->uploaded_at->format('d/m/Y H:i') }}</td>
                        <td>@if ($d->is_active)<span class="badge badge-solid">Aktif</span>@else<span class="badge">Siap</span>@endif</td>
                        <td>
                            <div class="actions">
                                <form method="POST" action="{{ route('datasets.select', $d) }}">@csrf<button class="btn btn-outline btn-sm" @disabled($d->is_active)>Pilih</button></form>
                                <form method="POST" action="{{ route('datasets.destroy', $d) }}" onsubmit="return confirm('Hapus dataset {{ $d->file_name }} beserta seluruh barisnya?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Hapus</button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="panel-foot">
            <span>Menampilkan {{ $datasets->firstItem() }}–{{ $datasets->lastItem() }} dari {{ $datasets->total() }} dataset</span>
            {{ $datasets->links() }}
        </div>
    @else
        <div class="empty">Belum ada dataset. Unggah churn_prediction.csv untuk memulai.</div>
    @endif
</section>

@if ($shown && $summary)
@php $s = $summary; $c1 = $s['churn'][1]; $c0 = $s['churn'][0]; $tot = max(1, $c0 + $c1); @endphp
<section class="panel" style="margin-top:28px">
    <div class="panel-head">
        <h2>Ringkasan Dataset <small class="mono">{{ $shown->file_name }}</small></h2>
        @if ($shown->is_active)<span class="badge badge-solid">Aktif</span>@endif
    </div>
    <div class="panel-body">
        <div class="grid grid-3">
            <div class="metric-tile"><div class="k">Jumlah baris</div><div class="v">{{ $fmt($s['total_rows']) }}</div></div>
            <div class="metric-tile"><div class="k">Jumlah kolom</div><div class="v">{{ $s['total_columns'] }}</div></div>
            <div class="metric-tile"><div class="k">Distribusi churn (0 : 1)</div>
                <div class="v">{{ number_format($c0 / $tot * 100, 1, ',', '.') }}% : {{ number_format($c1 / $tot * 100, 1, ',', '.') }}%</div>
                <div class="meter thick" style="margin-top:8px"><i style="width: {{ round($c1 / $tot * 100, 2) }}%"></i></div>
                <div class="muted" style="font-size:12px;margin-top:4px">{{ $fmt($c0) }} tidak churn · {{ $fmt($c1) }} churn</div>
            </div>
        </div>

        <h3 style="font-size:15px;margin:26px 0 10px">Tipe kolom dan missing value</h3>
        <div class="table-wrap" style="border:1px solid var(--line)">
            <table class="table-compact">
                <thead><tr><th>#</th><th>Kolom</th><th>Tipe</th><th class="num">Missing value</th><th>Catatan</th></tr></thead>
                <tbody>
                @foreach (\App\Services\ChurnSchema::DATASET_COLUMNS as $i => $col)
                    @php $m = $s['missing_all'][$col]; @endphp
                    <tr>
                        <td class="faint">{{ $i + 1 }}</td>
                        <td class="mono">{{ $col }}</td>
                        <td class="mono faint">{{ $s['types'][$col] }}</td>
                        <td class="num">{!! $m ? '<b>'.$fmt($m).'</b>' : '0' !!}</td>
                        <td class="muted" style="font-size:13px">
                            @if ($col === 'last_transaction' && $m) "NaT": nasabah tanpa transaksi pada periode pengamatan
                            @elseif ($col === 'churn') Target klasifikasi (1 = churn)
                            @elseif (in_array($col, ['customer_id', 'branch_code'])) Identifier, tidak dipakai pemodelan
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('file-input'), zone = document.getElementById('dropzone'),
        chosen = document.getElementById('chosen'), form = document.getElementById('upload-form');
    function send() {
        if (!input.files.length) return;
        chosen.hidden = false;
        chosen.textContent = 'Mengunggah ' + input.files[0].name + ' …';
        form.submit();
    }
    input.addEventListener('change', send);
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.remove('is-over'); }); });
    zone.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; send(); } });
})();
</script>
@endpush
