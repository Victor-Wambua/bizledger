<?php

use App\Exceptions\ForbiddenAction;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    $this->inv = app(InvoiceService::class);
    Storage::fake('private');
});

function pngUpload(string $name = 'r.png', int $w = 20, int $h = 20): UploadedFile
{
    $f = tempnam(sys_get_temp_dir(), 'png').'.png';
    $im = imagecreatetruecolor($w, $h);
    imagepng($im, $f);

    return new UploadedFile($f, $name, 'image/png', null, true);
}

it('creates invoices as drafts with sequential numbers and exact totals', function () {
    $a = $this->inv->create('Acme', '2026-11-01', '2026-11-15', [['description' => 'A', 'quantity' => 3, 'unit_minor' => 3333], ['description' => 'B', 'unit_minor' => 1]]);
    $b = $this->inv->create('Acme', '2026-11-01', '2026-11-15', [['description' => 'A', 'unit_minor' => 100]]);
    expect($a->number)->toBe('INV-1001')->and($b->number)->toBe('INV-1002')->and($a->total_minor)->toBe(10000)->and($a->status)->toBe('draft')
        ->and($a->outstandingMinor())->toBe(0)->and(Customer::count())->toBe(1);
});

it('validates invoice input', function (array $args) {
    expect(fn () => $this->inv->create(...$args))->toThrow(InvalidArgumentException::class);
})->with([
    [['Acme', '2026-11-10', '2026-11-01', [['description' => 'x', 'unit_minor' => 1]]]],
    [['Acme', '2026-11-01', '2026-11-10', []]],
    [['Acme', '2026-11-01', '2026-11-10', [['description' => 'x', 'unit_minor' => 0]]]],
    [['Acme', '2026-11-01', '2026-11-10', [['description' => ' ', 'unit_minor' => 5]]]],
    [['Acme', '2026-11-01', '2026-11-10', [['description' => 'x', 'quantity' => 0, 'unit_minor' => 5]]]],
]);

it('follows the lifecycle draft -> sent -> part paid -> paid and displays overdue', function () {
    $i = $this->inv->create('Acme', '2026-10-01', '2026-10-10', [['description' => 'x', 'unit_minor' => 10000]]);
    expect(fn () => $this->inv->allocate(tx('2026-11-02', 10000, 'p'), $i, 100))->toThrow(InvalidArgumentException::class, 'not open');
    $this->inv->send($i);
    expect($i->fresh()->displayStatus('2026-11-27'))->toBe('overdue')->and($i->fresh()->displayStatus('2026-10-05'))->toBe('sent');
    expect(fn () => $this->inv->send($i->fresh()))->toThrow(InvalidArgumentException::class);
    $this->inv->allocate(tx('2026-11-02', 4000, 'p1'), $i->fresh(), 4000);
    expect($i->fresh()->status)->toBe('part_paid')->and($i->fresh()->displayStatus('2026-11-27'))->toBe('overdue');
    $this->inv->allocate(tx('2026-11-03', 6000, 'p2'), $i->fresh(), 6000);
    expect($i->fresh()->status)->toBe('paid')->and($i->fresh()->displayStatus('2026-11-27'))->toBe('paid');
});

it('voiding needs a reason, is blocked when paid, and never deletes', function () {
    $i = $this->inv->send($this->inv->create('Acme', '2026-11-01', '2026-11-10', [['description' => 'x', 'unit_minor' => 5000]]));
    expect(fn () => $this->inv->void($i, 'no'))->toThrow(InvalidArgumentException::class);
    $this->inv->allocate(tx('2026-11-02', 5000, 'p'), $i->fresh(), 2000);
    expect(fn () => $this->inv->void($i->fresh(), 'Customer cancelled the order'))->toThrow(InvalidArgumentException::class, 'payments');
    $j = $this->inv->create('Acme', '2026-11-01', '2026-11-10', [['description' => 'x', 'unit_minor' => 5000]]);
    $this->inv->void($j, 'Created by mistake, reissuing');
    expect($j->fresh()->status)->toBe('void')->and(Invoice::count())->toBe(2)->and($j->fresh()->outstandingMinor())->toBe(0);
    expect(fn () => $j->delete())->toThrow(LogicException::class);
});

it('builds a customer statement with running balance incl. a reversed payment', function () {
    $c = Customer::create(['name' => 'Acme']);
    $a = $this->inv->send($this->inv->create($c, '2026-11-01', '2026-11-15', [['description' => 'x', 'unit_minor' => 10000]]));
    $b = $this->inv->send($this->inv->create($c, '2026-11-05', '2026-11-20', [['description' => 'y', 'unit_minor' => 5000]]));
    $t = tx('2026-11-10', 4000, 'pay');
    $this->inv->allocate($t, $a->fresh(), 4000);
    $s = $this->inv->statement($c, '2026-11-27');
    expect($s['balance'])->toBe(11000)->and(array_column($s['lines'], 'balance'))->toBe([10000, 15000, 11000]);
    $this->inv->unallocate($t, $a->fresh(), 'Wrong invoice selected');
    expect($this->inv->statement($c)['balance'])->toBe(15000);
    expect(collect($this->inv->statement($c)['lines'])->pluck('type')->all())->toContain('Payment reversed');
});

