<?php

namespace App\Services\Assistant;

/** Optional, default-OFF phrasing layer. It may reword the sentence but can never add numbers. */
interface Phraser
{
    public function rephrase(string $sentence, array $figures): string;
}
