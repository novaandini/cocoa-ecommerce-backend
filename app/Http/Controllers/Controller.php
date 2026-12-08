<?php

namespace App\Http\Controllers;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    protected function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        return max(1, min($request->integer('per_page', $default), $max));
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $headers
     * @param  Closure(TModel): list<int|string|null>  $rowMapper
     */
    protected function exportTable(
        Request $request,
        Builder $query,
        string $filePrefix,
        string $sheetName,
        array $headers,
        Closure $rowMapper,
    ): StreamedResponse {
        $validated = $request->validate([
            'format' => ['sometimes', Rule::in(['csv', 'excel'])],
        ]);

        $format = $validated['format'] ?? 'csv';
        $baseFilename = "{$filePrefix}_".now()->format('Y-m-d');

        if ($format === 'excel') {
            return $this->streamExcel($query, "{$baseFilename}.xls", $sheetName, $headers, $rowMapper);
        }

        return $this->streamCsv($query, "{$baseFilename}.csv", $headers, $rowMapper);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $headers
     * @param  Closure(TModel): list<int|string|null>  $rowMapper
     */
    private function streamCsv(
        Builder $query,
        string $filename,
        array $headers,
        Closure $rowMapper,
    ): StreamedResponse {
        return response()->streamDownload(function () use ($query, $headers, $rowMapper): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            $query->chunk(200, function ($rows) use ($handle, $rowMapper): void {
                foreach ($rows as $row) {
                    fputcsv($handle, $rowMapper($row));
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $headers
     * @param  Closure(TModel): list<int|string|null>  $rowMapper
     */
    private function streamExcel(
        Builder $query,
        string $filename,
        string $sheetName,
        array $headers,
        Closure $rowMapper,
    ): StreamedResponse {
        return response()->streamDownload(function () use ($query, $sheetName, $headers, $rowMapper): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            $escapedSheet = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            fwrite($handle, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n");
            fwrite($handle, "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n");
            fwrite($handle, "<Worksheet ss:Name=\"{$escapedSheet}\">\n<Table>\n");
            fwrite($handle, $this->excelRow($headers));

            $query->chunk(200, function ($rows) use ($handle, $rowMapper): void {
                foreach ($rows as $row) {
                    fwrite($handle, $this->excelRow($rowMapper($row)));
                }
            });

            fwrite($handle, "</Table>\n</Worksheet>\n</Workbook>\n");
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<int|string|null>  $values
     */
    private function excelRow(array $values): string
    {
        $cells = array_map(static function (int|string|null $value): string {
            if (is_int($value)) {
                return "<Cell><Data ss:Type=\"Number\">{$value}</Data></Cell>";
            }

            $escaped = htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');

            return "<Cell><Data ss:Type=\"String\">{$escaped}</Data></Cell>";
        }, $values);

        return '<Row>'.implode('', $cells)."</Row>\n";
    }
}
