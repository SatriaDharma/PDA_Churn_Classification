<?php

namespace App\Http\Controllers;

use App\Services\EvaluationReport;
use App\Services\TrainingService;

class EvaluationController extends Controller
{
    public function __invoke(EvaluationReport $report, TrainingService $training)
    {
        $training->syncPending();

        return view('evaluation.index', ['report' => $report->build()]);
    }
}
