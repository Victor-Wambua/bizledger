<?php

use App\Models\Account;
use App\Models\Business;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BusinessService;
use App\Services\Reports\ReportService;
use App\Support\Money;
use App\Tenancy\CurrentBusiness;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Contracts\Http\Kernel;

beforeEach(function () {
    (new DemoDataSeeder)->run('2026-11-27');
    app(CurrentBusiness::class)->clear();
    $this->biz = Business::first();
    $this->u = fn (string $role) => User::where('email', "$role@demo.bizledger.test")->first();
    $this->p = '/b/'.$this->biz->id;
});

$pages = ['', '/transactions', '/categorise', '/reconcile', '/reconcile?tab=unmatched', '/reconcile?tab=matched', '/import', '/invoices', '/invoices?status=overdue', '/expenses', '/reports/cash-flow', '/reports/income-expense', '/reports/expense-breakdown', '/reports/outstanding', '/reports/monthly', '/assistant', '/recurring', '/settings/business', '/settings/team', '/settings/periods', '/settings/audit', '/settings/rules', '/settings/tokens', '/settings/security'];

it('renders every page for the owner without errors and labels demo data', function () use ($pages) {
    foreach ($pages as $path) {
        $r = $this->actingAs(($this->u)('owner'))->get($this->p.$path);
        $r->assertOk();
        $r->assertSee('Synthetic demonstration data');
        $r->assertDontSee('Whoops');
    }
});

it('dashboard figures come from the ledger', function () {
    $pos = app(ReportService::class);
    actAs(($this->u)('owner'), $this->biz);
    $total = $pos->cashPosition()['total_minor'];
    app(CurrentBusiness::class)->clear();
    $this->actingAs(($this->u)('owner'))->get($this->p)->assertSee(Money::fmt($total));
});

it('enforces the role matrix on pages', function (string $role, string $path, int $status) {
    $this->actingAs(($this->u)($role))->get($this->p.$path)->assertStatus($status);
})->with([
    ['accountant', '/reports/cash-flow', 200], ['accountant', '/settings/periods', 200],
    ['bookkeeper', '/reports/cash-flow', 403], ['bookkeeper', '/assistant', 403], ['bookkeeper', '/import', 200], ['bookkeeper', '/reconcile', 200], ['bookkeeper', '/categorise', 200],
    ['viewer', '/reports/cash-flow', 200], ['viewer', '/assistant', 200], ['viewer', '/transactions', 200],
]);

function denied($r): void
{
    $ok = $r->status() === 403 || ($r->status() === 302 && session()->has('error'));
    expect($ok)->toBeTrue('expected a refusal, got '.$r->status());
}

it('enforces the role matrix on actions', function () {
    $tx = Transaction::withoutGlobalScopes()->where('business_id', $this->biz->id)->whereNull('category_id')->where('posted_on', '>=', '2026-10-01')->first();
    $cat = Category::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('name', 'Rent')->first();
    // viewer: cannot categorise, import, create invoices, lock periods, invite
    $v = ($this->u)('viewer');
    denied($this->actingAs($v)->post("{$this->p}/transactions/{$tx->id}/categorise", ['category_id' => $cat->id]));
    expect($tx->fresh()->category_id)->toBeNull();
    denied($this->actingAs($v)->post("{$this->p}/settings/periods/lock", ['month' => '2026-10']));
    denied($this->actingAs($v)->post("{$this->p}/settings/team/invite", ['email' => 'a@b.test', 'role' => 'viewer']));
    denied($this->actingAs($v)->post("{$this->p}/invoices", ['customer' => 'X', 'issue_date' => '2026-11-01', 'due_date' => '2026-11-02', 'description' => 'd', 'amount' => '1.00']));
    denied($this->actingAs($v)->post("{$this->p}/reconcile/scan"));
    // bookkeeper may categorise but not lock or invite
    $b = ($this->u)('bookkeeper');
    $this->actingAs($b)->post("{$this->p}/transactions/{$tx->id}/categorise", ['category_id' => $cat->id])->assertRedirect();
    expect($tx->fresh()->category_id)->toBe($cat->id);
    denied($this->actingAs($b)->post("{$this->p}/settings/periods/lock", ['month' => '2026-10']));
    denied($this->actingAs($b)->post("{$this->p}/settings/team/invite", ['email' => 'a@b.test', 'role' => 'viewer']));
    // accountant may lock but not invite (owner only)
    $a = ($this->u)('accountant');
    denied($this->actingAs($a)->post("{$this->p}/settings/team/invite", ['email' => 'a@b.test', 'role' => 'viewer']));
    // reverse needs transactions.correct: bookkeeper no
    denied($this->actingAs($b)->post("{$this->p}/transactions/{$tx->id}/reverse", ['reason' => 'trying as bookkeeper']));
});