it('only people with invoice permission can create invoices; viewers cannot', function () {
    actAs(member($this->biz, 'viewer'), $this->biz);
    expect(fn () => $this->inv->create('X', '2026-11-01', '2026-11-02', [['description' => 'x', 'unit_minor' => 1]]))->toThrow(ForbiddenAction::class);
    actAs(member($this->biz, 'bookkeeper'), $this->biz);
    expect($this->inv->create('X', '2026-11-01', '2026-11-02', [['description' => 'x', 'unit_minor' => 1]]))->toBeInstanceOf(Invoice::class);
});

// ---- expenses and receipts ----
it('stores a valid receipt privately under the business folder with a random name', function () {
    $e = app(ExpenseService::class)->create('Shell', '2026-11-04', 150000, cat('Transport & fuel')->id, 'fuel', pngUpload('my receipt (1).png'));
    $r = $e->receipts()->first();
    expect($r->path)->toStartWith("receipts/{$this->biz->id}/")->and($r->path)->toEndWith('.png')->and($r->mime)->toBe('image/png')
        ->and($r->original_name)->toBe('my receipt _1_.png')->and($r->sha256)->toHaveLength(64);
    Storage::disk('private')->assertExists($r->path);
    expect($r->path)->not->toContain('my receipt');
});

it('rejects disguised, oversized, empty and non-image receipts', function () {
    $svc = app(ExpenseService::class);
    $php = tempnam(sys_get_temp_dir(), 'x').'.jpg';
    file_put_contents($php, '<?php system($_GET["c"]); ?>');
    expect(fn () => $svc->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($php, 'shell.jpg', 'image/jpeg', null, true)))->toThrow(InvalidArgumentException::class, 'JPEG, PNG or PDF');
    $big = tempnam(sys_get_temp_dir(), 'x').'.png';
    $im = imagecreatetruecolor(10, 10);
    imagepng($im, $big);
    file_put_contents($big, str_repeat('0', 5 * 1024 * 1024 + 10), FILE_APPEND);
    expect(fn () => $svc->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($big, 'big.png', 'image/png', null, true)))->toThrow(InvalidArgumentException::class, '5 MB');
    $empty = tempnam(sys_get_temp_dir(), 'x');
    expect(fn () => $svc->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($empty, 'e.png', 'image/png', null, true)))->toThrow(InvalidArgumentException::class);
    $js = tempnam(sys_get_temp_dir(), 'x').'.pdf';
    file_put_contents($js, "%PDF-1.4\n1 0 obj<</S/JavaScript/JS(app.alert(1))>>endobj");
    expect(fn () => $svc->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($js, 'a.pdf', 'application/pdf', null, true)))->toThrow(InvalidArgumentException::class, 'scripts');
    expect(Expense::count())->toBe(0);
});

it('accepts a plain PDF receipt', function () {
    $pdf = tempnam(sys_get_temp_dir(), 'x').'.pdf';
    file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<<>>\n%%EOF");
    $e = app(ExpenseService::class)->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($pdf, 'a.pdf', 'application/pdf', null, true));
    expect($e->receipts()->first()->mime)->toBe('application/pdf');
});

it('re-encodes images, stripping embedded metadata', function () {
    $f = tempnam(sys_get_temp_dir(), 'x').'.jpg';
    $im = imagecreatetruecolor(8, 8);
    imagejpeg($im, $f);
    file_put_contents($f, "\xFF\xFE\x00\x1ESECRET-GPS-COMMENT-MARKER", FILE_APPEND); // trailing junk
    $e = app(ExpenseService::class)->create('V', '2026-11-04', 100, cat('Rent')->id, null, new UploadedFile($f, 'p.jpg', 'image/jpeg', null, true));
    expect(Storage::disk('private')->get($e->receipts()->first()->path))->not->toContain('SECRET-GPS');
});

it('validates expense fields', function () {
    $svc = app(ExpenseService::class);
    expect(fn () => $svc->create('', '2026-11-04', 100, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $svc->create('V', '2026-11-04', 0, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $svc->create('V', '2026-11-04', -5, null))->toThrow(InvalidArgumentException::class);
});

it('serves receipts only to members through an authorised route, never publicly', function () {
    $e = app(ExpenseService::class)->create('Shell', '2026-11-04', 100, cat('Rent')->id, null, pngUpload());
    $r = Receipt::first();
    $url = route('receipts.show', [$this->biz, $r]);
    app(CurrentBusiness::class)->clear();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    app('auth')->forgetGuards();
    $this->get($url)->assertRedirect('/login');
    $this->actingAs(mkUser())->get($url)->assertNotFound();
    expect(file_exists(public_path($r->path)))->toBeFalse();
    $this->actingAs(member($this->biz, 'bookkeeper'))->get($url)->assertOk();
});

it('voiding an expense keeps it on record', function () {
    $e = app(ExpenseService::class)->create('Shell', '2026-11-04', 100, cat('Rent')->id);
    app(ExpenseService::class)->void($e, 'Entered twice by mistake');
    expect(Expense::count())->toBe(1)->and($e->fresh()->voided_at)->not->toBeNull();
    expect(fn () => $e->delete())->toThrow(LogicException::class);
});
