<?php

namespace App\Services\Recon;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Transaction;
use App\Services\Categoriser;

/**
 * Pure scoring functions with explainable breakdowns. Weights are documented in
 * docs/ACCOUNTING-ASSUMPTIONS.md and pinned by golden tests.
 * Each component: ['key','label','points','max','status' => ok|warn|bad,'note'].
 */
class Scorer
{
    public const THRESHOLD = 50;

    public static function band(int $score): string
    {
        return $score >= 85 ? 'high' : ($score >= 65 ? 'medium' : 'low');
    }

    /** Letters+digits only, lower-case, for reference comparison (INV-1038 == INV1038). */
    public static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    }

    /** Fraction (0..1) of significant tokens of $name found in $text, tolerating 1 typo. */
    public static function nameSimilarity(string $name, string $text): float
    {
        $tok = fn ($s) => array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($s)), fn ($w) => strlen($w) >= 3 && ! in_array($w, ['ltd', 'limited', 'the', 'and', 'co', 'inc'], true)));
        $a = $tok($name);
        $b = $tok($text);
        if (! $a || ! $b) {
            return 0.0;
        }
        $hit = 0;
        foreach ($a as $w) {
            foreach ($b as $x) {
                if ($w === $x || (strlen($w) >= 5 && levenshtein($w, $x) <= 1)) {
                    $hit++;
                    break;
                }
            }
        }

        return $hit / count($a);
    }

    public static function invoice(Transaction $t, Invoice $inv, int $outstanding, string $customerName): array
    {
        $parts = [];
        $amt = $t->amount_minor;
        if ($amt === $outstanding) {
            $parts[] = self::c('amount', 'Amount equals the outstanding balance', 40, 40, 'ok', 'Exact match');
        } elseif ($amt > 0 && $amt < $outstanding) {
            $parts[] = self::c('amount', 'Amount is lower than the outstanding balance', 20, 40, 'warn', 'Possible part payment');
        } else {
            $parts[] = self::c('amount', 'Amount is higher than the outstanding balance', 0, 40, 'bad', 'Would over-pay the invoice');
        }
        $hay = ($t->description.' '.$t->reference);
        if (strlen(self::norm($inv->number)) >= 5 && str_contains(self::norm($hay), self::norm($inv->number))) {
            $parts[] = self::c('reference', "Invoice number {$inv->number} appears in the statement text", 30, 30, 'ok', '');
        } else {
            $parts[] = self::c('reference', 'No invoice number in the statement text', 0, 30, 'warn', '');
        }
        $sim = self::nameSimilarity($customerName, $hay);
        $pts = (int) round($sim * 20);
        $parts[] = self::c('name', $sim >= 0.99 ? "Payer matches customer \"{$customerName}\"" : ($sim > 0 ? 'Payer name partly matches the customer' : 'Payer name does not match the customer'), $pts, 20, $sim >= 0.99 ? 'ok' : ($sim > 0 ? 'warn' : 'bad'), '');
        $days = (int) $inv->issue_date->diffInDays($t->posted_on, false);
        if ($days < 0) {
            $parts[] = self::c('date', 'Payment is dated before the invoice was issued', 0, 10, 'bad', '');
        } else {
            $late = (int) $inv->due_date->diffInDays($t->posted_on, false);
            $parts[] = $late <= 14 ? self::c('date', $late > 0 ? "Paid {$late} day(s) after the due date" : 'Paid within the due date window', 10, 10, 'ok', '') : self::c('date', "Paid {$late} days after the due date", 4, 10, 'warn', '');
        }

        return self::total($parts);
    }

    public static function expense(Transaction $t, Expense $e): array
    {
        $parts = [];
        $parts[] = abs($t->amount_minor) === $e->amount_minor ? self::c('amount', 'Amount equals the expense', 40, 40, 'ok', 'Exact match') : self::c('amount', 'Amount differs from the expense', 0, 40, 'bad', '');
        $d = (int) abs($e->expense_date->diffInDays($t->posted_on, false));
        $parts[] = $d === 0 ? self::c('date', 'Same date', 20, 20, 'ok', '') : ($d <= 2 ? self::c('date', "{$d} day(s) apart", 15, 20, 'ok', '') : ($d <= 5 ? self::c('date', "{$d} days apart", 8, 20, 'warn', '') : self::c('date', "{$d} days apart", 0, 20, 'bad', '')));
        $sim = self::nameSimilarity($e->vendor, $t->description.' '.$t->counterparty);
        $parts[] = self::c('name', $sim >= 0.99 ? "Vendor \"{$e->vendor}\" appears in the statement text" : ($sim > 0 ? 'Vendor name partly matches' : 'Vendor name not found in the statement text'), (int) round($sim * 30), 30, $sim >= 0.99 ? 'ok' : ($sim > 0 ? 'warn' : 'bad'), '');
        $ref = trim((string) $t->reference);
        $parts[] = ($ref !== '' && str_contains(mb_strtolower((string) $e->notes), mb_strtolower($ref))) ? self::c('reference', 'Reference quoted in the expense notes', 10, 10, 'ok', '') : self::c('reference', 'No shared reference', 0, 10, 'warn', '');

        return self::total($parts);
    }

    /** Possible duplicate payment: same account, amount and counterparty text, close in time. */
    public static function duplicate(Transaction $t, Transaction $o): array
    {
        $parts = [];
        $parts[] = $t->amount_minor === $o->amount_minor ? self::c('amount', 'Identical amount', 40, 40, 'ok', '') : self::c('amount', 'Different amount', 0, 40, 'bad', '');
        $d = (int) abs($t->posted_on->diffInDays($o->posted_on, false));
        $parts[] = $d === 0 ? self::c('date', 'Same day', 25, 25, 'warn', '') : self::c('date', "{$d} day(s) apart", 0, 25, 'bad', '');
        $same = Scorer::norm(Categoriser::signature($t->description)) === Scorer::norm(Categoriser::signature($o->description));
        $parts[] = $same ? self::c('name', 'Same payee text', 25, 25, 'warn', '') : self::c('name', 'Different payee text', 0, 25, 'bad', '');
        $parts[] = $t->reference !== $o->reference ? self::c('reference', 'Different receipt references (so not an identical row)', 10, 10, 'warn', 'Could still be a genuine second payment') : self::c('reference', 'Same reference', 0, 10, 'bad', '');

        return self::total($parts);
    }

    private static function c(string $key, string $label, int $pts, int $max, string $status, string $note): array
    {
        return ['key' => $key, 'label' => $label, 'points' => $pts, 'max' => $max, 'status' => $status, 'note' => $note];
    }

    private static function total(array $parts): array
    {
        $score = min(100, array_sum(array_column($parts, 'points')));

        return ['score' => $score, 'band' => self::band($score), 'breakdown' => $parts];
    }
}
