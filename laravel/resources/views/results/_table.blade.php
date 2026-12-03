{{-- Tabel Hasil Prediksi (dipakai Analis dan Manajer). --}}
@php $fmt = fn ($x) => number_format($x, 0, ',', '.'); @endphp
<section class="panel" id="tabel-hasil">
    <div class="panel-head">
        <h2>Tabel Hasil Prediksi <span class="badge" style="margin-left:8px">Total: {{ $fmt($predictions->total()) }} catatan</span></h2>
        <div class="page-actions">
            @if ($batch)
                <a class="btn btn-ghost btn-sm" href="{{ request()->url() }}">Tampilkan semua</a>
            @endif
            <a class="btn btn-ghost" href="{{ route('results.export', array_filter(['batch' => $batch])) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m0 0-5-5m5 5 5-5M4 21h16"/></svg>
                Ekspor CSV
            </a>
        </div>
    </div>
    @if ($batch)
        <div style="padding:10px 24px;border-bottom:1px solid var(--line);font-size:13px" class="muted">Menampilkan satu unggahan batch <span class="mono">{{ $batch }}</span>. Ekspor CSV mengikuti filter ini.</div>
    @endif
    @if ($predictions->count())
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Customer ID</th><th>Prediksi</th><th class="num">Probabilitas churn</th><th>Status ambang batas</th><th>Sumber</th><th>Waktu</th><th class="center">Aksi</th></tr></thead>
                <tbody>
                @foreach ($predictions as $i => $p)
                    <tr>
                        <td class="tabular">{{ str_pad($predictions->firstItem() + $i, 2, '0', STR_PAD_LEFT) }}</td>
                        <td class="mono">{{ $p->customer_id ?? '–' }}</td>
                        <td>@if ($p->predicted_label)<span class="badge badge-churn">Churn</span>@else<span class="badge badge-stay">Tidak churn</span>@endif</td>
                        <td class="num">{{ number_format($p->churn_probability, 3, ',', '.') }}</td>
                        <td class="nowrap">{{ $p->predicted_label ? '≥' : '<' }} 0,50 ({{ $p->riskLabel() }})</td>
                        <td class="nowrap">{{ $p->source === 'csv' ? 'CSV batch' : 'Form' }}</td>
                        <td class="mono nowrap" style="font-size:13px">{{ $p->predicted_at->format('d/m/Y H:i') }}</td>
                        <td class="center"><a href="{{ route('results.show', $p) }}" style="font-size:13px">Detail</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="panel-foot">
            <span>Menampilkan {{ $predictions->firstItem() }}–{{ $predictions->lastItem() }} dari {{ $fmt($predictions->total()) }} data hasil prediksi</span>
            {{ $predictions->fragment('tabel-hasil')->links() }}
        </div>
    @else
        <div class="empty">Belum ada hasil prediksi.</div>
    @endif
</section>
