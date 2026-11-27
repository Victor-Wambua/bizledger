<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function money(string $v, ?string $cur = null): int
    {
        return \App\Support\Money::parse($v, $cur ?? app(\App\Tenancy\CurrentBusiness::class)->business()->currency)->minor;
    }

    protected function can(string $perm): void
    {
        abort_unless(app(\App\Tenancy\CurrentBusiness::class)->can($perm), 403, 'Your role does not allow this.');
    }
}
