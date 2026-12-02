<?php

namespace App\Services\Prediction;

use App\Models\MlModel;
use App\Services\ChurnSchema;

/**
 * Inferensi Random Forest S4 langsung di PHP.
 *
 * - Preprocessing memakai artefak tersimpan (Tabel 3.9): nilai imputasi, reference_date,
 *   max_days, urutan kolom fitur, serta mean dan std StandardScaler (scaler.pkl).
 * - Hutan disimpan sebagai array datar hasil ekspor model_terbaik.pkl:
 *   [ambang atau peluang kelas 1: f64 × n][anak kanan: i32 × n][indeks fitur: i8 × n];
 *   anak kiri selalu simpul i + 1, dan fitur -1 menandai daun.
 * - Seperti scikit-learn, masukan pohon diubah ke float32 sebelum dibandingkan dengan ambang.
 */
class PhpForestPredictor implements ChurnPredictor
{
    private ?MlModel $model = null;
    private ?string $bin = null;
    private array $roots = [];
    private int $n = 0;
    private array $scaler = [];

    public function model(): MlModel
    {
        if ($this->model) {
            return $this->model;
        }
        $model = MlModel::best();
        $forest = storage_path('app/artefak/s4_forest.bin');
        $scaler = storage_path('app/artefak/scaler.json');
        if (! $model || ! $model->preprocessingRun || ! is_file($forest) || ! is_file($scaler)) {
            throw new ModelUnavailableException('Model belum tersedia. Latih dan simpan model terlebih dahulu sebelum menjalankan prediksi.');
        }

        return $this->model = $model;
    }

    public function predict(array $rows): array
    {
        $model = $this->model();
        $this->load();
        $run = $model->preprocessingRun;
        $threshold = (float) ($model->hyperparameters['threshold'] ?? 0.5);

        $out = [];
        foreach ($rows as $i => $row) {
            [$vector, $derived] = $this->transform($row, $run);
            $p = $this->proba($vector);
            $out[$i] = ['probability' => $p, 'label' => $p >= $threshold ? 1 : 0, 'derived' => $derived];
        }

        return $out;
    }

    /** Langkah subbab 3.2.2–3.2.6 dengan nilai yang disimpan saat pelatihan. */
    public function transform(array $c, $run): array
    {
        $fill = $run->median_values;
        $g = $c['gender'] ?? null;
        $o = $c['occupation'] ?? null;
        $g = $g === null ? 'Unknown' : $g;
        $o = $o === null ? 'Unknown' : $o;

        $v = [
            'vintage' => $c['vintage'],
            'age' => $c['age'],
            'dependents' => $c['dependents'] ?? $fill['dependents'],
            'city' => $c['city'] ?? $fill['city'],
            'customer_nw_category' => $c['customer_nw_category'],
        ];
        foreach (ChurnSchema::MONEY_COLUMNS as $k) {
            $v[$k] = $c[$k];
        }
        $ref = $run->reference_date->format('Y-m-d');
        $v['days_since_last_transaction'] = empty($c['last_transaction'])
            ? (int) $run->max_days + 30
            : (int) ((strtotime($ref.' UTC') - strtotime($c['last_transaction'].' UTC')) / 86400);
        $v['gender_Male'] = $g === 'Male' ? 1 : 0;
        $v['gender_Unknown'] = $g === 'Unknown' ? 1 : 0;
        foreach (ChurnSchema::OCCUPATIONS as $k) {
            $v['occupation_'.$k] = $o === $k ? 1 : 0;
        }

        $vector = [];
        foreach ($run->feature_columns as $j => $name) {
            $ni = array_search($name, $this->scaler['columns'], true);
            $vector[$j] = $ni !== false
                ? ($v[$name] - $this->scaler['mean'][$ni]) / $this->scaler['scale'][$ni]
                : (float) $v[$name];
        }

        return [$vector, $v];
    }

    private function load(): void
    {
        if ($this->bin !== null) {
            return;
        }
        $this->scaler = json_decode(file_get_contents(storage_path('app/artefak/scaler.json')), true);
        $meta = json_decode(file_get_contents(storage_path('app/artefak/s4_forest.json')), true);
        $this->roots = $meta['roots'];
        $this->n = $meta['n_nodes'];
        $this->bin = file_get_contents(storage_path('app/artefak/s4_forest.bin'));
        if (strlen($this->bin) !== $this->n * 13) {
            throw new ModelUnavailableException('Berkas model rusak atau tidak lengkap.');
        }
    }

    private function proba(array $vector): float
    {
        // float32, mengikuti check_array(dtype=np.float32) pada pohon scikit-learn
        $x = [];
        foreach ($vector as $j => $val) {
            $x[$j] = unpack('g', pack('g', $val))[1];
        }
        $bin = $this->bin;
        $rOff = $this->n * 8;
        $fOff = $this->n * 12;
        $sum = 0.0;
        foreach ($this->roots as $i) {
            while (true) {
                $f = ord($bin[$fOff + $i]);
                if ($f === 255) { // -1 sebagai int8 = daun
                    break;
                }
                $a = unpack('e', $bin, $i * 8)[1];
                if ($x[$f] <= $a) {
                    $i++;
                } else {
                    $i = unpack('V', $bin, $rOff + $i * 4)[1];
                }
            }
            $sum += unpack('e', $bin, $i * 8)[1];
        }

        return $sum / count($this->roots);
    }
}
