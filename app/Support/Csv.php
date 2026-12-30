<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A CSV that Excel opens with Bangla intact and without running any cell as a formula. */
final class Csv
{
    public static function cell(mixed $v): string
    {
        $v = trim((string) preg_replace('/\s+/u', ' ', (string) $v));

        return $v !== '' && ! is_numeric($v) && preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
    }

    /** Plain number that Excel can add up. */
    public static function n(mixed $v, int $decimals = 2): string
    {
        return number_format((float) $v, $decimals, '.', '');
    }

    /** 01711-000014: the dash keeps Excel from dropping the first 0. */
    public static function phone(?string $v): string
    {
        $m = SupplierLedger::mobile($v);

        return $m ? substr($m, 2, 5) . '-' . substr($m, 7) : self::cell($v === '—' ? '' : $v);
    }

    public static function download(string $name, array $head, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, array_map([self::class, 'cell'], $r));
            }
            fclose($out);
        }, $name . '-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
