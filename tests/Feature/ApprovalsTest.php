<?php

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use App\Services\Recon\ReconciliationService;
use App\Services\TransactionService;
use App\Tenancy\CurrentBusiness;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    $this->accountant = member($this->biz, 'accountant');
    $this->bookkeeper = member($this->biz, 'bookkeeper');
    $this->viewer = member($this->biz, 'viewer');
    $this->p = "/b/{$this->biz->id}";
});

it('lists pending approvals of every type and lets the right role decide with a reason, audited', function () {
    actAs($this->owner, $this->biz);
    $svc = app(InvoiceService::class);
    $svc->send($svc->create('Acme Builders Ltd', '2026-11-01', '2026-11-15', [['description' => 'x', 'unit_minor' => 148500]]));
    tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    app(ReconciliationService::class)->scan();
    app(PeriodService::class)->lock('2026-09');
    $big = tx('2026-11-10', 1000000, 'Big sale', 'Bank', 'Sales');
    actAs($this->bookkeeper, $this->biz);
    app(ReconciliationService::class)->confirm(ReconciliationMatch::first());
    actAs($this->accountant, $this->biz);
    app(PeriodService::class)->requestReopen('2026-09', 'Auditor found a missing item');
    $c = app(TransactionService::class)->correct($big, ['amount_minor' => 20000000], 'Sale was keyed with the wrong number of zeros');
    expect($c)->toBeInstanceOf(ApprovalRequest::class);
    expect(Transaction::find($big->id)->amount_minor)->toBe(1000000)->and(Transaction::count())->toBe(2);   // nothing changed yet
    app(CurrentBusiness::class)->clear();

    $page = $this->actingAs($this->accountant)->get("{$this->p}/approvals")->assertOk()->assertSee('Match approval')->assertSee('Reopen a closed month')->assertSee('Large correction')->assertSee('data-testid="pending-count">3<', false);
    // accountant can decide the match but not the owner-only items
    $this->post("{$this->p}/approvals/".ApprovalRequest::withoutGlobalScopes()->where('type', 'period_reopen')->first()->id, ['decision' => 'approve', 'note' => 'I am not the owner'])->assertSessionHas('error');
    expect(ApprovalRequest::withoutGlobalScopes()->where('type', 'period_reopen')->first()->status)->toBe('pending');
    $match = ApprovalRequest::withoutGlobalScopes()->where('type', 'match')->first();
    $this->post("{$this->p}/approvals/{$match->id}", ['decision' => 'approve', 'note' => 'x'])->assertSessionHasErrors('note');
    $this->post("{$this->p}/approvals/{$match->id}", ['decision' => 'approve', 'note' => 'Verified on bank statement'])->assertSessionHas('ok');
    // owner decides the rest
    $corr = ApprovalRequest::withoutGlobalScopes()->where('type', 'correction')->first();
    $this->actingAs($this->owner)->post("{$this->p}/approvals/{$corr->id}", ['decision' => 'approve', 'note' => 'Checked the receipt, correct'])->assertSessionHas('ok');
    $reopen = ApprovalRequest::withoutGlobalScopes()->where('type', 'period_reopen')->first();
    $this->post("{$this->p}/approvals/{$reopen->id}", ['decision' => 'decline', 'note' => 'Use a reversal instead'])->assertSessionHas('ok');
    actAs($this->owner, $this->biz);
    expect(Transaction::where('replaces_id', $big->id)->first()->amount_minor)->toBe(20000000)
        ->and(Transaction::where('reverses_id', $big->id)->exists())->toBeTrue()
        ->and(app(PeriodService::class)->isClosed('2026-09-10'))->toBeTrue()
        ->and(ApprovalRequest::pluck('status')->sort()->values()->all())->toBe(['approved', 'approved', 'declined']);
    expect(AuditLog::whereIn('action', ['approval.approved', 'approval.declined', 'correction.approval_requested', 'period.reopen_declined'])->count())->toBe(4);
    app(CurrentBusiness::class)->clear();
    $this->actingAs($this->owner)->get("{$this->p}/approvals")->assertSee('Recently decided')->assertSee('Use a reversal instead');
});

it('small corrections need no approval but large ones by non-owners do; owners are not blocked', function () {
    actAs($this->accountant, $this->biz);
    $t = tx('2026-11-10', 100000, 'Sale', 'Bank', 'Sales');
    $small = app(TransactionService::class)->correct($t, ['amount_minor' => 150000], 'Sale amount was mis-keyed');
    expect($small)->toBeInstanceOf(Transaction::class);
    $big = tx('2026-11-11', 100000, 'Sale 2', 'Bank', 'Sales');
    expect(app(TransactionService::class)->correct($big, ['amount_minor' => 100000 + 10000001], 'Mis-keyed large amount here'))->toBeInstanceOf(ApprovalRequest::class);
    actAs($this->owner, $this->biz);
    expect(app(TransactionService::class)->correct($big, ['amount_minor' => 100000 + 10000001], 'Owner corrects directly now'))->toBeInstanceOf(Transaction::class);
});

it('bookkeepers and viewers see the queue read-only; viewers cannot open it; they cannot decide', function () {
    actAs($this->accountant, $this->biz);
    app(PeriodService::class)->lock('2026-09');
    app(PeriodService::class)->requestReopen('2026-09', 'Need to fix a category there');
    app(CurrentBusiness::class)->clear();
    $id = ApprovalRequest::withoutGlobalScopes()->first()->id;
    $this->actingAs($this->bookkeeper)->get("{$this->p}/approvals")->assertOk()->assertSee('Waiting for the owner')->assertDontSee('Reject');
    $this->actingAs($this->viewer)->get("{$this->p}/approvals")->assertForbidden();
    $r = $this->actingAs($this->bookkeeper)->post("{$this->p}/approvals/{$id}", ['decision' => 'approve', 'note' => 'sneaky approval attempt']);
    expect(ApprovalRequest::withoutGlobalScopes()->first()->status)->toBe('pending');
});

it('cannot see or decide another business approvals', function () {
    actAs($this->accountant, $this->biz);
    app(PeriodService::class)->lock('2026-09');
    app(PeriodService::class)->requestReopen('2026-09', 'Need to fix a category there');
    app(CurrentBusiness::class)->clear();
    $id = ApprovalRequest::withoutGlobalScopes()->first()->id;
    $o2 = mkUser();
    $b2 = mkBusiness($o2, 'Other');
    $this->actingAs($o2)->get("/b/{$b2->id}/approvals")->assertOk()->assertDontSee('Need to fix a category');
    $this->actingAs($o2)->post("/b/{$b2->id}/approvals/{$id}", ['decision' => 'approve', 'note' => 'cross tenant approval'])->assertNotFound();
});
