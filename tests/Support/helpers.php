<?php

use App\Models\Account;
use App\Models\Business;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BusinessService;
use App\Services\TransactionService;
use App\Tenancy\CurrentBusiness;

function mkUser(?string $email = null, string $name = 'Test User'): User
{
    static $n = 0;
    $n++;

    return User::create(['name' => $name.' '.$n, 'email' => $email ?? "user{$n}@example.test", 'password' => 'password-1234']);
}

/** Business with an owner and three accounts (bank, mobile money, cash). Leaves tenant context cleared. */
function mkBusiness(?User $owner = null, string $name = 'Test Biz', string $currency = 'KES'): Business
{
    $owner ??= mkUser();

    return app(BusinessService::class)->create($owner, $name, 'retail', $currency, 1, [
        ['name' => 'Bank', 'kind' => 'bank', 'opening_minor' => 100000],
        ['name' => 'Till', 'kind' => 'mobile_money', 'opening_minor' => 0],
        ['name' => 'Cash', 'kind' => 'cash', 'opening_minor' => 0],
    ]);
}

function actAs(User $u, Business $b): CurrentBusiness
{
    $cur = app(CurrentBusiness::class);
    $cur->set($b, $u, $u->roleIn($b));

    return $cur;
}

function member(Business $b, string $role): User
{
    $u = mkUser();
    $b->users()->attach($u->id, ['role' => $role]);

    return $u;
}

function acct(string $name = 'Bank'): Account
{
    return Account::where('name', $name)->firstOrFail();
}

function cat(string $name): Category
{
    return Category::where('name', $name)->firstOrFail();
}

/** Insert a ledger row directly (bypasses import). Tenant context must be set. */
function tx(string $date, int $amountMinor, string $desc = 'Row', ?string $account = 'Bank', ?string $category = null, ?string $ref = null): Transaction
{
    static $i = 0;
    $i++;
    $a = acct($account);

    return Transaction::create([
        'account_id' => $a->id, 'posted_on' => $date, 'description' => $desc, 'reference' => $ref, 'amount_minor' => $amountMinor,
        'currency' => 'KES', 'kind' => 'import', 'category_id' => $category ? cat($category)->id : null, 'category_source' => $category ? 'user' : null,
        'fingerprint' => sha1("t{$i}-".microtime(true).$desc), 'origin' => 'synthetic test data',
    ]);
}

function fxpath(string $name): string
{
    return __DIR__.'/../fixtures/'.$name;
}
