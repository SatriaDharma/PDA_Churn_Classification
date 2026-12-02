<?php

namespace App\Http\Controllers;

use App\Services\EvaluationReport;

class EvaluationController extends Controller
{
    public function __invoke(EvaluationReport $report)
    {
        return view('evaluation.index', ['report' => $report->build()]);
    }
}
