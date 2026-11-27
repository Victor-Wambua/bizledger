<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Generators for SYNTHETIC statements in the three supported layouts. Names, numbers and
 * amounts are invented (see docs/IMPORT-FORMATS.md). Used by demo seeding, tests and the
 * downloadable samples. An event is [date Y-m-d, time H:i, description, reference, amount_minor].
 */
class SampleStatements
{
    private static function fmt(int $minor): string
    {
        return number_format(abs($minor) / 100, 2, '.', '');
    }

    /** M-Pesa style: Receipt No., Completion Time, Details, Transaction Status, Paid In, Withdrawn, Balance */
    public static function mpesaCsv(array $events, int $opening = 0): string
    {
        $rows = ["Receipt No.,Completion Time,Details,Transaction Status,Paid In,Withdrawn,Balance"];
        $bal = $opening;
        foreach ($events as [$d, $t, $desc, $ref, $amt]) {
            $bal += $amt;
            $rows[] = implode(',', [$ref, "$d $t:00", '"'.str_replace('"', '""', $desc).'"', 'Completed', $amt > 0 ? self::fmt($amt) : '', $amt < 0 ? self::fmt($amt) : '', self::fmt($bal)]);
        }

        return "Synthetic M-Pesa style statement (invented data)\nAccount: Till (synthetic)\n\n".implode("\n", $rows)."\n";
    }

    /** Debit/credit: Date (d/m/Y), Narrative, Reference, Debit, Credit, Balance */
    public static function bankDebitCreditCsv(array $events, int $opening = 0): string
    {
        $rows = ['Date,Narrative,Reference,Debit,Credit,Balance'];
        $bal = $opening;
        foreach ($events as [$d, , $desc, $ref, $amt]) {
            $bal += $amt;
            $rows[] = implode(',', [date('d/m/Y', strtotime($d)), '"'.str_replace('"', '""', $desc).'"', $ref, $amt < 0 ? self::fmt($amt) : '', $amt > 0 ? self::fmt($amt) : '', self::fmt($bal)]);
        }

        return implode("\n", $rows)."\n";
    }

    /** Signed: Posting Date (Y-m-d), Description, Ref, Amount (negative = out), Currency, Balance */
    public static function bankSignedCsv(array $events, int $opening = 0): string
    {
        $rows = ['Posting Date,Description,Ref,Amount,Currency,Balance'];
        $bal = $opening;
        foreach ($events as [$d, , $desc, $ref, $amt]) {
            $bal += $amt;
            $rows[] = implode(',', [$d, '"'.str_replace('"', '""', $desc).'"', $ref, ($amt < 0 ? '-' : '').self::fmt($amt), 'KES', self::fmt($bal)]);
        }

        return implode("\n", $rows)."\n";
    }

    public static function bankSignedXlsx(array $events, string $path, int $opening = 0): void
    {
        $ss = new Spreadsheet;
        $sh = $ss->getActiveSheet();
        $sh->fromArray(['Posting Date', 'Description', 'Ref', 'Amount', 'Currency', 'Balance'], null, 'A1');
        $bal = $opening;
        $r = 2;
        foreach ($events as [$d, , $desc, $ref, $amt]) {
            $bal += $amt;
            $sh->setCellValueExplicit([1, $r], $d, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sh->setCellValueExplicit([2, $r], $desc, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sh->setCellValueExplicit([3, $r], $ref, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sh->setCellValue([4, $r], $amt / 100);
            $sh->setCellValueExplicit([5, $r], 'KES', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sh->setCellValue([6, $r], $bal / 100);
            $r++;
        }
        (new Xlsx($ss))->save($path);
    }

    /** Deterministic bulk events for performance tests: $n rows across $days days. */
    public static function bulkEvents(int $n, string $start = '2026-01-01', int $days = 300, int $seed = 7): array
    {
        mt_srand($seed);
        $names = ['Wanjiru K.', 'J. Otieno', 'Amina H.', 'P. Kamau', 'Faith M.', 'D. Mutua', 'Grace N.', 'S. Wekesa', 'Halima A.', 'B. Kiplagat'];
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $d = date('Y-m-d', strtotime($start.' +'.mt_rand(0, $days - 1).' days'));
            $in = mt_rand(0, 100) < 70;
            $amt = mt_rand(100, 900000);
            $desc = $in ? 'Customer Payment from 07•• ••• '.mt_rand(100, 999).' - '.$names[mt_rand(0, 9)] : 'Pay Till to ••'.mt_rand(1000, 9999).' - Supplier '.mt_rand(1, 40).' (synthetic)';
            $out[] = [$d, sprintf('%02d:%02d', mt_rand(7, 20), mt_rand(0, 59)), $desc, 'SYN'.strtoupper(base_convert((string) ($i + 100000), 10, 36)), $in ? $amt : -$amt];
        }
        usort($out, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $out;
    }
}
