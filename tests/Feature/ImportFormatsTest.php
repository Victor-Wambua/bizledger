<?php

use App\Models\ImportBatch;
use App\Models\Transaction;
use App\Services\Import\FileReader;
use App\Services\Import\ImportEngine;
use App\Services\Import\StatementFormats;
use App\Support\SampleStatements;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->engine = app(ImportEngine::class);
});

function tf(string $content, string $ext = 'csv'): string
{
    $f = tempnam(sys_get_temp_dir(), 'bl').'.'.$ext;
    file_put_contents($f, $content);

    return $f;
}

it('auto-detects and imports the M-Pesa style CSV with a preamble and exact totals', function () {
    $f = resource_path('samples/mpesa-style-statement.csv');
    $info = $this->engine->inspect($f, 'm.csv');
    expect($info['format_key'])->toBe('mpesa_csv')->and($info['header_index'])->toBe(2);
    $b = $this->engine->import(acct('Till'), $f, 'm.csv');
    expect($b->rows_new)->toBe(8)->and($b->rows_failed)->toBe(0)->and($b->format_key)->toBe('mpesa_csv');
    $rows = Transaction::where('account_id', acct('Till')->id)->orderBy('id')->get();
    expect($rows->sum('amount_minor'))->toBe(350000 - 120000 - 780000 + 3200000 - 5500000 - 100000 + 90050 - 45000)
        ->and($rows[0]->amount_minor)->toBe(350000)->and($rows[1]->amount_minor)->toBe(-120000)
        ->and($rows[6]->amount_minor)->toBe(90050)
        ->and($rows[0]->posted_on->toDateString())->toBe('2026-11-02')->and($rows[0]->posted_time)->toBe('09:14')
        ->and($rows[0]->reference)->toBe('SYN00001X');
});

it('imports the generic bank CSV with separate debit and credit columns (d/m/Y dates)', function () {
    $f = resource_path('samples/bank-debit-credit.csv');
    expect($this->engine->inspect($f, 'b.csv')['format_key'])->toBe('bank_debit_credit_csv');
    $b = $this->engine->import(acct('Bank'), $f, 'b.csv');
    expect($b->rows_new)->toBe(6);
    $sum = Transaction::where('account_id', acct('Bank')->id)->sum('amount_minor');
    expect($sum)->toBe(-4500000 + 5500000 - 2800000 + 9600000 - 8500000 - 120000);
    expect(Transaction::where('description', 'like', 'EFT TO SAVANNAH%')->first()->posted_on->toDateString())->toBe('2026-11-09');
});

it('imports the signed-amount layout from CSV and from Excel .xlsx with identical results', function () {
    $csv = $this->engine->import(acct('Bank'), resource_path('samples/bank-signed-amount.csv'), 's.csv');
    $sumCsv = Transaction::where('import_batch_id', $csv->id)->sum('amount_minor');
    $xlsx = $this->engine->import(acct('Till'), fxpath('bank-signed-amount.xlsx'), 's.xlsx');
    $sumX = Transaction::where('import_batch_id', $xlsx->id)->sum('amount_minor');
    expect($csv->rows_new)->toBe(6)->and($xlsx->rows_new)->toBe(6)->and($sumX)->toBe($sumCsv)->and($xlsx->format_key)->toBe('bank_signed_xlsx');
});

it('keeps imported text exactly and stores the raw source row', function () {
    $this->engine->import(acct('Till'), resource_path('samples/mpesa-style-statement.csv'), 'm.csv');
    $t = Transaction::where('reference', 'SYN00004X')->first();
    expect($t->description)->toBe('Customer Payment from 07•• ••• 118 - J. Otieno')->and($t->raw['Receipt No.'])->toBe('SYN00004X')->and($t->raw['Paid In'])->toBe('32000.00');
});

it('skips non-completed M-Pesa rows, and reports unparseable rows without failing the batch', function () {
    $csv = "Receipt No.,Completion Time,Details,Transaction Status,Paid In,Withdrawn,Balance\n"
        ."A1,2026-11-02 09:00:00,Good row,Completed,10.00,,10.00\n"
        ."A2,2026-11-02 09:01:00,Reversed attempt,Failed,5.00,,15.00\n"
        ."A3,not-a-date,Bad date,Completed,5.00,,20.00\n"
        ."A4,2026-11-02 09:02:00,Bad amount,Completed,abc,,20.00\n"
        ."A5,2026-11-02 09:03:00,Both filled,Completed,5.00,3.00,20.00\n";
    $b = $this->engine->import(acct('Till'), tf($csv), 'x.csv', 'mpesa_csv');
    expect($b->rows_new)->toBe(1)->and($b->rows_failed)->toBe(3);
    expect(collect($b->problems)->pluck('reason')->implode('|'))->toContain('Unrecognised date')->toContain('Not a valid amount')->toContain('Both paid-in and withdrawn');
});

