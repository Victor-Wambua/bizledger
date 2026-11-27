<?php

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->owner = mkUser();
    $this->biz = mkBusiness($this->owner);
    actAs($this->owner, $this->biz);
    tx('2026-11-03', 500000, 'Customer Payment A', 'Till', 'Sales');
    tx('2026-11-05', -120000, '=HYPERLINK("http://evil.test","x")', 'Till', 'Transport & fuel');
    $this->mk = function (string $ability = 'write', $user = null) {
        actAs($this->owner, $this->biz);
        $plain = 'bl_'.bin2hex(random_bytes(8));
        ApiToken::create(['user_id' => ($user ?? $this->owner)->id, 'name' => 'test', 'token_hash' => hash('sha256', $plain), 'ability' => $ability]);

        return $plain;
    };
});

it('rejects requests without or with a bad or revoked token', function () {
    $this->getJson('/api/v1/transactions')->assertStatus(401);
    $this->withToken('nope')->getJson('/api/v1/transactions')->assertStatus(401);
    $t = ($this->mk)();
    actAs($this->owner, $this->biz);
    ApiToken::first()->update(['revoked_at' => now()]);
    $this->withToken($t)->getJson('/api/v1/transactions')->assertStatus(401);
});

it('stores only a hash of the token', function () {
    $t = ($this->mk)();
    expect(ApiToken::withoutGlobalScopes()->first()->token_hash)->toBe(hash('sha256', $t))->and(ApiToken::withoutGlobalScopes()->where('token_hash', $t)->exists())->toBeFalse();
});

it('lists and filters transactions with integer minor units', function () {
    $t = ($this->mk)('read');
    $r = $this->withToken($t)->getJson('/api/v1/transactions?q=Customer')->assertOk();
    expect($r->json('data.0.amount_minor'))->toBe(500000)->and($r->json('meta.total'))->toBe(1)->and($r->json('data.0.origin'))->toBe('synthetic test data');
    $this->withToken($t)->getJson('/api/v1/accounts')->assertOk()->assertJsonPath('data.0.balance_minor', 100000);
});

it('read tokens cannot write; write tokens follow the owner role', function () {
    $r = ($this->mk)('read');
    $w = ($this->mk)('write');
    $body = ['account_id' => acct('Cash')->id, 'date' => '2026-11-10', 'amount_minor' => 5000, 'description' => 'Cash sale via API'];
    $this->withToken($r)->postJson('/api/v1/transactions/cash', $body)->assertStatus(403);
    $this->withToken($w)->postJson('/api/v1/transactions/cash', $body)->assertCreated();
    actAs($this->owner, $this->biz);
    expect(Transaction::where('description', 'Cash sale via API')->exists())->toBeTrue();
    $this->withToken($w)->postJson('/api/v1/transactions/cash', ['amount_minor' => 0])->assertStatus(422);
});

it('a token owned by a viewer cannot write even if it says write', function () {
    $v = member($this->biz, 'viewer');
    $t = ($this->mk)('write', $v);
    $this->withToken($t)->postJson('/api/v1/invoices', ['customer' => 'X', 'issue_date' => '2026-11-01', 'due_date' => '2026-11-02', 'items' => [['description' => 'a', 'unit_minor' => 5]]])->assertStatus(403);
});

it('creates invoices with validation errors as JSON, and exposes domain errors with status codes', function () {
    $w = ($this->mk)();
    $this->withToken($w)->postJson('/api/v1/invoices', ['customer' => 'Acme', 'issue_date' => '2026-11-01', 'due_date' => '2026-11-15', 'items' => [['description' => 'a', 'quantity' => 2, 'unit_minor' => 2500]]])
        ->assertCreated()->assertJsonPath('data.total_minor', 5000)->assertJsonPath('data.number', 'INV-1001');
    $this->withToken($w)->postJson('/api/v1/invoices', ['customer' => 'Acme', 'issue_date' => '2026-11-10', 'due_date' => '2026-11-01', 'items' => []])->assertStatus(422)->assertJsonStructure(['errors']);
    actAs($this->owner, $this->biz);
    app(PeriodService::class)->lock('2026-09');
    $this->withToken($w)->postJson('/api/v1/transactions/cash', ['account_id' => acct('Cash')->id, 'date' => '2026-09-05', 'amount_minor' => 5, 'description' => 'late'])->assertStatus(423);
});

it('serves reports and the assistant with traceable output over the API', function () {
    $t = ($this->mk)('read');
    $this->withToken($t)->getJson('/api/v1/reports/income-expense?from=2026-11-01&to=2026-11-30')->assertOk()->assertJsonPath('data.income_minor', 500000)->assertJsonPath('data.expense_minor', 120000);
    $this->withToken($t)->getJson('/api/v1/reports/cash-flow?from=2026-11-01&to=2026-11-30')->assertOk()->assertJsonPath('data.reconciles', true);
    $r = $this->withToken($t)->postJson('/api/v1/assistant', ['question' => 'How much cash do I have available?'])->assertOk();
    expect($r->json('data.supported'))->toBeTrue()->and($r->json('data.figures_minor.cash'))->toBe(100000 + 500000 - 120000)->and($r->json('data.queries'))->not->toBeEmpty();
    $this->withToken($t)->postJson('/api/v1/assistant', ['question' => 'Will I be rich?'])->assertOk()->assertJsonPath('data.supported', false);
    $this->withToken($t)->getJson('/api/v1/reports/cash-flow')->assertStatus(422);
});

