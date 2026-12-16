<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared pagination, CSV export, date-range, and JSON response helpers
 * extracted from large controllers to reduce duplication.
 */
trait HasControllerUtilities
{
    /**
     * Clamp per-page pagination size between safe bounds.
     */
    protected function clampPerPage(Request $request, int $default = 25, int $min = 10, int $max = 200): int
    {
        $perPage = (int) $request->input('per_page', $default);

        return max($min, min($max, $perPage));
    }

    /**
     * Resolve normalized [startDate, endDate] strings from a request.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function resolveDateRange(Request $request, string $fromKey = 'from', string $toKey = 'to'): array
    {
        $from = trim((string) $request->input($fromKey, ''));
        $to = trim((string) $request->input($toKey, ''));

        return [
            $from !== '' ? $from : null,
            $to !== '' ? $to : null,
        ];
    }

    /**
     * Stream a UTF-8 BOM CSV download so Bangla text opens cleanly in Excel.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    protected function streamCsvDownload(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function safeJsonSuccess(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(array_merge([
            'success' => true,
            'message' => $message,
        ], $data), $status);
    }

    protected function safeJsonError(string $message, int $status = 422, array $data = []): JsonResponse
    {
        return response()->json(array_merge([
            'success' => false,
            'message' => $message,
        ], $data), $status);
    }
}
