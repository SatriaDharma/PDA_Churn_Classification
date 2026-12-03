<?php

namespace App\Services;

use App\Models\Dataset;
use Illuminate\Support\Facades\DB;

/** Ringkasan dataset (FR-03, TC-13) dihitung langsung dari customer_records. */
class DatasetSummary
{
    private array $cache = [];

    public const COLUMN_TYPES = [
        'customer_id' => 'int64', 'vintage' => 'int64', 'age' => 'int64', 'gender' => 'object',
        'dependents' => 'float64', 'occupation' => 'object', 'city' => 'float64',
        'customer_nw_category' => 'int64', 'branch_code' => 'int64', 'current_balance' => 'float64',
        'previous_month_end_balance' => 'float64', 'average_monthly_balance_prevQ' => 'float64',
        'average_monthly_balance_prevQ2' => 'float64', 'current_month_credit' => 'float64',
        'previous_month_credit' => 'float64', 'current_month_debit' => 'float64',
        'previous_month_debit' => 'float64', 'current_month_balance' => 'float64',
        'previous_month_balance' => 'float64', 'churn' => 'int64', 'last_transaction' => 'object (tanggal)',
    ];

    public function for(Dataset $dataset): array
    {
        if (isset($this->cache[$dataset->dataset_id])) {
            return $this->cache[$dataset->dataset_id];
        }
        $selects = ['COUNT(*) AS total', 'SUM(churn = 1) AS churn1', 'SUM(churn = 0) AS churn0'];
        foreach (ChurnSchema::DATASET_COLUMNS as $c) {
            $selects[] = "SUM(`$c` IS NULL) AS `miss_$c`";
        }
        $row = (array) DB::table('customer_records')->where('dataset_id', $dataset->dataset_id)
            ->selectRaw(implode(', ', $selects))->first();

        $missingAll = [];
        foreach (ChurnSchema::DATASET_COLUMNS as $c) {
            $missingAll[$c] = (int) $row["miss_$c"];
        }
        $nat = $missingAll['last_transaction'];
        $missing = array_filter($missingAll, fn ($v, $k) => $v > 0 && $k !== 'last_transaction', ARRAY_FILTER_USE_BOTH);

        return $this->cache[$dataset->dataset_id] = [
            'total_rows' => (int) $row['total'],
            'total_columns' => count(ChurnSchema::DATASET_COLUMNS),
            'types' => self::COLUMN_TYPES,
            'missing' => $missing,
            'missing_all' => $missingAll,
            'nat_last_transaction' => $nat,
            'churn' => [0 => (int) $row['churn0'], 1 => (int) $row['churn1']],
        ];
    }
}