it('shows a locked period note and blocks categorising a closed-month transaction over HTTP', function () {
    $locked = Transaction::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('posted_on', '<', '2026-10-01')->first();
    expect($locked)->not->toBeNull();
    $this->actingAs(($this->u)('owner'))->get("{$this->p}/transactions/{$locked->id}")->assertSee('is closed');
    $cat = Category::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('name', 'Rent')->first();
    $r = $this->actingAs(($this->u)('owner'))->post("{$this->p}/transactions/{$locked->id}/categorise", ['category_id' => $cat->id]);
    $r->assertSessionHas('error');
});

it('every POST form carries a CSRF token and the CSRF middleware is active in the web group', function () {
    $missing = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f) {
        if (! str_ends_with($f->getFilename(), '.blade.php')) {
            continue;
        }
        $src = file_get_contents($f->getPathname());
        preg_match_all('/<form[^>]*method="post"[^>]*>(.{0,200})/is', $src, $m);
        foreach ($m[0] as $i => $form) {
            if (! str_contains($form, '@csrf')) {
                $missing[] = $f->getFilename().': '.substr($form, 0, 80);
            }
        }
    }
    expect($missing)->toBe([]);
    $mw = collect(app(Kernel::class)->getMiddlewareGroups()['web'])->implode(',');
    expect($mw)->toContain('PreventRequestForgery');
});

it('sets safe response behaviour on login: rate limit after repeated failures', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->post('/login', ['email' => 'owner@demo.bizledger.test', 'password' => 'wrong-'.$i]);
    }
    $this->post('/login', ['email' => 'owner@demo.bizledger.test', 'password' => 'wrong'])->assertStatus(429);
});

it('exposes a health endpoint without authentication', function () {
    $this->getJson('/health')->assertOk()->assertJson(['status' => 'ok', 'database' => 'ok']);
    $this->get('/up')->assertOk();
});

