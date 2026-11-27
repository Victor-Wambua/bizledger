<?php

namespace App\Services\Assistant;

class NullPhraser implements Phraser
{
    public function rephrase(string $sentence, array $figures): string
    {
        return $sentence;
    }
}