it('a bookkeeper token cannot read reports (role limits tokens)', function () {
    $t = ($this->mk)('write', member($this->biz, 'bookkeeper'));
    $this->withToken($t)->getJson('/api/v1/reports/cash-flow?from=2026-11-01&to=2026-11-30')->assertStatus(403);
});

it('documents every API route in the OpenAPI file', function () {
    $spec = file_get_contents(base_path('docs/openapi.yaml'));
    expect($spec)->toContain('openapi: 3.0.3');
    $routes = collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/') && $r->uri() !== 'api/v1/openapi.yaml');
    expect($routes->count())->toBeGreaterThan(8);
    foreach ($routes as $r) {
        $path = '/'.substr($r->uri(), strlen('api/v1/'));
        expect(str_contains($spec, "  $path:"))->toBeTrue("route $path missing from OpenAPI");
        $method = strtolower(collect($r->methods())->first(fn ($m) => ! in_array($m, ['HEAD'])));
        $block = substr($spec, strpos($spec, "  $path:"));
        $block = explode("\n  /", $block)[0];
        expect(str_contains($block, "    $method:"))->toBeTrue("$method $path missing");
    }
    $this->get('/api/v1/openapi.yaml')->assertOk();
});

it('is rate limited', function () {
    $t = ($this->mk)('read');
    $codes = [];
    for ($i = 0; $i < 125; $i++) {
        $codes[] = $this->withToken($t)->getJson('/api/v1/business')->status();
    }
    expect(in_array(429, $codes, true))->toBeTrue();
});

// ---- exports ----
it('exports transactions to CSV with the same rows the screen filter selects and neutralises formulas', function () {
    $res = $this->actingAs($this->owner)->get(route('export', [$this->biz, 'transactions', 'csv', 'month' => '2026-11']));
    $res->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $csv = $res->streamedContent();
    $rows = array_map('str_getcsv', array_filter(explode("\n", ltrim($csv, "\xEF\xBB\xBF"))));
    expect($rows[0])->toBe(['Date', 'Account', 'Description', 'Reference', 'Amount', 'Category', 'Reconciliation', 'Origin'])->and(count($rows) - 1)->toBe(2);
    expect($csv)->toContain('5000.00')->toContain("'=HYPERLINK")->and($csv)->not->toContain(',=HYPERLINK');
    $filtered = $this->actingAs($this->owner)->get(route('export', [$this->biz, 'transactions', 'csv', 'q' => 'Customer']))->streamedContent();
    expect(substr_count($filtered, "\n"))->toBe(2);
});

it('exports Excel that opens and holds the exact report numbers', function () {
    $res = $this->actingAs($this->owner)->get(route('export', [$this->biz, 'income-expense', 'xlsx', 'month' => '2026-11']));
    $res->assertOk();
    $f = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    file_put_contents($f, $res->getContent());
    $rows = IOFactory::load($f)->getActiveSheet()->toArray();
    $total = collect($rows)->first(fn ($r) => str_starts_with((string) $r[0], 'TOTAL'));
    expect($total[1])->toBe('5000.00')->and($total[2])->toBe('1200.00')->and($rows[0])->toBe(['Category', 'Income', 'Expense', 'Transactions']);
});

it('exports a PDF with the PDF signature', function () {
    $res = $this->actingAs($this->owner)->get(route('export', [$this->biz, 'cash-flow', 'pdf', 'month' => '2026-11']));
    $res->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr($res->getContent(), 0, 5))->toBe('%PDF-');
});

it('protects exports by permission and audits every download', function () {
    $bk = member($this->biz, 'bookkeeper');
    $this->actingAs($bk)->get(route('export', [$this->biz, 'transactions', 'csv']))->assertForbidden();
    $this->actingAs(member($this->biz, 'viewer'))->get(route('export', [$this->biz, 'income-expense', 'csv']))->assertOk();
    $this->actingAs($this->owner)->get(route('export', [$this->biz, 'nonsense', 'csv']))->assertNotFound();
    expect(AuditLog::withoutGlobalScopes()->where('action', 'export.downloaded')->count())->toBe(1);
});

it('exports invoices, outstanding and audit CSVs', function () {
    $s = app(InvoiceService::class);
    $s->send($s->create('Acme', '2026-11-01', '2026-11-10', [['description' => 'x', 'unit_minor' => 12345]]));
    foreach (['invoices', 'outstanding', 'audit'] as $what) {
        $csv = $this->actingAs($this->owner)->get(route('export', [$this->biz, $what, 'csv']))->streamedContent();
        expect(strlen($csv))->toBeGreaterThan(20);
    }
    expect($this->actingAs($this->owner)->get(route('export', [$this->biz, 'invoices', 'csv']))->streamedContent())->toContain('123.45');
});
