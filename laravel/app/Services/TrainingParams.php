<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Isian halaman Model Training = ruang pencarian random search (bukan satu nilai tetap).
 * Struktur payload sama dengan app/ml/konfigurasi.py::RUANG_PENCARIAN di layanan ML,
 * sehingga notebook, kode .py, dan sistem memakai definisi hyperparameter yang sama.
 */
class TrainingParams
{
    /** Nilai awal formulir = RUANG_PENCARIAN dan N_ITER pada notebook. */
    public static function defaults(): array
    {
        return [
            'n_iter' => '20',
            'lr_c_min' => '0.001',
            'lr_c_max' => '100',
            'lr_max_iter' => '100',
            'rf_n_estimators' => '50, 100, 150',
            'rf_max_depth' => 'None, 10, 15, 20, 30',
            'rf_leaf_min' => '3',
            'rf_leaf_max' => '20',
            'rf_max_features' => 'sqrt, log2, 0.3',
        ];
    }

    /** @return array payload untuk POST /train (params) */
    public static function fromRequest(Request $request): array
    {
        $in = $request->only(array_keys(self::defaults()));
        $err = [];

        $int = function (string $key, string $label, int $min, int $max) use ($in, &$err): ?int {
            $v = trim((string) ($in[$key] ?? ''));
            if (! preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
                $err[$key] = "$label harus bilangan bulat antara $min dan $max.";

                return null;
            }

            return (int) $v;
        };
        $num = function (string $key, string $label) use ($in, &$err): ?float {
            $v = str_replace(',', '.', trim((string) ($in[$key] ?? '')));
            if (! is_numeric($v) || (float) $v <= 0 || (float) $v > 1000) {
                $err[$key] = "$label harus berupa angka lebih dari 0 dan paling besar 1000.";

                return null;
            }

            return (float) $v;
        };
        $list = fn (string $key) => array_values(array_filter(array_map('trim', explode(',', str_replace(';', ',', (string) ($in[$key] ?? '')))), fn ($x) => $x !== ''));

        $nIter = $int('n_iter', 'Jumlah kandidat (n_iter)', 1, 100);
        $cMin = $num('lr_c_min', 'C minimum');
        $cMax = $num('lr_c_max', 'C maksimum');
        if ($cMin !== null && $cMax !== null && $cMin > $cMax) {
            $err['lr_c_min'] = 'C minimum tidak boleh lebih besar dari C maksimum.';
        }
        $lrIter = $int('lr_max_iter', 'max_iter Logistic Regression', 10, 1000);

        $trees = [];
        foreach ($list('rf_n_estimators') as $x) {
            if (! preg_match('/^\d+$/', $x) || (int) $x < 1 || (int) $x > 1000) {
                $err['rf_n_estimators'] = 'n_estimators harus daftar bilangan bulat 1–1000, dipisahkan koma (contoh: 50, 100, 150).';
                break;
            }
            $trees[] = (int) $x;
        }
        if (! $trees && ! isset($err['rf_n_estimators'])) {
            $err['rf_n_estimators'] = 'Isi minimal satu nilai n_estimators.';
        }

        $depth = [];
        foreach ($list('rf_max_depth') as $x) {
            if (preg_match('/^(none|null|kosong)$/i', $x)) {
                $depth[] = null;
            } elseif (preg_match('/^\d+$/', $x) && (int) $x >= 1 && (int) $x <= 100) {
                $depth[] = (int) $x;
            } else {
                $err['rf_max_depth'] = 'max_depth harus daftar bilangan bulat 1–100 atau None, dipisahkan koma (contoh: None, 10, 20).';
                break;
            }
        }
        if (! $depth && ! isset($err['rf_max_depth'])) {
            $err['rf_max_depth'] = 'Isi minimal satu nilai max_depth (None berarti pohon tumbuh penuh).';
        }

        $leafMin = $int('rf_leaf_min', 'min_samples_leaf minimum', 1, 200);
        $leafMax = $int('rf_leaf_max', 'min_samples_leaf maksimum', 1, 200);
        if ($leafMin !== null && $leafMax !== null && $leafMin > $leafMax) {
            $err['rf_leaf_min'] = 'min_samples_leaf minimum tidak boleh lebih besar dari maksimum.';
        }

        $feat = [];
        foreach ($list('rf_max_features') as $x) {
            $x = strtolower($x);
            if (in_array($x, ['sqrt', 'log2'], true)) {
                $feat[] = $x;
                continue;
            }
            if (is_numeric($x) && (float) $x > 0 && (float) $x <= 1) {
                $feat[] = (float) $x;
            } else {
                $err['rf_max_features'] = 'max_features harus berisi sqrt, log2, atau pecahan 0–1 bertitik desimal, dipisahkan koma (contoh: sqrt, log2, 0.3).';
                break;
            }
        }
        if (! $feat && ! isset($err['rf_max_features'])) {
            $err['rf_max_features'] = 'Isi minimal satu nilai max_features.';
        }

        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return [
            'n_iter' => $nIter,
            'lr' => ['c_min' => $cMin, 'c_max' => $cMax, 'max_iter' => $lrIter],
            'rf' => [
                'n_estimators' => array_values(array_unique($trees)),
                'max_depth' => array_values(array_unique($depth, SORT_REGULAR)),
                'min_samples_leaf_min' => $leafMin,
                'min_samples_leaf_max' => $leafMax,
                'max_features' => array_values(array_unique($feat, SORT_REGULAR)),
            ],
        ];
    }

    /** Mengubah payload tersimpan kembali ke isian formulir (untuk menampilkan pelatihan terakhir). */
    public static function toForm(array $p): array
    {
        $str = fn ($arr) => implode(', ', array_map(fn ($x) => $x === null ? 'None' : (string) $x, $arr));

        return [
            'n_iter' => (string) $p['n_iter'],
            'lr_c_min' => (string) $p['lr']['c_min'],
            'lr_c_max' => (string) $p['lr']['c_max'],
            'lr_max_iter' => (string) $p['lr']['max_iter'],
            'rf_n_estimators' => $str($p['rf']['n_estimators']),
            'rf_max_depth' => $str($p['rf']['max_depth']),
            'rf_leaf_min' => (string) $p['rf']['min_samples_leaf_min'],
            'rf_leaf_max' => (string) $p['rf']['min_samples_leaf_max'],
            'rf_max_features' => $str($p['rf']['max_features']),
        ];
    }
}
