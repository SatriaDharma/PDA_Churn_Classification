<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Unggah dan validasi dataset CSV (FR-02, TC-08–TC-12). */
class DatasetImporter
{
    public const MAX_BYTES = 25 * 1024 * 1024;

    /** @return array{ok: bool, message?: string, list?: string[], dataset?: Dataset} */
    public function import(?UploadedFile $file, User $user): array
    {
        if (! $file) {
            return $this->fail('Pilih file CSV yang akan diunggah.');
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return $this->fail('Ukuran file melebihi 25 MB. Unggah file CSV berukuran paling besar 25 MB.');
        }
        if (! $file->isValid()) {
            return $this->fail('File gagal diunggah. Silakan coba lagi.');
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            return $this->fail('Format file harus CSV (.csv). File "'.$file->getClientOriginalName().'" ditolak.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            return $this->fail('Ukuran file melebihi 25 MB. Unggah file CSV berukuran paling besar 25 MB.');
        }

        $fh = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($fh, null, ',', '"', '');
        if (! $header || (count($header) === 1 && trim((string) $header[0]) === '')) {
            fclose($fh);

            return $this->fail('File tidak berisi data. File kosong atau tidak memiliki baris nama kolom.');
        }
        $header = array_map(fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header);
        $missing = array_values(array_diff(ChurnSchema::DATASET_COLUMNS, $header));
        if ($missing) {
            fclose($fh);

            return $this->fail('Kolom tidak lengkap. Kolom yang tidak ditemukan: '.implode(', ', $missing).'.');
        }
        $idx = array_flip($header);

        $rows = [];
        $errors = [];
        $line = 1;
        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $line++;
            if (count($r) === 1 && trim((string) $r[0]) === '') {
                continue; // baris kosong dilewati
            }
            [$rec, $err] = $this->parseRow($r, $idx, $line);
            if ($err) {
                $errors[] = $err;
                if (count($errors) >= 10) {
                    break;
                }
                continue;
            }
            $rows[] = $rec;
        }
        fclose($fh);

        if ($errors) {
            return $this->fail('File ditolak karena terdapat nilai yang tidak valid.', $errors);
        }
        if (! $rows) {
            return $this->fail('File tidak berisi data. File hanya memuat baris nama kolom.');
        }

        $dataset = DB::transaction(function () use ($file, $user, $rows) {
            Dataset::query()->update(['is_active' => false]);
            $dataset = Dataset::create([
                'user_id' => $user->user_id,
                'file_name' => $file->getClientOriginalName(),
                'total_rows' => count($rows),
                'is_active' => true,
            ]);
            foreach (array_chunk($rows, 1000) as $chunk) {
                foreach ($chunk as &$c) {
                    $c['dataset_id'] = $dataset->dataset_id;
                }
                DB::table('customer_records')->insert($chunk);
            }

            return $dataset;
        });

        return ['ok' => true, 'dataset' => $dataset];
    }

    private function parseRow(array $r, array $idx, int $line): array
    {
        $rec = [];
        foreach (ChurnSchema::DATASET_COLUMNS as $col) {
            $v = $r[$idx[$col]] ?? null;
            $blank = ChurnSchema::isBlank($v);
            $v = $blank ? null : trim((string) $v);

            if (in_array($col, ['gender', 'occupation'], true)) {
                $rec[$col] = $v;
                continue;
            }
            if ($col === 'last_transaction') {
                if ($v === null) {
                    $rec[$col] = null;
                    continue;
                }
                $d = substr($v, 0, 10);
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
                if (! $dt || $dt->format('Y-m-d') !== $d) {
                    return [null, "Baris $line: kolom last_transaction \"$v\" bukan tanggal TTTT-BB-HH."];
                }
                $rec[$col] = $d;
                continue;
            }
            if ($v === null) {
                if ($col === 'churn') {
                    return [null, "Baris $line: kolom churn kosong."];
                }
                $rec[$col] = null;
                continue;
            }
            if (! is_numeric($v)) {
                return [null, "Baris $line: kolom $col bernilai \"$v\", seharusnya angka."];
            }
            if ($col === 'churn' && ! in_array((float) $v, [0.0, 1.0], true)) {
                return [null, "Baris $line: kolom churn harus 0 atau 1."];
            }
            $rec[$col] = in_array($col, ['dependents', 'city'], true) || in_array($col, ChurnSchema::MONEY_COLUMNS, true)
                ? (float) $v : (int) round((float) $v);
        }

        return [$rec, null];
    }

    private function fail(string $message, array $list = []): array
    {
        return ['ok' => false, 'message' => $message, 'list' => $list];
    }
}
