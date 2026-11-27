<?php

namespace App\Http\Controllers;

use App\Support\Money;
use App\Tenancy\CurrentBusiness;

abstract class Controller
{
    protected function money(string $v, ?string $cur = null): int
    {
        return Money::parse($v, $cur ?? app(CurrentBusiness::class)->business()->currency)->minor;
    }

    protected function can(string $perm): void
    {
        abort_unless(app(CurrentBusiness::class)->can($perm), 403, 'Your role does not allow this.');
    }
}
