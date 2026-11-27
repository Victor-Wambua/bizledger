<?php

use App\Models\ImportBatch;
use App\Models\Transaction;
use App\Services\Import\DuplicateFileException;
use App\Services\Import\ImportEngine;
use App\Support\SampleStatements;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->engine = app(ImportEngine::class);
});

function csvFile(array $events): string
{
    $f = tempnam(sys_get_temp_dir(), 'dp').'.csv';
    file_put_contents($f, SampleStatements::bankDebitCreditCsv($events));

    return $f;
}

$jan = [
    ['2026-11-01', '09:00', 'RENT', 'R1', -4500000],
    ['2026-11-02', '09:00', 'SALES DEPOSIT', 'R2', 100000],
    ['2026-11-03', '09:00', 'AIRTIME', 'R3', -1000],
];

it('blocks re-importing the identical file (hash) and adds nothing', function () use ($jan) {
    $f = csvFile($jan);
    $first = $this->engine->import(acct(), $f, 'a.csv');
    expect($first->rows_new)->toBe(3);
    expect(fn () => $this->engine->import(acct(), $f, 'renamed.csv'))->toThrow(DuplicateFileException::class);
    expect(Transaction::count())->toBe(3)->and(ImportBatch::count())->toBe(1);
});

it('the same bytes may be imported by a different business', function () use ($jan) {
    $f = csvFile($jan);
    $this->engine->import(acct(), $f, 'a.csv');
    $other = mkBusiness(mkUser(), 'Other');
    actAs($other->users()->first(), $other);
    expect($this->engine->import(acct(), $f, 'a.csv')->rows_new)->toBe(3);
});

it('skips rows already imported from an overlapping statement and lists them', function () use ($jan) {
    $this->engine->import(acct(), csvFile($jan), 'a.csv');
    $overlap = array_merge(array_slice($jan, 1), [['2026-11-04', '09:00', 'NEW ROW', 'R4', -500]]);
    $b = $this->engine->import(acct(), csvFile($overlap), 'b.csv');
    expect($b->rows_new)->toBe(1)->and($b->rows_duplicate)->toBe(2)->and(Transaction::count())->toBe(4);
    expect(collect($b->problems)->where('duplicate', true)->count())->toBe(2);
});

it('keeps genuinely repeated identical rows inside one file but not on re-import', function () {
    $twice = [['2026-11-05', '09:00', 'LUNCH', 'SAME', -300], ['2026-11-05', '09:00', 'LUNCH', 'SAME', -300], ['2026-11-06', '09:00', 'OTHER', 'X', 100]];
    $first = $this->engine->import(acct(), csvFile($twice), 'a.csv');
    expect($first->rows_new)->toBe(3);
    $again = $this->engine->import(acct(), csvFile(array_merge($twice, [['2026-11-07', '09:00', 'LATER', 'Y', 5]])), 'b.csv');
    expect($again->rows_new)->toBe(1)->and($again->rows_duplicate)->toBe(3);
});

it('treats the same row in a different account as distinct (fingerprint includes account)', function () use ($jan) {
    $this->engine->import(acct('Bank'), csvFile($jan), 'a.csv');
    $b = $this->engine->import(acct('Cash'), csvFile(array_merge($jan, [['2026-11-09', '09:00', 'Z', 'Z', 1]])), 'b.csv');
    expect($b->rows_new)->toBe(4)->and($b->rows_duplicate)->toBe(0);
});

it('does not treat a one-cent difference or a different date as a duplicate', function () use ($jan) {
    $this->engine->import(acct(), csvFile($jan), 'a.csv');
    $near = [['2026-11-01', '09:00', 'RENT', 'R1', -4500001], ['2026-11-02', '09:00', 'RENT', 'R1', -4500000]];
    $b = $this->engine->import(acct(), csvFile($near), 'b.csv');
    expect($b->rows_new)->toBe(2)->and($b->rows_duplicate)->toBe(0);
});