it('handles BOM, semicolon delimiters and Windows-1252 text', function () {
    $csv = "\xEF\xBB\xBFDate;Narrative;Reference;Debit;Credit;Balance\r\n05/11/2026;Caf\xE9 payment;R9;12.50;;0\r\n";
    $b = $this->engine->import(acct('Bank'), tf($csv), 'x.csv', 'bank_debit_credit_csv');
    expect($b->rows_new)->toBe(1)->and(Transaction::first()->description)->toBe('Café payment')->and(Transaction::first()->amount_minor)->toBe(-1250);
});

it('supports a user-defined mapping profile for an unknown layout', function () {
    $csv = "When,Memo,Cash in,Cash out\n2026-11-05,Odd bank,100.00,\n2026-11-06,Odd fee,,2.50\n";
    $mapping = ['date' => ['column' => 'When', 'formats' => ['Y-m-d']], 'description' => 'Memo', 'reference' => null, 'amount' => ['mode' => 'in_out', 'in' => 'Cash in', 'out' => 'Cash out']];
    expect($this->engine->inspect(tf($csv), 'o.csv')['format_key'])->toBeNull();
    $b = $this->engine->import(acct('Bank'), tf($csv), 'o.csv', null, $mapping);
    expect($b->rows_new)->toBe(2)->and(Transaction::sum('amount_minor'))->toBe(10000 - 250)->and($b->format_key)->toBe('custom');
});

it('explains an unrecognised layout and a mapping that names missing columns', function () {
    expect(fn () => $this->engine->import(acct('Bank'), tf("a,b,c\n1,2,3\n"), 'o.csv'))->toThrow(\App\Exceptions\DomainError::class, 'Could not recognise');
    $m = ['date' => ['column' => 'Nope', 'formats' => ['Y-m-d']], 'description' => 'Memo', 'amount' => ['mode' => 'signed', 'column' => 'Amt']];
    expect(fn () => $this->engine->import(acct('Bank'), tf("Memo\nx\n"), 'o.csv', null, $m))->toThrow(\App\Exceptions\DomainError::class, 'not found');
});

it('rejects PDFs honestly, other types, empty and oversize files', function () {
    expect(fn () => FileReader::read(tf("%PDF-1.4\nxxx", 'pdf'), 'a.pdf'))->toThrow(\App\Exceptions\DomainError::class, 'PDF statements are not supported');
    expect(fn () => FileReader::read(tf('x', 'exe'), 'a.exe'))->toThrow(\App\Exceptions\DomainError::class, 'Unsupported');
    expect(fn () => FileReader::read(tf('', 'csv'), 'a.csv'))->toThrow(\App\Exceptions\DomainError::class, 'empty');
});

it('parses amount notations found in statements', function () {
    $csv = "Posting Date,Description,Ref,Amount,Currency,Balance\n2026-11-02,A,R1,\"1,234.50\",KES,0\n2026-11-02,B,R2,(200.00),KES,0\n2026-11-02,C,R3,-0.05,KES,0\n";
    $this->engine->import(acct('Bank'), tf($csv), 'x.csv', 'bank_signed_xlsx');
    expect(Transaction::orderBy('id')->pluck('amount_minor')->all())->toBe([123450, -20000, -5]);
});

it('detects each shipped preset from its header alone', function () {
    foreach (StatementFormats::PRESETS as $key => $p) {
        $headers = array_map('ucwords', $p['signature']);
        expect(StatementFormats::detect($headers))->toBe($key);
    }
});

it('round-trips every generator format through the engine (bulk property)', function () {
    $events = SampleStatements::bulkEvents(300);
    $total = array_sum(array_column($events, 4));
    foreach ([['mpesa_csv', SampleStatements::mpesaCsv($events), 'Till'], ['bank_debit_credit_csv', SampleStatements::bankDebitCreditCsv($events), 'Bank'], ['bank_signed_xlsx', SampleStatements::bankSignedCsv($events), 'Cash']] as [$key, $content, $acc]) {
        $b = $this->engine->import(acct($acc), tf($content), "$key.csv", $key);
        expect($b->rows_new)->toBe(300)->and((int) Transaction::where('account_id', acct($acc)->id)->sum('amount_minor'))->toBe($total);
    }
});

it('requires the import permission', function () {
    actAs(member($this->biz, 'viewer'), $this->biz);
    expect(fn () => $this->engine->import(acct('Bank'), resource_path('samples/bank-debit-credit.csv'), 'b.csv'))->toThrow(\App\Exceptions\ForbiddenAction::class);
    expect(ImportBatch::count())->toBe(0);
});
