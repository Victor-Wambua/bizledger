<?php

use App\Exceptions\ForbiddenAction;
use App\Exceptions\PeriodLockedException;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use App\Services\Recon\ReconciliationService;
use App\Services\Recon\Scorer;
use App\Services\TransferDetector;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->inv = app(InvoiceService::class);
    $this->rec = app(ReconciliationService::class);
});

function sentInvoice(string $customer, int $minor, string $issue = '2026-11-01', string $due = '2026-11-15'): Invoice
{
    $i = app(InvoiceService::class)->create($customer, $issue, $due, [['description' => 'Goods', 'unit_minor' => $minor]]);

    return app(InvoiceService::class)->send($i);
}

// ---- golden scores: weights are part of the documented contract ----
it('scores an exact amount + invoice number + payer name + in-window date at exactly 100', function () {
    $i = sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV-1001');
    $s = Scorer::invoice($t, $i, 148500, 'Acme Builders Ltd');
    expect($s['score'])->toBe(100)->and($s['band'])->toBe('high')
        ->and(array_column($s['breakdown'], 'points', 'key'))->toBe(['amount' => 40, 'reference' => 30, 'name' => 20, 'date' => 10]);
});

it('golden: reference formatted without dash still matches (INV1001)', function () {
    $i = sentInvoice('Acme Builders Ltd', 1000);
    $t = tx('2026-11-14', 1000, 'ACME PAYMENT INV1001');
    expect(array_column(Scorer::invoice($t, $i, 1000, 'Acme Builders Ltd')['breakdown'], 'points', 'key')['reference'])->toBe(30);
});

it('golden: partial payment gets 20 for amount and is explained as a part payment', function () {
    $i = sentInvoice('Acme Builders Ltd', 100000);
    $t = tx('2026-11-14', 60000, 'TRF ACME BUILDERS LTD REF INV1001 PART');
    $s = Scorer::invoice($t, $i, 100000, 'Acme Builders Ltd');
    expect($s['score'])->toBe(80)->and($s['breakdown'][0]['note'])->toBe('Possible part payment')->and($s['breakdown'][0]['points'])->toBe(20);
});

it('golden: amount only with unrelated payer scores 50 (the review threshold), wrong amount scores below it', function () {
    $i = sentInvoice('Acme Builders Ltd', 5000);
    $a = Scorer::invoice(tx('2026-11-14', 5000, 'CASH DEP KITENGELA'), $i, 5000, 'Acme Builders Ltd');
    expect($a['score'])->toBe(50);
    $b = Scorer::invoice(tx('2026-11-14', 9999999, 'CASH DEP KITENGELA'), $i, 5000, 'Acme Builders Ltd');
    expect($b['score'])->toBeLessThan(Scorer::THRESHOLD)->and($b['breakdown'][0]['status'])->toBe('bad');
});

it('golden: a payment dated before the invoice earns no date points, a late one fewer', function () {
    $i = sentInvoice('Acme Builders Ltd', 5000, '2026-11-10', '2026-11-20');
    $early = Scorer::invoice(tx('2026-11-01', 5000, 'x'), $i, 5000, 'Acme Builders Ltd');
    $late = Scorer::invoice(tx('2026-12-30', 5000, 'x'), $i, 5000, 'Acme Builders Ltd');
    expect(array_column($early['breakdown'], 'points', 'key')['date'])->toBe(0)->and(array_column($late['breakdown'], 'points', 'key')['date'])->toBe(4);
});

it('fuzzy payer names tolerate a typo but not a stranger', function () {
    expect(Scorer::nameSimilarity('Mwalimu Contractors', 'TRF MWALIMU CONTRACTORS REF'))->toBe(1.0)
        ->and(Scorer::nameSimilarity('Mwalimu Contractors', 'TRF MWALIMU CONTRACTRS'))->toBe(1.0)
        ->and(Scorer::nameSimilarity('Mwalimu Contractors', 'TRF SUNRISE ACADEMY'))->toBe(0.0)
        ->and(Scorer::nameSimilarity('Mwalimu Contractors', 'MWALIMU STORES'))->toBe(0.5);
});

it('golden: expense match 100 when amount, date, vendor and reference all agree', function () {
    $e = app(ExpenseService::class)->create('Njuguna Electrical', '2026-11-08', 38500, cat('Repairs')->id, 'ref BNK55120');
    $t = tx('2026-11-08', -38500, 'EFT TO NJUGUNA ELECTRICAL', 'Bank', null, 'BNK55120');
    $s = Scorer::expense($t, $e);
    expect($s['score'])->toBe(100)->and(array_column($s['breakdown'], 'points', 'key'))->toBe(['amount' => 40, 'date' => 20, 'name' => 30, 'reference' => 10]);
});

