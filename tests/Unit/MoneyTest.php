<?php

use App\Support\Money;

it('parses common amount notations into integer minor units', function (string $in, int $minor) {
    expect(Money::parse($in)->minor)->toBe($minor);
})->with([
    ['1,234.50', 123450], ['0.05', 5], ['12', 1200], ['-45.5', -4550], ['(1,000.00)', -100000], ['KES 12.30', 1230],
    ['1234.5', 123450], ['+7.00', 700], ['100.00-', -10000], ['0', 0], ['9,999,999.99', 999999999],
]);

it('rejects malformed amounts instead of guessing', function (string $in) {
    expect(fn () => Money::parse($in))->toThrow(InvalidArgumentException::class);
})->with(['abc', '', '1.234', '1,2,3.456', '12.3.4', '--5', '1e5']);

it('never uses floating point for formatting', function () {
    expect(Money::of(123456789)->format())->toBe('KES 1,234,567.89')
        ->and(Money::of(-5)->format())->toBe('-KES 0.05')
        ->and(Money::of(100, 'USD')->format())->toBe('USD 1.00')
        ->and(Money::of(1)->format(false))->toBe('0.01');
});

it('allocates so that the parts always sum to the whole (property)', function () {
    mt_srand(11);
    for ($i = 0; $i < 500; $i++) {
        $amount = mt_rand(-1_000_000, 1_000_000);
        $parts = mt_rand(1, 13);
        $split = Money::of($amount)->allocate($parts);
        expect(count($split))->toBe($parts)
            ->and(array_sum(array_map(fn ($m) => $m->minor, $split)))->toBe($amount);
        $values = array_map(fn ($m) => abs($m->minor), $split);
        expect(max($values) - min($values))->toBeLessThanOrEqual(1);
    }
});

it('rounds percentages half-up on integer math', function () {
    expect(Money::of(1000)->percentBps(1600)->minor)->toBe(160)   // 16%
        ->and(Money::of(5)->percentBps(5000)->minor)->toBe(3)      // 2.5 -> 3
        ->and(Money::of(-5)->percentBps(5000)->minor)->toBe(-3)
        ->and(Money::of(1)->percentBps(4999)->minor)->toBe(0);
});

it('refuses to mix currencies', function () {
    expect(fn () => Money::of(1, 'KES')->plus(Money::of(1, 'USD')))->toThrow(InvalidArgumentException::class);
});

it('adds and subtracts exactly', function () {
    $sum = 0;
    $m = Money::zero();
    for ($i = 1; $i <= 1000; $i++) {
        $m = $m->plus(Money::of($i * 7));
        $sum += $i * 7;
    }
    expect($m->minor)->toBe($sum)->and($m->minus(Money::of($sum))->isZero())->toBeTrue();
});
