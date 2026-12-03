<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Services\DatasetImporter;
use App\Services\DatasetSummary;
use Illuminate\Http\Request;

class DatasetController extends Controller
{
    public function index(Request $request, DatasetSummary $summaries)
    {
        $datasets = Dataset::orderByDesc('uploaded_at')->orderByDesc('dataset_id')->paginate(8);
        $shown = $request->integer('lihat') ? Dataset::find($request->integer('lihat')) : Dataset::active();

        return view('datasets.index', [
            'datasets' => $datasets,
            'shown' => $shown,
            'summary' => $shown ? $summaries->for($shown) : null,
            'total' => Dataset::count(),
        ]);
    }

    public function store(Request $request, DatasetImporter $importer)
    {
        @set_time_limit(300);
        $result = $importer->import($request->file('file'), $request->user());
        if (! $result['ok']) {
            return back()->with('error', $result['message'])->with('error_list', $result['list'] ?? []);
        }
        $d = $result['dataset'];

        return redirect()->route('datasets.index')
            ->with('success', 'Unggah berhasil: '.$d->file_name.' ('.number_format($d->total_rows, 0, ',', '.').' baris) tercantum pada Daftar Dataset dan dipilih sebagai dataset aktif.');
    }

    public function select(Dataset $dataset)
    {
        Dataset::query()->update(['is_active' => false]);
        $dataset->update(['is_active' => true]);

        return redirect()->route('datasets.index')->with('success', 'Dataset '.$dataset->file_name.' dipilih sebagai dataset aktif.');
    }

    public function destroy(Dataset $dataset)
    {
        $name = $dataset->file_name;
        $dataset->delete();

        return redirect()->route('datasets.index')->with('success', 'Dataset '.$name.' dihapus beserta datanya.');
    }
}
