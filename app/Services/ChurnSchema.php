<?php

namespace App\Services;

/**
 * Skema atribut churn_prediction.csv (subbab 3.1.2) beserta aturan validasi
 * isian prediksi (equivalence partitioning + boundary value analysis, subbab 3.5.2.2).
 */
class ChurnSchema
{
    public const OCCUPATIONS = ['company', 'retired', 'salaried', 'self_employed', 'student'];
    public const GENDERS = ['Male', 'Female'];

    /** 21 kolom dataset asli, sesuai urutan file Kaggle. */
    public const DATASET_COLUMNS = [
        'customer_id', 'vintage', 'age', 'gender', 'dependents', 'occupation', 'city',
        'customer_nw_category', 'branch_code', 'current_balance', 'previous_month_end_balance',
        'average_monthly_balance_prevQ', 'average_monthly_balance_prevQ2', 'current_month_credit',
        'previous_month_credit', 'current_month_debit', 'previous_month_debit',
        'current_month_balance', 'previous_month_balance', 'churn', 'last_transaction',
    ];

    public const MONEY_COLUMNS = [
        'current_balance', 'previous_month_end_balance', 'average_monthly_balance_prevQ',
        'average_monthly_balance_prevQ2', 'current_month_credit', 'previous_month_credit',
        'current_month_debit', 'previous_month_debit', 'current_month_balance', 'previous_month_balance',
    ];

