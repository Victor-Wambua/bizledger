<?php

namespace App\Exceptions;

use RuntimeException;

class PeriodLockedException extends RuntimeException
{
    public function __construct(public readonly string $month)
    {
        parent::__construct("Period {$month} is closed. Request a reopen (with a reason) to change it.");
    }
}
