<?php

use App\Exceptions\ForbiddenAction;
use App\Exceptions\PeriodLockedException;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Services\ExpenseService;
use App\Services\Import\ImportEngine;
use App\Services\PeriodService;
use App\Services\TransactionService;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->old = tx('2026-09-10', -2500, 'Old fuel', 'Bank');
    app(PeriodService::class)->lock('2026-09');
});

it('blocks categorising, correcting, reversing and new entries in a closed month', function () {
    $tx = app(TransactionService::class);
    expect(fn () => $tx->categorise($this->old, cat('Rent')))->toThrow(PeriodLockedException::class)
        ->and(fn () => $tx->correct($this->old, ['amount_minor' => -1], 'valid reason here', null))->toThrow(PeriodLockedException::class)
        ->and(fn () => $tx->recordCash(acct('Cash'), '2026-09-15', 1000, 'Late cash sale'))->toThrow(PeriodLockedException::class)
        ->and(fn () => app(ExpenseService::class)->create('Vendor', '2026-09-20', 1000, cat('Rent')->id))->toThrow(PeriodLockedException::class);
});

it('reversal of a closed-period line posts into the open period only when dated there', function () {
    $r = app(TransactionService::class)->reverse($this->old, 'Duplicate import of September fuel');
    expect($r->posted_on->toDateString())->toBe(now()->toDateString())->and($this->old->fresh()->amount_minor)->toBe(-2500);
    expect(fn () => app(TransactionService::class)->reverse(tx('2026-09-11', -1), 'Dated inside closed month', '2026-09-30'))->toThrow(PeriodLockedException::class);
});

it('rejects imported rows dated in a closed month and reports them', function () {
    $f = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($f, "Date,Narrative,Reference,Debit,Credit,Balance\n05/09/2026,LATE ROW,R1,10.00,,0\n05/11/2026,OPEN ROW,R2,5.00,,0\n");
    $b = app(ImportEngine::class)->import(acct(), $f, 'x.csv');
    expect($b->rows_new)->toBe(1)->and($b->rows_failed)->toBe(1);
    expect(collect($b->problems)->pluck('reason')->implode(' '))->toContain('2026-09');
});

it('only an owner can approve a reopen and a reason is mandatory', function () {
    $acct = member($this->biz, 'accountant');
    $periods = app(PeriodService::class);
    actAs($acct, $this->biz);
    expect(fn () => $periods->requestReopen('2026-09', 'x'))->toThrow(InvalidArgumentException::class);
    $req = $periods->requestReopen('2026-09', 'Auditor found a missing invoice payment');
    expect(fn () => $periods->decideReopen($req, true, 'Approved by me myself'))->toThrow(ForbiddenAction::class);
    actAs($this->owner, $this->biz);
    $periods->decideReopen($req->fresh(), true, 'Checked with the accountant');
    expect($periods->isClosed('2026-09-10'))->toBeFalse();
    app(TransactionService::class)->categorise($this->old->fresh(), cat('Rent'), false);
    expect(AuditLog::where('action', 'period.reopened')->exists())->toBeTrue()
        ->and(ApprovalRequest::first()->status)->toBe('approved');
});

it('a bookkeeper or viewer cannot lock or request reopen', function () {
    foreach (['bookkeeper', 'viewer'] as $role) {
        actAs(member($this->biz, $role), $this->biz);
        expect(fn () => app(PeriodService::class)->lock('2026-10'))->toThrow(ForbiddenAction::class)
            ->and(fn () => app(PeriodService::class)->requestReopen('2026-09', 'Please reopen September'))->toThrow(ForbiddenAction::class);
    }
});

it('declining a reopen keeps the period closed', function () {
    actAs(member($this->biz, 'accountant'), $this->biz);
    $req = app(PeriodService::class)->requestReopen('2026-09', 'I would like to change a category');
    actAs($this->owner, $this->biz);
    app(PeriodService::class)->decideReopen($req, false, 'Not needed, use a reversal');
    expect(app(PeriodService::class)->isClosed('2026-09-10'))->toBeTrue();
});