    /**
     * Isian form / kolom template prediksi (20 atribut, tanpa churn).
     * kind: id | int | num | cat | date
     */
    public static function fields(): array
    {
        $bal = ['min' => -1000000, 'max' => 10000000, 'step' => 0.01];
        $flow = ['min' => 0, 'max' => 20000000, 'step' => 0.01];

        return [
            'customer_id' => ['label' => 'ID nasabah', 'kind' => 'id', 'req' => false, 'group' => 'identitas'],
            'vintage' => ['label' => 'Lama menjadi nasabah (hari)', 'kind' => 'int', 'req' => true, 'min' => 0, 'max' => 3000, 'step' => 1, 'group' => 'relasi'],
            'age' => ['label' => 'Usia (tahun)', 'kind' => 'int', 'req' => true, 'min' => 1, 'max' => 100, 'step' => 1, 'group' => 'demografi'],
            'gender' => ['label' => 'Jenis kelamin', 'kind' => 'cat', 'req' => false, 'options' => self::GENDERS, 'group' => 'demografi'],
            'dependents' => ['label' => 'Jumlah tanggungan', 'kind' => 'int', 'req' => false, 'min' => 0, 'max' => 60, 'step' => 1, 'group' => 'demografi'],
            'occupation' => ['label' => 'Pekerjaan', 'kind' => 'cat', 'req' => false, 'options' => self::OCCUPATIONS, 'group' => 'demografi'],
            'city' => ['label' => 'Kode kota', 'kind' => 'int', 'req' => false, 'min' => 0, 'max' => 1649, 'step' => 1, 'group' => 'demografi'],
            'customer_nw_category' => ['label' => 'Kategori net worth', 'kind' => 'int', 'req' => true, 'min' => 1, 'max' => 3, 'step' => 1, 'group' => 'relasi'],
            'branch_code' => ['label' => 'Kode cabang', 'kind' => 'id', 'req' => false, 'group' => 'relasi'],
            'current_balance' => ['label' => 'Saldo saat ini', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'previous_month_end_balance' => ['label' => 'Saldo akhir bulan lalu', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'average_monthly_balance_prevQ' => ['label' => 'Rata-rata saldo bulanan kuartal lalu', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'average_monthly_balance_prevQ2' => ['label' => 'Rata-rata saldo bulanan 2 kuartal lalu', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'current_month_credit' => ['label' => 'Kredit bulan ini', 'kind' => 'num', 'req' => true, 'group' => 'transaksi'] + $flow,
            'previous_month_credit' => ['label' => 'Kredit bulan lalu', 'kind' => 'num', 'req' => true, 'group' => 'transaksi'] + $flow,
            'current_month_debit' => ['label' => 'Debit bulan ini', 'kind' => 'num', 'req' => true, 'group' => 'transaksi'] + $flow,
            'previous_month_debit' => ['label' => 'Debit bulan lalu', 'kind' => 'num', 'req' => true, 'group' => 'transaksi'] + $flow,
            'current_month_balance' => ['label' => 'Saldo rata-rata bulan ini', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'previous_month_balance' => ['label' => 'Saldo rata-rata bulan lalu', 'kind' => 'num', 'req' => true, 'group' => 'saldo'] + $bal,
            'last_transaction' => ['label' => 'Tanggal transaksi terakhir', 'kind' => 'date', 'req' => false, 'min' => '2018-12-31', 'max' => '2019-12-31', 'group' => 'transaksi'],
        ];
    }

    public static function groups(): array
    {
        return [
            'identitas' => 'Identitas',
            'demografi' => 'Data demografis',
            'relasi' => 'Hubungan dengan bank',
            'saldo' => 'Saldo',
            'transaksi' => 'Transaksi',
        ];
    }

    /** Kolom wajib pada CSV prediksi batch: semua isian selain kolom identitas. */
    public static function templateColumns(): array
    {
        return array_keys(self::fields());
    }

    public static function requiredBatchColumns(): array
    {
        return array_keys(array_filter(self::fields(), fn ($f) => $f['kind'] !== 'id'));
    }

    public static function isBlank(mixed $v): bool
    {
        if ($v === null) {
            return true;
        }
        $s = trim((string) $v);

        return $s === '' || preg_match('/^(nan|nat|null|none)$/i', $s) === 1;
    }

    public static function fmt(float|int $x, int $dec = 2): string
    {
        $s = number_format($x, $dec, ',', '.');

        return $dec > 0 ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    /**
     * Validasi satu baris mentah.
     *
     * @return array{errors: array<string,string>, warnings: string[], clean: array<string,mixed>}
     */
    public static function validate(array $raw): array
    {
        $errors = [];
        $warnings = [];
        $clean = [];

        foreach (self::fields() as $k => $f) {
            $v = $raw[$k] ?? null;
            if ($f['kind'] === 'id') {
                $clean[$k] = self::isBlank($v) ? null : trim((string) $v);
                continue;
            }
            if (self::isBlank($v)) {
                if ($f['req']) {
                    $errors[$k] = $f['label'].' wajib diisi.';
                }
                $clean[$k] = null;
                continue;
            }
            $s = trim((string) $v);

            if ($f['kind'] === 'cat') {
                $hit = null;
                foreach ($f['options'] as $o) {
                    if (strcasecmp($o, $s) === 0) {
                        $hit = $o;
                    }
                }
                if ($hit === null) {
                    $warnings[] = $f['label'].' "'.$s.'" tidak dikenal saat pelatihan, diperlakukan sebagai kategori acuan.';
                }
                $clean[$k] = $hit ?? $s;
                continue;
            }

            if ($f['kind'] === 'date') {
                $d = substr($s, 0, 10);
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
                if (! $dt || $dt->format('Y-m-d') !== $d) {
                    $errors[$k] = $f['label'].' harus berformat TTTT-BB-HH, misalnya 2019-05-21.';
                    continue;
                }
                if ($d < $f['min'] || $d > $f['max']) {
                    $errors[$k] = $f['label'].' harus antara '.$f['min'].' dan '.$f['max'].'.';
                    continue;
                }
                $clean[$k] = $d;
                continue;
            }

            $norm = preg_replace('/\s/', '', $s);
            if (! preg_match('/^[-+]?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?$/', $norm)) {
                $errors[$k] = $f['label'].' harus berupa angka.';
                continue;
            }
            $x = (float) $norm;
            if ($f['kind'] === 'int' && floor($x) != $x) {
                $errors[$k] = $f['label'].' harus bilangan bulat.';
                continue;
            }
            if ($x < $f['min'] || $x > $f['max']) {
                $errors[$k] = $f['label'].' harus antara '.self::fmt($f['min']).' dan '.self::fmt($f['max']).'.';
                continue;
            }
            $clean[$k] = $f['kind'] === 'int' ? (int) $x : $x;
        }

        return ['errors' => $errors, 'warnings' => $warnings, 'clean' => $clean];
    }
}
