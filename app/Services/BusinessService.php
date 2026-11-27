<?php

namespace App\Services;

use App\Exceptions\ForbiddenAction;
use App\Models\Account;
use App\Models\Business;
use App\Models\Category;
use App\Models\Invitation;
use App\Models\User;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class BusinessService
{
    public const ROLES = ['owner', 'accountant', 'bookkeeper', 'viewer'];

    public const CURRENCIES = ['KES', 'UGX', 'TZS', 'RWF', 'USD', 'EUR', 'GBP'];

    public const DEFAULT_CATEGORIES = [
        ['Sales', 'income'], ['Invoice payment', 'income'], ['Owner top-up', 'income'], ['Other income', 'income'],
        ['Stock purchases', 'expense'], ['Rent', 'expense'], ['Salaries', 'expense'], ['Utilities', 'expense'], ['Transport & fuel', 'expense'],
        ['Airtime & data', 'expense'], ['Bank charges', 'expense'], ['Owner drawings', 'expense'], ['Repairs', 'expense'], ['Other expense', 'expense'],
        ['Transfer', 'transfer'],
    ];

    public function __construct(private CurrentBusiness $cur) {}

    /** @param array<int,array{name:string,kind:string,opening_minor?:int}> $accounts */
    public function create(User $owner, string $name, string $type, string $currency, int $fyStartMonth, array $accounts, bool $demo = false): Business
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Business name is required (up to 120 characters).');
        }
        if (! in_array($currency, self::CURRENCIES, true)) {
            throw new InvalidArgumentException('Unsupported currency.');
        }
        if ($fyStartMonth < 1 || $fyStartMonth > 12) {
            throw new InvalidArgumentException('Financial year start must be a month 1-12.');
        }
        if (! $accounts) {
            throw new InvalidArgumentException('Add at least one account.');
        }

        return DB::transaction(function () use ($owner, $name, $type, $currency, $fyStartMonth, $accounts, $demo) {
            $b = Business::create(['name' => $name, 'type' => $type, 'currency' => $currency, 'fy_start_month' => $fyStartMonth, 'is_demo' => $demo, 'created_by' => $owner->id]);
            $b->users()->attach($owner->id, ['role' => 'owner']);
            $prevB = $this->cur->business();
            $prevU = $this->cur->user();
            $prevR = $this->cur->role();
            $this->cur->set($b, $owner, 'owner');
            try {
                foreach (self::DEFAULT_CATEGORIES as [$n, $k]) {
                    Category::create(['name' => $n, 'kind' => $k, 'is_system' => $n === 'Transfer']);
                }
                foreach ($accounts as $a) {
                    if (! in_array($a['kind'], ['bank', 'mobile_money', 'cash'], true) || trim($a['name']) === '') {
                        throw new InvalidArgumentException('Each account needs a name and a kind (bank, mobile_money, cash).');
                    }
                    Account::create(['name' => trim($a['name']), 'kind' => $a['kind'], 'currency' => $currency, 'opening_minor' => $a['opening_minor'] ?? 0, 'opening_date' => $a['opening_date'] ?? null, 'mask' => $a['mask'] ?? null]);
                }
                app(AuditService::class)->record('business.created', null, null, ['name' => $name, 'currency' => $currency]);
            } finally {
                if ($prevB) {
                    $this->cur->set($prevB, $prevU, $prevR);
                } else {
                    $this->cur->clear();
                }
            }

            return $b;
        });
    }

    /** Returns the plaintext token ONCE; only its hash is stored. */
    public function invite(string $email, string $role): array
    {
        if (! $this->cur->can('team.manage')) {
            throw new ForbiddenAction('Only the owner can invite people.');
        }
        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        if (! in_array($role, self::ROLES, true) || $role === 'owner') {
            throw new InvalidArgumentException('Choose accountant, bookkeeper or viewer.');
        }
        $token = Str::random(40);
        $inv = Invitation::create(['email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token), 'invited_by' => $this->cur->user()->id, 'expires_at' => now()->addDays(7)]);
        app(AuditService::class)->record('team.invited', $inv, null, ['email' => $email, 'role' => $role]);

        return [$inv, $token];
    }

    public function accept(string $token, User $user): Business
    {
        $inv = Invitation::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
        if (! $inv || $inv->accepted_at || $inv->revoked_at || $inv->expires_at->isPast()) {
            throw new InvalidArgumentException('This invitation is invalid or has expired.');
        }
        if (mb_strtolower($user->email) !== $inv->email) {
            throw new InvalidArgumentException('This invitation was sent to a different email address.');
        }
        $b = Business::findOrFail($inv->business_id);
        DB::transaction(function () use ($inv, $user, $b) {
            $b->users()->syncWithoutDetaching([$user->id => ['role' => $inv->role]]);
            $inv->forceFill(['accepted_at' => now()])->save();
            $prev = [$this->cur->business(), $this->cur->user(), $this->cur->role()];
            $this->cur->set($b, $user, $inv->role);
            app(AuditService::class)->record('team.accepted', null, null, ['email' => $inv->email, 'role' => $inv->role]);
            $prev[0] ? $this->cur->set(...$prev) : $this->cur->clear();
        });

        return $b;
    }

    public function changeRole(User $member, string $role): void
    {
        if (! $this->cur->can('team.manage')) {
            throw new ForbiddenAction('Only the owner can change roles.');
        }
        if (! in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('Unknown role.');
        }
        $b = $this->cur->business();
        $current = $member->roleIn($b);
        if ($current === 'owner' && $role !== 'owner' && $b->users()->wherePivot('role', 'owner')->count() <= 1) {
            throw new InvalidArgumentException('A business needs at least one owner.');
        }
        $b->users()->updateExistingPivot($member->id, ['role' => $role]);
        app(AuditService::class)->record('team.role_changed', null, ['user' => $member->email, 'role' => $current], ['user' => $member->email, 'role' => $role]);
    }
}
