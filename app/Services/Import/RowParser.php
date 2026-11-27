<?php

namespace App\Services\Import;

use App\Support\Money;
use DateTimeImmutable;

/** Applies a mapping profile to one row. Throws RowError with a human reason on failure. */
class RowParser
{
    /** @param array<int,string> $headers */
    public function __construct(private array $mapping, private array $headers)
    {
        $this->idx = [];
        foreach ($headers as $i => $h) {
            $this->idx[mb_strtolower(trim($h))] = $i;
        }
    }

    private array $idx;

    private function col(string $name): ?int
    {
        if (preg_match('/^#(\d+)$/', $name, $m)) {
            return (int) $m[1];
        }

        return $this->idx[mb_strtolower(trim($name))] ?? null;
    }

    private function val(array $row, ?string $name): string
    {
        if ($name === null || $name === '') {
            return '';
        }
        $i = $this->col($name);

        return $i === null ? '' : trim((string) ($row[$i] ?? ''));
    }

    /** @return string[] missing required column names */
    public function missingColumns(): array
    {
        $m = $this->mapping;
        $need = [$m['date']['column'] ?? null, $m['description'] ?? null];
        $a = $m['amount'] ?? [];
        foreach (['column', 'in', 'out', 'debit', 'credit'] as $k) {
            if (isset($a[$k])) {
                $need[] = $a[$k];
            }
        }
        $missing = [];
        foreach ($need as $n) {
            if ($n === null || $n === '' || $this->col($n) === null) {
                $missing[] = (string) $n;
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * @return array{date:string,time:?string,description:string,reference:?string,amount_minor:int}|null  null = intentionally skipped
     */
    public function parse(array $row): ?array
    {
        $m = $this->mapping;
        if (isset($m['skip_unless'])) {
            if (mb_strtolower($this->val($row, $m['skip_unless']['column'])) !== mb_strtolower($m['skip_unless']['equals'])) {
                return null;
            }
        }
        $desc = $this->val($row, $m['description']);
        $dateRaw = $this->val($row, $m['date']['column']);
        if ($dateRaw === '') {
            throw new RowError('Missing date');
        }
        [$date, $time] = $this->date($dateRaw, $m['date']['formats'] ?? ['Y-m-d']);
        $amount = $this->amount($row, $m['amount']);
        if ($amount === 0) {
            return null;
        }
        if ($desc === '') {
            $desc = '(no description)';
        }

        return ['date' => $date, 'time' => $time, 'description' => $desc, 'reference' => $this->val($row, $m['reference'] ?? null) ?: null, 'amount_minor' => $amount];
    }

    private function date(string $raw, array $formats): array
    {
        if (($conv = FileReader::serialToDate($raw)) !== null) {
            $raw = $conv;
            $formats = ['Y-m-d H:i:s'];
        }
        foreach ($formats as $f) {
            $d = DateTimeImmutable::createFromFormat('!'.$f, $raw);
            $errs = DateTimeImmutable::getLastErrors();
            if ($d && (! $errs || ($errs['warning_count'] === 0 && $errs['error_count'] === 0))) {
                $hasTime = str_contains($f, 'H');

                return [$d->format('Y-m-d'), $hasTime ? $d->format('H:i') : null];
            }
        }
        throw new RowError("Unrecognised date '{$raw}'");
    }

    private function amount(array $row, array $a): int
    {
        try {
            switch ($a['mode']) {
                case 'signed':
                    $v = $this->val($row, $a['column']);

                    return $v === '' ? 0 : Money::parse($v)->minor;
                case 'debit_credit':
                    $d = $this->val($row, $a['debit']);
                    $c = $this->val($row, $a['credit']);
                    $dm = $d === '' ? 0 : Money::parse($d)->abs()->minor;
                    $cm = $c === '' ? 0 : Money::parse($c)->abs()->minor;
                    if ($dm && $cm) {
                        throw new RowError('Both debit and credit are filled');
                    }

                    return $cm - $dm;
                case 'in_out':
                    $i = $this->val($row, $a['in']);
                    $o = $this->val($row, $a['out']);
                    $im = $i === '' ? 0 : Money::parse($i)->abs()->minor;
                    $om = $o === '' ? 0 : Money::parse($o)->abs()->minor;
                    if ($im && $om) {
                        throw new RowError('Both paid-in and withdrawn are filled');
                    }

                    return $im - $om;
            }
        } catch (\InvalidArgumentException $e) {
            throw new RowError($e->getMessage());
        }
        throw new RowError('Unknown amount mode');
    }
}