it('login, register validation and logout work', function () {
    $this->get('/login')->assertOk()->assertSee('Sign in');
    $this->post('/login', ['email' => 'owner@demo.bizledger.test', 'password' => 'nope'])->assertSessionHasErrors('email');
    $this->post('/register', ['name' => 'A', 'email' => 'new@example.test', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post('/register', ['name' => 'New Person', 'email' => 'new@example.test', 'password' => 'long-enough-pass-1', 'password_confirmation' => 'long-enough-pass-1'])->assertRedirect(route('businesses.index'));
    $this->assertAuthenticated();
    $this->post('/logout')->assertRedirect('/login');
});

it('creates a business through the onboarding form with accounts and opening balances', function () {
    $u = mkUser();
    $this->actingAs($u)->post('/businesses', ['name' => 'Fresh Shop', 'type' => 'retail', 'currency' => 'KES', 'fy_start_month' => 7, 'accounts' => [['name' => 'Till', 'kind' => 'mobile_money', 'opening' => '1,500.50'], ['name' => '', 'kind' => 'cash', 'opening' => '0']]])->assertRedirect();
    $b = Business::where('name', 'Fresh Shop')->first();
    expect($b->fy_start_month)->toBe(7)->and($b->users()->first()->pivot->role)->toBe('owner');
    actAs($u, $b);
    expect(Account::count())->toBe(1)->and(Account::first()->opening_minor)->toBe(150050)->and(Category::count())->toBeGreaterThan(10);
    $this->actingAs($u)->post('/businesses', ['name' => '', 'type' => 'retail', 'currency' => 'KES', 'fy_start_month' => 1, 'accounts' => [['name' => 'x', 'kind' => 'bank']]])->assertSessionHasErrors('name');
    $this->actingAs($u)->post('/businesses', ['name' => 'Bad', 'type' => 'retail', 'currency' => 'XXX', 'fy_start_month' => 1, 'accounts' => [['name' => 'x', 'kind' => 'bank']]])->assertSessionHasErrors('currency');
});

it('supports multiple businesses per user with separate roles', function () {
    $u = mkUser();
    $a = mkBusiness($u, 'One');
    $b = mkBusiness(mkUser(), 'Two');
    $b->users()->attach($u->id, ['role' => 'viewer']);
    expect($u->roleIn($a))->toBe('owner')->and($u->roleIn($b))->toBe('viewer');
    $this->actingAs($u)->get('/businesses')->assertOk()->assertSee('One')->assertSee('Two');
    $this->actingAs($u)->get("/b/{$b->id}/settings/team")->assertOk();
    denied($this->actingAs($u)->post("/b/{$b->id}/settings/periods/lock", ['month' => '2026-10']));
    $this->actingAs($u)->post("/b/{$a->id}/settings/periods/lock", ['month' => '2026-10'])->assertRedirect();
});

it('invites a person by single-use token, enforces the invited email and role', function () {
    $owner = ($this->u)('owner');
    actAs($owner, $this->biz);
    [$inv, $token] = app(BusinessService::class)->invite('newperson@example.test', 'bookkeeper');
    expect($inv->token_hash)->not->toBe($token)->and($inv->token_hash)->toBe(hash('sha256', $token));
    app(CurrentBusiness::class)->clear();
    $wrong = mkUser('other@example.test');
    $this->actingAs($wrong)->get("/invitations/$token")->assertSessionHas('error');
    $right = mkUser('newperson@example.test');
    $this->actingAs($right)->get("/invitations/$token")->assertRedirect("/b/{$this->biz->id}");
    expect($right->roleIn($this->biz))->toBe('bookkeeper');
    $this->actingAs($right)->get("/invitations/$token")->assertSessionHas('error'); // single use
    // expired
    actAs($owner, $this->biz);
    [$inv2, $t2] = app(BusinessService::class)->invite('late@example.test', 'viewer');
    $inv2->forceFill(['expires_at' => now()->subMinute()])->save();
    app(CurrentBusiness::class)->clear();
    $this->actingAs(mkUser('late@example.test'))->get("/invitations/$t2")->assertSessionHas('error');
});

it('cannot demote the last owner or invite someone as owner', function () {
    $owner = ($this->u)('owner');
    actAs($owner, $this->biz);
    expect(fn () => app(BusinessService::class)->changeRole($owner, 'viewer'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(BusinessService::class)->invite('x@example.test', 'owner'))->toThrow(InvalidArgumentException::class);
});

it('serves pages without inline scripts or inline event handlers (CSP-safe)', function () {
    foreach (['', '/reports/income-expense', '/import', '/expenses'] as $path) {
        $html = $this->actingAs(($this->u)('owner'))->get($this->p.$path)->getContent();
        expect($html)->not->toMatch('/\son[a-z]+="/i')
            ->and($html)->not->toMatch('/<script(?![^>]*\ssrc=)[^>]*>/i');
    }
});

it('gives money inputs a numeric keyboard and a plain-language pattern hint', function () {
    $this->actingAs(($this->u)('owner'))->get($this->p.'/expenses')
        ->assertSee('inputmode="decimal"', false)->assertSee('Numbers only, for example 1250', false);
});
