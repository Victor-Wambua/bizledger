<?php

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\CategorisationRule;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ImportBatch;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PaymentAllocation;
use App\Models\PeriodLock;
use App\Models\Receipt;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Services\ExpenseService;
use App\Services\Import\ImportEngine;
use App\Services\InvoiceService;
use App\Services\PeriodService;
use App\Services\Recon\ReconciliationService;
use App\Services\Reports\ReportService;
use App\Tenancy\BelongsToBusiness;
use App\Tenancy\CurrentBusiness;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;

/** Populate EVERY tenant-owned table for a business. Tenant context must be set. */
function populate(): array
{
    $ids = [];
    $t = tx('2026-11-03', 15000, 'TRF ACME BUILDERS LTD REF INV-1001', 'Bank', 'Sales');
    $out = tx('2026-11-04', -2000, 'Shell fuel', 'Till');
    $inv = app(InvoiceService::class)->create('Acme Builders Ltd', '2026-11-01', '2026-11-20', [['description' => 'Goods', 'unit_minor' => 15000]]);
    app(InvoiceService::class)->send($inv);
    $png = tempnam(sys_get_temp_dir(), 'r').'.png';
    $im = imagecreatetruecolor(10, 10);
    imagepng($im, $png);
    $exp = app(ExpenseService::class)->create('Shell', '2026-11-04', 2000, cat('Transport & fuel')->id, null, new UploadedFile($png, 'r.png', 'image/png', null, true));
    app(ReconciliationService::class)->scan();
    $m = ReconciliationMatch::where('target_type', 'invoice')->first();
    app(ReconciliationService::class)->confirm($m);
    app(PeriodService::class)->lock('2026-08');
    CategorisationRule::create(['pattern' => 'shell', 'category_id' => cat('Transport & fuel')->id]);
    $cur = app(CurrentBusiness::class);
    Invitation::create(['email' => 'x@example.test', 'role' => 'viewer', 'token_hash' => hash('sha256', uniqid()), 'invited_by' => $cur->user()->id, 'expires_at' => now()->addDay()]);
    ApiToken::create(['user_id' => $cur->user()->id, 'name' => 't', 'token_hash' => hash('sha256', uniqid())]);
    ApprovalRequest::create(['type' => 'period_reopen', 'payload' => ['month' => '2026-08'], 'requested_by' => $cur->user()->id]);
    $f = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($f, "Date,Narrative,Reference,Debit,Credit,Balance\n05/11/2026,ROW,R1,1.00,,0\n");
    app(ImportEngine::class)->import(acct('Till'), $f, 'a.csv');

    return compact('t', 'out', 'inv', 'exp', 'm');
}

beforeEach(function () {
    $this->ownerA = mkUser();
    $this->ownerB = mkUser();
    $this->a = mkBusiness($this->ownerA, 'Alpha');
    $this->b = mkBusiness($this->ownerB, 'Beta');
    actAs($this->ownerA, $this->a);
    $this->recA = populate();
    actAs($this->ownerB, $this->b);
    $this->recB = populate();
    app(CurrentBusiness::class)->clear();
});

$models = [Account::class, ApiToken::class, ApprovalRequest::class, AuditLog::class, CategorisationRule::class, Category::class, Customer::class, Expense::class, ImportBatch::class, Invitation::class, Invoice::class, PaymentAllocation::class, PeriodLock::class, Receipt::class, ReconciliationMatch::class, Transaction::class, InvoiceItem::class];

it('covers every model that carries business_id (exhaustive guard)', function () {
    $tenantModels = [];
    foreach (glob(app_path('Models/*.php')) as $f) {
        $class = 'App\\Models\\'.basename($f, '.php');
        if (class_exists($class) && in_array(BelongsToBusiness::class, class_uses_recursive($class), true)) {
            $tenantModels[] = $class;
        }
    }
    $listed = [Account::class, ApiToken::class, ApprovalRequest::class, AuditLog::class, CategorisationRule::class, Category::class, Customer::class, Expense::class, ImportBatch::class, Invitation::class, Invoice::class, PaymentAllocation::class, PeriodLock::class, Receipt::class, ReconciliationMatch::class, Transaction::class, InvoiceItem::class];
    expect(array_values(array_diff($tenantModels, $listed)))->toBe([]);
    // every table with a business_id column must belong to a model that uses the trait
    $tables = collect(Schema::getTables())->pluck('name')->filter(fn ($t) => Schema::hasColumn($t, 'business_id'))->values();
    $covered = collect($listed)->map(fn ($c) => (new $c)->getTable())->push('import_profiles', 'business_user')->all();
    expect($tables->diff($covered)->values()->all())->toBe([]);
});

it('fails closed: no active business means no rows and no writes', function () use ($models) {
    foreach ($models as $m) {
        expect($m::count())->toBe(0, $m);
    }
    expect(fn () => Category::create(['name' => 'X', 'kind' => 'income']))->toThrow(RuntimeException::class);
});

it('shows each tenant only its own rows for every model', function () use ($models) {
    foreach ([[$this->ownerA, $this->a, $this->b], [$this->ownerB, $this->b, $this->a]] as [$u, $mine, $theirs]) {
        actAs($u, $mine);
        foreach ($models as $m) {
            $all = $m::withoutGlobalScopes()->get();
            $visible = $m::get();
            expect($visible->count())->toBeGreaterThan(0, "$m has no data for {$mine->name}");
            expect($visible->pluck('business_id')->unique()->all())->toBe([$mine->id], $m);
            expect($visible->count())->toBeLessThan($all->count(), $m);
            // direct lookup of the other tenant's primary keys must miss
            $otherIds = $m::withoutGlobalScopes()->where('business_id', $theirs->id)->pluck('id');
            expect($m::whereIn('id', $otherIds)->count())->toBe(0, $m);
            foreach ($otherIds->take(3) as $id) {
                expect($m::find($id))->toBeNull();
            }
        }
        app(CurrentBusiness::class)->clear();
    }
});