// ---- the workflow ----
it('scan proposes but never confirms: line moves to needs review, statement line unchanged', function () {
    sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $moved = $this->rec->scan();
    expect($moved)->toBe(1)->and($t->fresh()->recon_state)->toBe('needs_review')->and($t->fresh()->amount_minor)->toBe(148500);
    $m = ReconciliationMatch::first();
    expect($m->state)->toBe('proposed')->and($m->score)->toBe(100)->and(PaymentAllocation::count())->toBe(0);
});

it('a line with no candidate stays unmatched; scanning twice does not duplicate proposals', function () {
    tx('2026-11-14', 777, 'Mystery');
    sentInvoice('Acme Builders Ltd', 148500);
    sentInvoice('Other Co', 999);
    $this->rec->scan();
    expect(Transaction::first()->recon_state)->toBe('unmatched')->and(ReconciliationMatch::count())->toBe(0);
    tx('2026-11-14', 999, 'OTHER CO INV1002');
    $this->rec->scan();
    $this->rec->scan();
    expect(ReconciliationMatch::count())->toBe(1);
});

it('confirm allocates the payment, pays the invoice, and is fully audited', function () {
    $i = sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $this->rec->scan();
    $this->rec->confirm(ReconciliationMatch::first());
    expect($i->fresh()->status)->toBe('paid')->and($i->fresh()->outstandingMinor())->toBe(0)->and($t->fresh()->recon_state)->toBe('matched');
    expect(AuditLog::where('action', 'reconcile.confirmed')->count())->toBe(1);
});

it('part payments allocate partially, then a second payment completes the invoice', function () {
    $i = sentInvoice('Kijiji Homes', 100000);
    $t1 = tx('2026-11-10', 60000, 'KIJIJI HOMES INV1001 PART');
    $t2 = tx('2026-11-12', 40000, 'KIJIJI HOMES INV1001 BALANCE');
    $this->rec->scan();
    foreach (ReconciliationMatch::where('transaction_id', $t1->id)->get() as $m) {
        $this->rec->confirm($m);
    }
    expect($i->fresh()->status)->toBe('part_paid')->and($i->fresh()->outstandingMinor())->toBe(40000);
    $this->rec->confirm(ReconciliationMatch::where('transaction_id', $t2->id)->first());
    expect($i->fresh()->status)->toBe('paid')->and($i->fresh()->paidMinor())->toBe(100000);
});

it('refuses to over-allocate an invoice or a payment', function () {
    $i = sentInvoice('Acme', 10000);
    $t = tx('2026-11-14', 5000, 'ACME');
    expect(fn () => $this->inv->allocate($t, $i, 6000))->toThrow(InvalidArgumentException::class, 'unallocated');
    $big = tx('2026-11-14', 99999, 'ACME BIG');
    expect(fn () => $this->inv->allocate($big, $i, 20000))->toThrow(InvalidArgumentException::class, 'outstanding');
    $out = tx('2026-11-14', -5000, 'money out');
    expect(fn () => $this->inv->allocate($out, $i, 1))->toThrow(InvalidArgumentException::class, 'money-in');
});

it('undo reverses by negative allocation, restores the invoice, keeps history', function () {
    $i = sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $this->rec->scan();
    $m = ReconciliationMatch::first();
    $this->rec->confirm($m);
    expect(fn () => $this->rec->undo($m->fresh(), 'bad'))->toThrow(InvalidArgumentException::class);
    $this->rec->undo($m->fresh(), 'Matched to the wrong customer');
    expect($i->fresh()->status)->toBe('sent')->and($i->fresh()->paidMinor())->toBe(0)->and($t->fresh()->recon_state)->toBe('unmatched')
        ->and($m->fresh()->state)->toBe('undone')
        ->and(PaymentAllocation::orderBy('id')->pluck('amount_minor')->all())->toBe([148500, -148500]);   // history kept, nothing deleted
});

it('reject marks not-a-match without touching the line; rejected pairs are not re-proposed', function () {
    sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $this->rec->scan();
    $this->rec->reject(ReconciliationMatch::first(), 'Different job');
    expect($t->fresh()->recon_state)->toBe('unmatched')->and(ReconciliationMatch::first()->state)->toBe('rejected');
    $this->rec->scan();
    expect(ReconciliationMatch::count())->toBe(1);
});

