<?php

use App\Models\Transaction;
use App\Services\Import\ImportEngine;
use App\Services\Recon\ReconciliationService;
use App\Services\Reports\ReportService;
use App\Support\SampleStatements;

it('imports 10,000 synthetic transactions and records the measured wall time', function () {
    $owner = mkUser();
    $biz = mkBusiness($owner);
    actAs($owner, $biz);
    $events = SampleStatements::bulkEvents(10000, '2026-01-01', 300);
    $f = tempnam(sys_get_temp_dir(), 'perf').'.csv';
    file_put_contents($f, SampleStatements::mpesaCsv($events));
    $expected = array_sum(array_column($events, 4));

    $t0 = microtime(true);
    $batch = app(ImportEngine::class)->import(acct('Till'), $f, 'perf.csv', 'mpesa_csv', null, null, 'synthetic test data');
    $importSecs = microtime(true) - $t0;

    $t1 = microtime(true);
    $report = app(ReportService::class)->incomeExpense('2026-01-01', '2026-12-31');
    $reportSecs = microtime(true) - $t1;

    $t2 = microtime(true);
    $moved = app(ReconciliationService::class)->scan();
    $scanSecs = microtime(true) - $t2;

    expect($batch->rows_new)->toBe(10000)->and($batch->rows_failed)->toBe(0)
        ->and((int) Transaction::sum('amount_minor'))->toBe($expected)
        ->and($report['income_minor'] - $report['expense_minor'])->toBe($expected)
        ->and($report['transactions'])->toBe(10000);
    // generous ceiling: the point is the measured number, written for the docs
    expect($importSecs)->toBeLessThan(60.0);
    $out = ['rows' => 10000, 'import_seconds' => round($importSecs, 2), 'report_seconds' => round($reportSecs, 3), 'reconcile_scan_seconds' => round($scanSecs, 2), 'scan_moved_to_review' => $moved, 'php' => PHP_VERSION, 'db' => config('database.default'), 'measured_at' => now()->toIso8601String()];
    @mkdir(base_path('docs'), 0775, true);
    file_put_contents(base_path('docs/perf-result.json'), json_encode($out, JSON_PRETTY_PRINT)."\n");
    fwrite(STDERR, "\nPERF ".json_encode($out)."\n");
});