it('refuses to write into or move records between tenants', function () {
    actAs($this->ownerA, $this->a);
    expect(fn () => Category::create(['name' => 'Evil', 'kind' => 'income', 'business_id' => $this->b->id]))->toThrow(RuntimeException::class);
    $t = Transaction::first();
    expect(fn () => $t->update(['business_id' => $this->b->id]))->toThrow(RuntimeException::class);
    // foreign keys: looking up another tenant's account/category/customer by id (as controllers do) misses
    foreach ([Account::class, Category::class, Customer::class, Invoice::class, Expense::class] as $m) {
        $foreign = $m::withoutGlobalScopes()->where('business_id', $this->b->id)->value('id');
        expect(fn () => $m::findOrFail($foreign))->toThrow(ModelNotFoundException::class);
    }
});

it('hides other tenants from the HTTP layer for every record-bound route', function () {
    $other = $this->recB;
    $prefix = '/b/'.$this->b->id;
    $routes = [
        'get' => [
            "$prefix/transactions", "$prefix/reports/cash-flow", "$prefix/settings/audit", "$prefix/dashboard", "$prefix/invoices", "$prefix/reconcile",
            "$prefix/transactions/{$other['t']->id}", "$prefix/invoices/{$other['inv']->id}", "$prefix/customers/{$other['inv']->customer_id}/statement",
            "$prefix/receipts/".Receipt::withoutGlobalScopes()->where('business_id', $this->b->id)->first()->id,
            "$prefix/import/batches/".ImportBatch::withoutGlobalScopes()->where('business_id', $this->b->id)->first()->id,
        ],
    ];
    // positive control: the same kind of URLs work for the rightful owner (so the 404s above are real isolation)
    $mine = '/b/'.$this->a->id;
    $this->actingAs($this->ownerA)->get("$mine/transactions/{$this->recA['t']->id}")->assertOk();
    $this->actingAs($this->ownerA)->get("$mine/invoices/{$this->recA['inv']->id}")->assertOk();
    $this->actingAs($this->ownerA)->get("$mine/customers/{$this->recA['inv']->customer_id}/statement")->assertOk();
    $this->actingAs($this->ownerB)->get("$prefix/transactions/{$other['t']->id}")->assertOk();
    foreach ($routes['get'] as $url) {
        $this->actingAs($this->ownerA)->get($url)->assertNotFound();
    }
    // posting against B's records using A's prefix must also 404 (record scope) and B's prefix too (membership)
    $p = '/b/'.$this->a->id;
    $this->actingAs($this->ownerA)->post("$p/transactions/{$other['t']->id}/categorise", ['category_id' => 1])->assertNotFound();
    $this->actingAs($this->ownerA)->post("$p/transactions/{$other['t']->id}/reverse", ['reason' => 'attempted cross tenant'])->assertNotFound();
    $this->actingAs($this->ownerA)->post("$p/reconcile/matches/{$other['m']->id}/undo", ['reason' => 'attempted cross tenant'])->assertNotFound();
    $this->actingAs($this->ownerA)->post("$p/invoices/{$other['inv']->id}/void", ['reason' => 'attempted cross tenant'])->assertNotFound();
    $this->actingAs($this->ownerA)->post("$p/expenses/{$other['exp']->id}/void", ['reason' => 'attempted cross tenant'])->assertNotFound();
    $this->actingAs($this->ownerA)->post("$p/settings/tokens/".ApiToken::withoutGlobalScopes()->where('business_id', $this->b->id)->first()->id.'/revoke')->assertNotFound();
    expect(Transaction::withoutGlobalScopes()->find($other['t']->id)->category_id)->toBe(cat2($this->b, 'Sales'));
});

function cat2($biz, string $name): int
{
    return Category::withoutGlobalScopes()->where('business_id', $biz->id)->where('name', $name)->value('id');
}

it('does not let non-members even learn that a business exists', function () {
    $outsider = mkUser();
    $this->actingAs($outsider)->get('/b/'.$this->a->id)->assertNotFound();
    $this->actingAs($outsider)->get('/b/999999')->assertNotFound();
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->get('/b/'.$this->a->id)->assertRedirect('/login');
});

it('isolates API tokens per business and prevents using a token against another tenant', function () {
    actAs($this->ownerA, $this->a);
    $plain = 'bl_testtoken_a';
    ApiToken::create(['user_id' => $this->ownerA->id, 'name' => 'a', 'token_hash' => hash('sha256', $plain), 'ability' => 'read']);
    $res = $this->withToken($plain)->getJson('/api/v1/transactions')->assertOk();
    $ids = collect($res->json('data'))->pluck('id');
    expect($ids->isNotEmpty())->toBeTrue();
    expect(Transaction::withoutGlobalScopes()->whereIn('id', $ids)->pluck('business_id')->unique()->all())->toBe([$this->a->id]);
    $this->withToken($plain)->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(1, 'data');
});

it('keeps report totals tenant-specific', function () {
    actAs($this->ownerA, $this->a);
    tx('2026-11-06', 123456, 'Only in A', 'Bank', 'Sales');
    $a = app(ReportService::class)->incomeExpense('2026-11-01', '2026-11-30')['income_minor'];
    actAs($this->ownerB, $this->b);
    $b = app(ReportService::class)->incomeExpense('2026-11-01', '2026-11-30')['income_minor'];
    expect($a - $b)->toBe(123456);
});
