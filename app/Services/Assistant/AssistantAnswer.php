<?php

namespace App\Services\Assistant;

class AssistantAnswer
{
    /** @param array<int,string> $queries @param array<int,array> $rows @param array<string,int> $figures minor-unit figures that appear in the sentence */
    public function __construct(
        public readonly bool $supported,
        public readonly ?string $intent,
        public readonly string $sentence,
        public readonly array $queries = [],
        public readonly array $rows = [],
        public readonly array $figures = [],
        public readonly ?string $note = null,
        public readonly ?string $period = null,
    ) {}
}