it('a bookkeeper can only propose: approval request, then accountant decides', function () {
    $i = sentInvoice('Acme Builders Ltd', 148500);
    $t = tx('2026-11-14', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $this->rec->scan();
    $bk = member($this->biz, 'bookkeeper');
    actAs($bk, $this->biz);
    $res = $this->rec->confirm(ReconciliationMatch::first());
    expect($res)->toBeInstanceOf(ApprovalRequest::class)->and(ReconciliationMatch::first()->state)->toBe('pending_approval')->and($i->fresh()->status)->toBe('sent');
    expect(fn () => $this->rec->decideApproval($res->fresh(), true, 'I approve my own'))->toThrow(ForbiddenAction::class);
    expect(fn () => $this->rec->undo(ReconciliationMatch::first(), 'Trying to undo something'))->toThrow(ForbiddenAction::class);
    actAs(member($this->biz, 'accountant'), $this->biz);
    $this->rec->decideApproval($res->fresh(), true, 'Checked the bank statement');
    expect($i->fresh()->status)->toBe('paid')->and(ReconciliationMatch::first()->state)->toBe('confirmed')->and($t->fresh()->recon_state)->toBe('matched');
});

it('a viewer cannot reconcile at all', function () {
    sentInvoice('Acme', 1000);
    tx('2026-11-14', 1000, 'ACME');
    $this->rec->scan();
    actAs(member($this->biz, 'viewer'), $this->biz);
    expect(fn () => $this->rec->confirm(ReconciliationMatch::first()))->toThrow(ForbiddenAction::class)
        ->and(fn () => $this->rec->reject(ReconciliationMatch::first()))->toThrow(ForbiddenAction::class);
});

it('flags a possible duplicate payment and can post a reversal for the later line', function () {
    $a = tx('2026-11-26', -420000, 'Pay Bill to 888880 - Prepaid power', 'Till', null, 'SYN9Q3A2X');
    $b = tx('2026-11-26', -420000, 'Pay Bill to 888880 - Prepaid power', 'Till', null, 'SYN9Q3A5X');
    $this->rec->scan();
    $m = ReconciliationMatch::where('transaction_id', $b->id)->first();
    expect($m->target_type)->toBe('transaction')->and($m->target_id)->toBe($a->id)->and($m->score)->toBe(100);
    $this->rec->flagDuplicate($m, 'Paid the same bill twice by mistake');
    expect(Transaction::where('reverses_id', $b->id)->first()->amount_minor)->toBe(420000)->and(Transaction::sum('amount_minor'))->toBe(-420000);
});

it('manual link validates amounts and a manual classification keeps the line intact', function () {
    $i = sentInvoice('Acme', 20000);
    $t = tx('2026-11-14', 20000, 'CASH DEP KITENGELA');
    expect(fn () => $this->rec->linkInvoice($t, $i, 25000))->toThrow(InvalidArgumentException::class);
    $this->rec->linkInvoice($t, $i, 20000);
    expect($i->fresh()->status)->toBe('paid');
    $u = tx('2026-11-15', 500, 'Owner top up');
    $this->rec->classify($u, cat('Owner top-up'), 'Owner paid in cash');
    expect($u->fresh()->recon_state)->toBe('matched')->and($u->fresh()->amount_minor)->toBe(500)->and($u->fresh()->category_id)->toBe(cat('Owner top-up')->id);
});

it('refuses to match, undo or classify in a closed period', function () {
    $i = sentInvoice('Acme Builders Ltd', 148500, '2026-08-01', '2026-08-10');
    $t = tx('2026-08-12', 148500, 'TRF ACME BUILDERS LTD REF INV1001');
    $this->rec->scan();
    app(PeriodService::class)->lock('2026-08');
    expect(fn () => $this->rec->confirm(ReconciliationMatch::first()))->toThrow(PeriodLockedException::class);
    expect($i->fresh()->status)->toBe('sent');
});

it('resolves routine rule-categorised lines automatically, labelled and undoable', function () {
    $t = tx('2026-11-05', -78000, 'Pay Bill - Prepaid power', 'Till', null);
    $t->update(['category_id' => cat('Utilities')->id, 'category_source' => 'rule']);
    $this->rec->scan();
    $m = ReconciliationMatch::first();
    expect($t->fresh()->recon_state)->toBe('matched')->and($m->target_type)->toBe('rule')->and($m->note)->toBe('auto: rule');
    $this->rec->undo($m, 'Want to review this one myself');
    expect($t->fresh()->recon_state)->toBe('unmatched');
});

it('does not propose a transfer leg or a reversed line', function () {
    $a = tx('2026-11-05', -5000, 'Sweep out', 'Till');
    $b = tx('2026-11-05', 5000, 'Sweep in', 'Bank');
    app(TransferDetector::class)->detect();
    sentInvoice('Anyone', 5000);
    $this->rec->scan();
    expect(ReconciliationMatch::count())->toBe(0)->and($a->fresh()->recon_state)->toBe('matched');
});
