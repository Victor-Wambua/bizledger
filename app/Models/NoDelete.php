<?php

namespace App\Models;

use LogicException;

/** Guard: financial records are never deleted; append-only models never updated. */
trait NoDelete
{
    public static function bootNoDelete(): void
    {
        static::deleting(fn () => throw new LogicException(static::class.' records are never deleted; post a reversal instead.'));
    }
}
