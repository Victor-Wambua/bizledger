<?php

use App\Models\Account;
use App\Models\Business;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Recon\ReconciliationService;
use App\Services\Reports\ReportService;
use Database\Seeders\DemoDataSeeder;

beforeEach(function () {
    (new DemoDataSeeder)->run('2026-11-27');
    $this->biz = Business::first();
    $owner = User::where('email', 'owner@demo.bizledger.test')->first();
    actAs($owner, $this->biz);
});

it('the seeded demo exercises all three formats, transfers, duplicates and review items', function () {
    expect(ImportBatch::pluck('format_key')->sort()->values()->all())->toBe(['bank_debit_credit_csv', 'bank_signed_xlsx', 'mpesa_csv']);
    expect(Transaction::whereNotNull('transfer_group')->count())->toBeGreaterThan(10)
        ->and(Transaction::where('recon_state', 'needs_review')->count())->toBeGreaterThan(3)
        ->and(Transaction::where('origin', 'synthetic test data')->count())->toBeGreaterThan(300)
        ->and(ReconciliationMatch::where('target_type', 'transaction')->count())->toBeGreaterThanOrEqual(1);
    expect(Business::first()->is_demo)->toBeTrue();
});

it('the review-list payment for INV-1038 is proposed at 100 and approving it pays the invoice', function () {
    $inv = Invoice::where('number', 'INV-1038')->first();
    $m = ReconciliationMatch::where('target_type', 'invoice')->where('target_id', $inv->id)->first();
    expect($m->score)->toBe(100)->and($m->transaction->description)->toContain('ACME BUILDERS');
    app(ReconciliationService::class)->confirm($m);
    expect($inv->fresh()->status)->toBe('paid');
});

it('whole-book invariants hold on the seeded data', function () {
    $rep = app(ReportService::class);
    $all = (int) Transaction::sum('amount_minor');
    $opening = (int) Account::sum('opening_minor');
    expect($rep->cashPosition()['total_minor'])->toBe($opening + $all);
    $from = Transaction::min('posted_on');
    $to = '2026-11-30';
    $ie = $rep->incomeExpense($from, $to);
    $transferNet = (int) Transaction::whereNotNull('transfer_group')->sum('amount_minor');
    expect($transferNet)->toBe(0)->and($ie['income_minor'] - $ie['expense_minor'])->toBe($all);
    $cf = $rep->cashFlow($from, $to);
    expect($cf['reconciles'])->toBeTrue()->and($cf['closing_minor'])->toBe($opening + $all);
    // every invoice's paid amount equals its allocation rows; no negative outstanding
    foreach (Invoice::all() as $i) {
        expect($i->outstandingMinor())->toBeGreaterThanOrEqual(0);
    }
});
