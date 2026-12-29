<?php

namespace App\Support;

/** Rows of an .xlsx or .csv upload: text only, first sheet only. No formulas are worked out and nothing outside the file is read. */
final class SheetReader
{
    private const MAX_XML = 20_000_000;

    /** @return array<int, array<int, string>> */
    public static function rows(string $path, int $max = 2000): array
    {
        return str_starts_with((string) file_get_contents($path, false, null, 0, 4), "PK\x03\x04") ? self::xlsx($path, $max) : self::csv($path, $max);
    }

    private static function csv(string $path, int $max): array
    {
        $rows = [];
        $file = fopen($path, 'r');
        $first = (string) fgets($file);
        $mark = substr_count($first, ';') > substr_count($first, ',') ? ';' : (str_contains($first, "\t") ? "\t" : ',');
        rewind($file);
        while (count($rows) < $max && ($row = fgetcsv($file, 0, $mark, '"', '')) !== false) {
            $rows[] = array_map(fn ($v) => trim(preg_replace('/^\xEF\xBB\xBF/', '', mb_scrub((string) $v))), $row);
        }
        fclose($file);

        return $rows;
    }

    private static function xlsx(string $path, int $max): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $read = function (string $name) use ($zip): ?\SimpleXMLElement {
            $info = $zip->statName($name);
            if (!$info || $info['size'] > self::MAX_XML) {
                return null;
            }
            $xml = (string) $zip->getFromName($name);

            return stripos($xml, '<!DOCTYPE') !== false ? null : (@simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET) ?: null);
        };
        $shared = [];
        foreach ($read('xl/sharedStrings.xml')?->si ?? [] as $si) {
            $text = (string) $si->t;
            foreach ($si->r as $run) {
                $text .= (string) $run->t;
            }
            $shared[] = $text;
        }
        $sheet = null;
        for ($i = 0; $i < $zip->numFiles && !$sheet; $i++) {
            if (preg_match('~^xl/worksheets/sheet1?\.xml$~', $name = (string) $zip->getNameIndex($i))) {
                $sheet = $read($name);
            }
        }
        $rows = [];
        foreach ($sheet?->sheetData->row ?? [] as $row) {
            $line = [];
            foreach ($row->c as $cell) {
                $at = 0;
                foreach (str_split(preg_replace('/[^A-Z]/', '', (string) $cell['r'])) as $letter) {
                    $at = $at * 26 + ord($letter ?: 'A') - 64;
                }
                if ($at < 1 || $at > 50) {
                    continue;
                }
                $value = (string) $cell->v;
                $line[$at - 1] = trim(match ((string) $cell['t']) {
                    's' => $shared[(int) $value] ?? '',
                    'inlineStr' => (string) $cell->is->t,
                    // a phone number typed as a number: 1.712345678E9
                    default => is_numeric($value) && stripos($value, 'e') !== false ? sprintf('%.0f', (float) $value) : $value,
                });
            }
            if ($line) {
                $rows[] = array_replace(array_fill(0, max(array_keys($line)) + 1, ''), $line);
            }
            if (count($rows) >= $max) {
                break;
            }
        }
        $zip->close();

        return $rows;
    }
}
