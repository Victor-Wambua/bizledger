<?php

namespace App\Services\Import;

/**
 * Built-in mapping presets. Every layout here is SYNTHETIC: modelled on publicly described
 * statement shapes, not copied from any institution's real export. See docs/IMPORT-FORMATS.md.
 */
class StatementFormats
{
    public const PRESETS = [
        'mpesa_csv' => [
            'name' => 'M-Pesa style statement (CSV)',
            'signature' => ['receipt no', 'completion time', 'details', 'paid in', 'withdrawn'],
            'mapping' => [
                'date' => ['column' => 'Completion Time', 'formats' => ['Y-m-d H:i:s', 'd-m-Y H:i:s', 'Y-m-d H:i']],
                'description' => 'Details',
                'reference' => 'Receipt No.',
                'amount' => ['mode' => 'in_out', 'in' => 'Paid In', 'out' => 'Withdrawn'],
                'skip_unless' => ['column' => 'Transaction Status', 'equals' => 'Completed'],
                'balance' => 'Balance',
            ],
        ],
        'bank_debit_credit_csv' => [
            'name' => 'Generic bank CSV (debit / credit columns)',
            'signature' => ['date', 'narrative', 'reference', 'debit', 'credit'],
            'mapping' => [
                'date' => ['column' => 'Date', 'formats' => ['d/m/Y', 'd-m-Y', 'Y-m-d']],
                'description' => 'Narrative',
                'reference' => 'Reference',
                'amount' => ['mode' => 'debit_credit', 'debit' => 'Debit', 'credit' => 'Credit'],
                'balance' => 'Balance',
            ],
        ],
        'bank_signed_xlsx' => [
            'name' => 'Generic bank statement (signed amount, CSV or Excel)',
            'signature' => ['posting date', 'description', 'amount', 'currency'],
            'mapping' => [
                'date' => ['column' => 'Posting Date', 'formats' => ['Y-m-d', 'd/m/Y', 'm/d/Y']],
                'description' => 'Description',
                'reference' => 'Ref',
                'amount' => ['mode' => 'signed', 'column' => 'Amount'],
                'balance' => 'Balance',
            ],
        ],
    ];

    /** @param array<int,string> $headers */
    public static function detect(array $headers): ?string
    {
        $h = array_map(fn ($x) => trim(preg_replace('/[^a-z0-9 ]/', '', mb_strtolower((string) $x))), $headers);
        $best = null;
        $bestScore = 0;
        foreach (self::PRESETS as $key => $p) {
            $score = count(array_intersect($p['signature'], $h));
            if ($score === count($p['signature']) || ($score >= count($p['signature']) - 1 && $key === 'bank_signed_xlsx' && in_array('amount', $h, true))) {
                if ($score > $bestScore) {
                    $best = $key;
                    $bestScore = $score;
                }
            }
        }

        return $best;
    }

    public static function mapping(string $key): array
    {
        return self::PRESETS[$key]['mapping'];
    }
}
