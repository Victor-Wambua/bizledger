<?php

namespace App\Services;

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    /** Neutralise spreadsheet formula injection for text cells. */
    public static function safe(mixed $v): mixed
    {
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($v)) {
            return "'".$v;
        }

        return $v;
    }

    public function csv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, array_map([self::class, 'safe'], $r), ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(string $filename, array $headers, array $rows, string $title = 'Export'): \Illuminate\Http\Response
    {
        $ss = new Spreadsheet;
        $sh = $ss->getActiveSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $title), 0, 30));
        $sh->fromArray($headers, null, 'A1');
        $r = 2;
        foreach ($rows as $row) {
            $c = 1;
            foreach ($row as $v) {
                $v = self::safe($v);
                $sh->setCellValueExplicit([$c++, $r], (string) $v, is_int($v) || is_float($v) ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $r++;
        }
        ob_start();
        (new Xlsx($ss))->save('php://output');
        $bin = ob_get_clean();

        return response($bin, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$filename.'"']);
    }

    public function pdf(string $filename, string $html): \Illuminate\Http\Response
    {
        $d = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false]);
        $d->loadHtml($html);
        $d->setPaper('A4');
        $d->render();

        return response($d->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"']);
    }
}
