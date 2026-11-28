<?php

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Transaction;
use App\Models\User;
use App\Tenancy\CurrentBusiness;
use Database\Seeders\DemoDataSeeder;

beforeEach(function () {
    (new DemoDataSeeder)->run('2026-11-27');
    app(CurrentBusiness::class)->clear();
    $this->biz = Business::first();
    $this->u = fn (string $role) => User::where('email', "$role@demo.bizledger.test")->first();
    $this->p = '/b/'.$this->biz->id;
    $this->cash = Account::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('kind', 'cash')->first();
    $this->body = fn (array $over = []) => array_merge(['account_id' => $this->cash->id, 'date' => '2026-11-27', 'direction' => 'in', 'amount' => '1,250.50', 'description' => 'Cash sale'], $over);
});

it('offers a one-tap cash sale on Home to roles that may record cash', function (string $role, bool $sees) {
    $r = $this->actingAs(($this->u)($role))->get($this->p)->assertOk();
    $sees ? $r->assertSee('Record a cash sale')->assertSee('dlg-sale', false) : $r->assertDontSee('Record a cash sale');
})->with([['owner', true], ['bookkeeper', true], ['viewer', false]]);

it('records the sale as money in on the cash drawer through the existing cash path', function () {
    $before = Transaction::withoutGlobalScopes()->where('business_id', $this->biz->id)->count();
    $this->actingAs(($this->u)('owner'))->from($this->p)->post($this->p.'/transactions/cash', ($this->body)())->assertRedirect($this->p)->assertSessionHas('ok');
    $tx = Transaction::withoutGlobalScopes()->where('business_id', $this->biz->id)->latest('id')->first();
    expect(Transaction::withoutGlobalScopes()->where('business_id', $this->biz->id)->count())->toBe($before + 1)
        ->and($tx->amount_minor)->toBe(125050)->and($tx->account_id)->toBe($this->cash->id);
    expect(AuditLog::withoutGlobalScopes()->where('business_id', $this->biz->id)->count())->toBeGreaterThan(0);
});

it('refuses an invalid amount with a plain message that does not echo the input', function () {
    $raw = 'abc<script>9</script>';
    $r = $this->actingAs(($this->u)('owner'))->from($this->p)->post($this->p.'/transactions/cash', ($this->body)(['amount' => $raw]));
    $r->assertRedirect($this->p);
    $msg = session('error');
    expect($msg)->toContain('Not a valid amount')->and($msg)->not->toContain('abc')->and($msg)->not->toContain('script');
    $this->actingAs(($this->u)('owner'))->followingRedirects()->from($this->p)->post($this->p.'/transactions/cash', ($this->body)(['amount' => $raw]))->assertDontSee($raw, false);
});

it('does not let a viewer record a cash sale', function () {
    $r = $this->actingAs(($this->u)('viewer'))->from($this->p)->post($this->p.'/transactions/cash', ($this->body)());
    expect($r->status() === 403 || session()->has('error'))->toBeTrue();
});
