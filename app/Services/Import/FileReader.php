<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use App\Exceptions\DomainError;

/** Reads a statement file into a list of string rows (header row included). */
class FileReader
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** @return array<int,array<int,string>> */
    public static function read(string $path, string $originalName): array
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw new DomainError('The file is empty.');
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw new DomainError('The file is larger than 10 MB.');
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $head = file_get_contents($path, false, null, 0, 4);
        if ($head === "%PDF") {
            throw new DomainError('PDF statements are not supported yet (see docs/KNOWN-LIMITATIONS.md). Export CSV or Excel from your bank.');
        }
        if ($ext === 'xlsx' || $head === "PK\x03\x04") {
            return self::readXlsx($path);
        }
        if (! in_array($ext, ['csv', 'txt'], true)) {
            throw new DomainError('Unsupported file type. Use .csv or .xlsx.');
        }

        return self::readCsv($path);
    }

    private static function readCsv(string $path): array
    {
        $raw = file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($raw, "\n") ?: '';
        $delim = ',';
        foreach ([',', ';', "\t"] as $d) {
            if (substr_count($first, $d) > substr_count($first, $delim)) {
                $delim = $d;
            }
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($r === [null] || (count($r) === 1 && trim((string) $r[0]) === '')) {
                continue;
            }
            $rows[] = array_map(fn ($c) => trim((string) $c), $r);
        }
        fclose($fh);

        return $rows;
    }

    private static function readXlsx(string $path): array
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(false);
        $sheet = $reader->load($path)->getActiveSheet();
        $rows = [];
        foreach ($sheet->toArray(null, true, false, false) as $r) {
            $out = [];
            foreach ($r as $v) {
                if ($v instanceof \DateTimeInterface) {
                    $out[] = $v->format('Y-m-d H:i:s');
                } elseif (is_float($v) || is_int($v)) {
                    $out[] = is_float($v) ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : (string) $v;
                } else {
                    $out[] = trim((string) $v);
                }
            }
            if (implode('', $out) === '') {
                continue;
            }
            $rows[] = $out;
        }

        return $rows;
    }

    /** Excel serial date -> Y-m-d H:i:s when cell is numeric and date-like. */
    public static function serialToDate(string $v): ?string
    {
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
            return XlDate::excelToDateTimeObject((float) $v)->format('Y-m-d H:i:s');
        }

        return null;
    }
}
