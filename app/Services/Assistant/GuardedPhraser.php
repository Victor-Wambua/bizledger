<?php

namespace App\Services\Assistant;

/**
 * Wraps any rewording callable (e.g. an external language model adapter, none is bundled) and
 * rejects its output unless every number in it already appears in the computed sentence.
 * Disabled unless config('assistant.phraser') is set; never invoked by tests against a network.
 */
class GuardedPhraser implements Phraser
{
    /** @param callable(string,array):string $inner */
    public function __construct(private $inner) {}

    public function rephrase(string $sentence, array $figures): string
    {
        try {
            $out = (string) ($this->inner)($sentence, $figures);
        } catch (\Throwable) {
            return $sentence;
        }

        return self::numbers($out) === self::numbers($sentence) ? $out : $sentence;
    }

    /** @return array<int,string> sorted unique numeric tokens */
    public static function numbers(string $s): array
    {
        preg_match_all('/\d[\d,]*(?:\.\d+)?/', $s, $m);
        $n = array_unique(array_map(fn ($x) => str_replace(',', '', $x), $m[0]));
        sort($n);

        return array_values($n);
    }
}
