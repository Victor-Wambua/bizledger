<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Immutable money value object. Amounts are integer minor units (1 KES = 100 cents).
 * No floats anywhere: parsing and formatting are string based.
 */
final class Money
{
    private function __construct(public readonly int $minor, public readonly string $currency = 'KES') {}

    public static function of(int $minor, string $currency = 'KES'): self
    {
        return new self($minor, $currency);
    }

    public static function zero(string $currency = 'KES'): self
    {
        return new self(0, $currency);
    }

    /** Parse "1,234.50", "(1,234.50)", "-1234.5", "KES 12.00", "1.234,50" is NOT supported (documented). */
    public static function parse(string $text, string $currency = 'KES'): self
    {
        $s = trim($text);
        if ($s === '') {
            throw new InvalidArgumentException('Empty amount');
        }
        $neg = false;
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $neg = true;
            $s = $m[1];
        }
        $s = preg_replace('/^[A-Za-z]{3}\s*/', '', $s);
        $s = str_replace([',', ' ', "\u{00A0}"], '', $s);
        if (str_starts_with($s, '-')) {
            $neg = ! $neg;
            $s = substr($s, 1);
        } elseif (str_starts_with($s, '+')) {
            $s = substr($s, 1);
        }
        if (str_ends_with($s, '-')) { // trailing minus
            $neg = ! $neg;
            $s = substr($s, 0, -1);
        }
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new InvalidArgumentException('Not a valid amount. Use numbers only, for example 1250 or 1,250.50.');
        }
        $minor = ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');

        return new self($neg ? -$minor : $minor, $currency);
    }

    public function plus(self $o): self
    {
        $this->assertSame($o);

        return new self($this->minor + $o->minor, $this->currency);
    }

    public function minus(self $o): self
    {
        $this->assertSame($o);

        return new self($this->minor - $o->minor, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->minor, $this->currency);
    }

    public function abs(): self
    {
        return new self(abs($this->minor), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    /**
     * Split into $parts so that the parts sum exactly to the original (largest-remainder; no cent lost).
     *
     * @return array<int,self>
     */
    public function allocate(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('parts must be >= 1');
        }
        $sign = $this->minor < 0 ? -1 : 1;
        $abs = abs($this->minor);
        $base = intdiv($abs, $parts);
        $rem = $abs % $parts;
        $out = [];
        for ($i = 0; $i < $parts; $i++) {
            $out[] = new self($sign * ($base + ($i < $rem ? 1 : 0)), $this->currency);
        }

        return $out;
    }

    /** Percentage with half-up rounding on integer math: $bps basis points (1% = 100). */
    public function percentBps(int $bps): self
    {
        $sign = $this->minor < 0 ? -1 : 1;
        $v = intdiv(abs($this->minor) * $bps + 5000, 10000);

        return new self($sign * $v, $this->currency);
    }

    public function format(bool $withCurrency = true): string
    {
        $abs = abs($this->minor);
        $str = number_format(intdiv($abs, 100), 0, '.', ',').'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        $str = ($this->minor < 0 ? '-' : '').($withCurrency ? $this->currency.' ' : '').$str;

        return $str;
    }

    public function __toString(): string
    {
        return $this->format();
    }

    private function assertSame(self $o): void
    {
        if ($o->currency !== $this->currency) {
            throw new InvalidArgumentException('Currency mismatch');
        }
    }

    public static function fmt(?int $minor, string $currency = 'KES'): string
    {
        return (new self((int) $minor, $currency))->format();
    }
}
