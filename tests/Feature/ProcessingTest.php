<?php

use App\Models\AuditLog;
use App\Models\CategorisationRule;
use App\Models\Transaction;
use App\Services\Categoriser;
use App\Services\ExpenseService;
use App\Services\Import\ImportEngine;
use App\Services\MissingInfoDetector;
use App\Services\RecurringDetector;
use App\Services\Reports\ReportService;
use App\Services\TransactionService;
use App\Services\TransferDetector;
use App\Support\SampleStatements;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
});

it('creates a stable description signature that ignores digits, masks and noise words', function () {
    expect(Categoriser::signature('Pay Till to ••4402 - Shell fuel (synthetic)'))->toBe('shell fuel')
        ->and(Categoriser::signature('Customer Payment from 07•• ••• 118 - J. Otieno'))->toBe('otieno')
        ->and(Categoriser::signature('TRF ACME BUILDERS LTD REF INV1038'))->toBe('acme builders ltd')
        ->and(Categoriser::signature('12345'))->toBe('');
});

it('applies rules on import by priority, counts hits, and records the source', function () {
    CategorisationRule::create(['pattern' => 'shell', 'category_id' => cat('Transport & fuel')->id, 'priority' => 10]);
    CategorisationRule::create(['pattern' => 'shell fuel premium', 'category_id' => cat('Rent')->id, 'priority' => 20]);
    $events = [['2026-11-02', '09:00', 'Pay Till to ••4402 - Shell fuel premium', 'A1', -1000], ['2026-11-02', '10:00', 'Mystery payee', 'A2', -500]];
    $f = tempnam(sys_get_temp_dir(), 'c').'.csv';
    file_put_contents($f, SampleStatements::bankDebitCreditCsv($events));
    app(ImportEngine::class)->import(acct(), $f, 'a.csv');
    $a = Transaction::where('reference', 'A1')->first();
    expect($a->category_id)->toBe(cat('Transport & fuel')->id)->and($a->category_source)->toBe('rule')
        ->and(Transaction::where('reference', 'A2')->first()->category_id)->toBeNull()
        ->and(CategorisationRule::where('pattern', 'shell')->first()->hits)->toBe(1);
});

it('a user correction trains a rule that then categorises future imports', function () {
    $t = tx('2026-11-02', -4200, 'Pay Bill to 888880 - Prepaid power (synthetic)', 'Till');
    app(TransactionService::class)->categorise($t, cat('Utilities'));
    $rule = CategorisationRule::first();
    expect($rule->pattern)->toBe('prepaid power')->and($rule->source)->toBe('learned')->and($rule->category_id)->toBe(cat('Utilities')->id);
    $f = tempnam(sys_get_temp_dir(), 'c').'.csv';
    file_put_contents($f, SampleStatements::mpesaCsv([['2026-12-02', '08:00', 'Pay Bill to 888880 - Prepaid power (synthetic)', 'Z9', -9100]]));
    app(ImportEngine::class)->import(acct('Till'), $f, 'm.csv');
    expect(Transaction::where('reference', 'Z9')->first()->category_id)->toBe(cat('Utilities')->id);
    // correcting again changes the learned rule rather than duplicating it
    app(TransactionService::class)->categorise(Transaction::where('reference', 'Z9')->first(), cat('Rent'));
    expect(CategorisationRule::count())->toBe(1)->and(CategorisationRule::first()->category_id)->toBe(cat('Rent')->id);
});

it('does not learn when asked not to', function () {
    app(TransactionService::class)->categorise(tx('2026-11-02', -1, 'One-off thing'), cat('Rent'), false);
    expect(CategorisationRule::count())->toBe(0);
});

it('detects transfers between own accounts within a 3-day window, once, and never within one account', function () {
    $o = tx('2026-11-04', -5500000, 'Withdraw to bank', 'Till');
    $i = tx('2026-11-06', 5500000, 'MPESA SWEEP IN', 'Bank');
    $far = tx('2026-11-20', 5500000, 'Unrelated deposit same amount', 'Bank');
    $same = tx('2026-11-04', 5500000, 'Same account credit', 'Till');
    expect(app(TransferDetector::class)->detect())->toBe(1);
    expect($o->fresh()->transfer_group)->toBe($i->fresh()->transfer_group)->and($o->fresh()->transfer_group)->not->toBeNull()
        ->and($far->fresh()->transfer_group)->toBeNull()->and($same->fresh()->transfer_group)->toBeNull()
        ->and($o->fresh()->category_id)->toBe(cat('Transfer')->id);
    expect(app(TransferDetector::class)->detect())->toBe(0);
});

it('links a transfer manually and audits it', function () {
    $a = tx('2026-11-04', -100, 'x', 'Till');
    $b = tx('2026-11-04', 100, 'y', 'Bank');
    app(TransferDetector::class)->link($a, $b, null, true);
    expect(AuditLog::where('action', 'transfer.linked')->count())->toBe(1)->and($a->fresh()->recon_state)->toBe('matched');
});

it('detects recurring payments by cadence and amount similarity, ignoring one-offs and irregular ones', function () {
    foreach (['2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01'] as $d) {
        tx($d, -4500000, 'STANDING ORDER RENT - KITENGELA PLAZA', 'Bank', 'Rent');
    }
    foreach (['2026-10-01', '2026-10-08', '2026-10-15', '2026-10-22'] as $d) {
        tx($d, -50000, 'Weekly cleaner payment', 'Till');
    }
    foreach (['2026-09-03', '2026-09-20', '2026-11-11'] as $d) {
        tx($d, -9000, 'Random hardware', 'Till');
    }
    tx('2026-11-02', -777, 'Single one-off', 'Till');
    $found = app(RecurringDetector::class)->detect();
    expect($found->pluck('cadence', 'label')->all())->toBe(['standing order rent' => 'monthly', 'weekly cleaner' => 'weekly'])
        ->and($found->firstWhere('label', 'standing order rent')['next_expected'])->toBe('2026-12-01')
        ->and($found->firstWhere('label', 'standing order rent')['count'])->toBe(4);
});

it('summarises missing information', function () {
    tx('2026-11-02', -100, 'no category', 'Bank');
    tx('2026-11-02', -100, 'with category', 'Bank', 'Rent', 'REF1');
    app(ExpenseService::class)->create('V', '2026-11-02', 100, null);
    $s = app(MissingInfoDetector::class)->summary();
    expect($s['uncategorised'])->toBe(1)->and($s['expenses_without_receipt'])->toBe(1)->and($s['expenses_without_category'])->toBe(1)->and($s['no_reference'])->toBe(1);
});

it('records cash entries with validation and audit, and they count in cash position', function () {
    $svc = app(TransactionService::class);
    expect(fn () => $svc->recordCash(acct('Cash'), '2026-11-02', 0, 'zero'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $svc->recordCash(acct('Cash'), '2026-11-02', 100, ' '))->toThrow(InvalidArgumentException::class);
    $t = $svc->recordCash(acct('Cash'), '2026-11-02', 250000, 'Cash sale', cat('Sales')->id);
    expect($t->kind)->toBe('cash')->and(app(ReportService::class)->cashPosition()['total_minor'])->toBe(100000 + 250000);
});
