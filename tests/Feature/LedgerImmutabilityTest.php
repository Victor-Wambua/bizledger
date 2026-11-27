<?php

use App\Models\AuditLog;
use App\Models\Transaction;
use App\Services\AuditService;
use App\Services\TransactionService;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
});

it('never deletes a financial record', function () {
    $t = tx('2026-11-02', 5000);
    expect(fn () => $t->delete())->toThrow(LogicException::class)
        ->and(Transaction::count())->toBe(1);
});

it('refuses to edit imported financial fields', function (string $field, mixed $value) {
    $t = tx('2026-11-02', 5000, 'Original');
    expect(fn () => $t->update([$field => $value]))->toThrow(LogicException::class);
    expect($t->fresh()->only(['amount_minor', 'description']))->toBe(['amount_minor' => 5000, 'description' => 'Original']);
})->with([['amount_minor', 9999], ['description', 'Changed'], ['posted_on', '2026-01-01'], ['reference', 'x'], ['account_id', 2]]);

it('corrects by reversal plus replacement and keeps the full chain', function () {
    $t = tx('2026-11-02', 5000, 'Typo amount');
    $new = app(TransactionService::class)->correct($t, ['amount_minor' => 7500], 'Wrong amount keyed at import');
    $rev = Transaction::where('reverses_id', $t->id)->first();
    expect($rev->amount_minor)->toBe(-5000)->and($new->amount_minor)->toBe(7500)->and($new->replaces_id)->toBe($t->id);
    expect(Transaction::sum('amount_minor'))->toBe(7500);       // net effect is the corrected value
    expect($t->fresh()->amount_minor)->toBe(5000);              // original untouched
    $log = AuditLog::where('action', 'transaction.corrected')->first();
    expect($log->reason)->toBe('Wrong amount keyed at import')->and($log->user_id)->toBe($this->owner->id);
});

it('needs a real reason to reverse and cannot reverse twice', function () {
    $t = tx('2026-11-02', 5000);
    $svc = app(TransactionService::class);
    expect(fn () => $svc->reverse($t, 'short'))->toThrow(InvalidArgumentException::class);
    $svc->reverse($t, 'Posted to the wrong account');
    expect(fn () => $svc->reverse($t->fresh(), 'Posted to the wrong account'))->toThrow(InvalidArgumentException::class);
});

it('keeps the audit log append-only', function () {
    $log = app(AuditService::class)->record('test.event', null, null, ['a' => 1], 'because');
    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
    expect($log->fresh()->action)->toBe('test.event');
});

it('audits categorisation with before and after', function () {
    $t = tx('2026-11-02', -5000, 'Shell fuel');
    app(TransactionService::class)->categorise($t, cat('Transport & fuel'), false);
    $a = AuditLog::where('action', 'transaction.categorised')->first();
    expect($a->before['category_id'])->toBeNull()->and($a->after['category_id'])->toBe(cat('Transport & fuel')->id);
});
