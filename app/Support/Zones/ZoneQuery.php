<?php

namespace App\Support\Zones;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ZoneQuery
 *
 * The public link's query parameters over a zone's feed (ZoneFeed), answered exactly as legacy did, since published
 * forms and the mobile app (which repeats this offline) depend on it: sheet, then search (column), then sort_by /
 * sort_order, then limit / offset, then distinct, then format (json or default, csv, summary, meta).
 */
class ZoneQuery
{
    /**
     * @param  array<string, list<array<string, ?string>>>  $feed
     */
    public function __construct(private array $feed, private string $zoneName) {}

    /** The answer to the request. */
    public function answer(Request $request): JsonResponse|Response
    {
        $data = $this->feed;
        $sheetName = $this->param($request, 'sheet');
        $search = $this->param($request, 'search');
        $column = $this->param($request, 'column');
        $limit = $request->query->has('limit') ? (int) $request->query('limit') : null;
        $offset = $request->query->has('offset') ? (int) $request->query('offset') : 0;
        $format = $this->param($request, 'format') ?? 'json';
        $sortBy = $this->param($request, 'sort_by');
        $sortOrder = $this->param($request, 'sort_order') ?? 'asc';
        $distinct = $this->param($request, 'distinct');

        if ($sheetName) {
            if (! isset($data[$sheetName])) {
                return self::error(__("Sheet ':name' not found", ['name' => $sheetName]), 404);
            }
            $data = [$sheetName => $data[$sheetName]];
        }
        if ($search && $data) {
            $data = self::search($data, $search, $column);
        }
        if ($sortBy && $data) {
            $data = self::sort($data, $sortBy, $sortOrder);
        }
        if ($limit && $data) {
            $data = array_map(fn (array $rows) => array_slice($rows, $offset, $limit), $data);
        }
        if ($distinct && $data) {
            return response()->json(self::distinct($data, $distinct));
        }

        return match ($format) {
            'csv' => self::csv($data, $sheetName),
            'summary' => response()->json(self::summary($this->zoneName, $data)),
            'meta' => response()->json(['data' => $data, 'meta' => [
                'available_sheets' => array_keys($this->feed),
                'total_sheets' => count($this->feed),
                'requested_sheet' => $sheetName,
            ]]),
            default => response()->json($sheetName && isset($data[$sheetName]) ? $data[$sheetName] : $data),
        };
    }

    /** An error in legacy's shape ({status: false, message}). */
    public static function error(string $message, int $status): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message], $status);
    }

    /** A query parameter as text, or null when it isn't one. */
    private function param(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : null;
    }

    /**
     * Rows whose column (or, without one or where the row has nothing there, any value) contains the text, ignoring
     * case; sheets left without a row are dropped.
     *
     * @param  array<string, list<array<string, ?string>>>  $data
     * @return array<string, list<array<string, ?string>>>
     */
    private static function search(array $data, string $search, ?string $column): array
    {
        $filtered = [];
        foreach ($data as $sheetName => $rows) {
            $matches = array_values(array_filter($rows, function (array $row) use ($search, $column) {
                if ($column && isset($row[$column])) {
                    return mb_stripos($row[$column], $search) !== false;
                }
                foreach ($row as $value) {
                    if (mb_stripos((string) $value, $search) !== false) {
                        return true;
                    }
                }

                return false;
            }));
            if ($matches) {
                $filtered[$sheetName] = $matches;
            }
        }

        return $filtered;
    }

    /**
     * Each sheet's rows by the column (as numbers when both values are numeric, else as text ignoring case); a sheet
     * whose first row has nothing in that column is left as it is.
     *
     * @param  array<string, list<array<string, ?string>>>  $data
     * @return array<string, list<array<string, ?string>>>
     */
    private static function sort(array $data, string $sortBy, string $sortOrder): array
    {
        foreach ($data as &$rows) {
            if (! isset($rows[0][$sortBy])) {
                continue;
            }
            usort($rows, function (array $a, array $b) use ($sortBy, $sortOrder) {
                $valueA = $a[$sortBy] ?? '';
                $valueB = $b[$sortBy] ?? '';
                $result = is_numeric($valueA) && is_numeric($valueB)
                    ? $valueA <=> $valueB
                    : strcasecmp((string) $valueA, (string) $valueB);

                return $sortOrder === 'desc' ? -$result : $result;
            });
        }
        unset($rows);

        return $data;
    }

    /**
     * The column's distinct non-empty values: flat for one sheet, by sheet as well as overall for several.
     *
     * @param  array<string, list<array<string, ?string>>>  $data
     * @return array<string, mixed>
     */
    private static function distinct(array $data, string $columnName): array
    {
        $seen = [];
        $bySheet = [];
        foreach ($data as $sheetName => $rows) {
            $sheetValues = [];
            foreach ($rows as $row) {
                $value = $row[$columnName] ?? null;
                if ($value === null || $value === '' || isset($seen[$value])) {
                    continue;
                }
                $seen[$value] = $value;
                $sheetValues[] = $value;
            }
            if ($sheetValues) {
                $bySheet[$sheetName] = $sheetValues;
            }
        }

        if (count($bySheet) === 1) {
            return ['column' => $columnName, 'values' => array_values($seen), 'count' => count($seen), 'sheet' => array_key_first($bySheet)];
        }

        return ['column' => $columnName, 'sheets' => $bySheet, 'all_values' => array_values($seen), 'total_count' => count($seen)];
    }

    /**
     * Each sheet's row count and column names.
     *
     * @param  array<string, list<array<string, ?string>>>  $data
     * @return array{name: string, total_sheets: int, sheets: array<string, array{row_count: int, column_count: int, columns: list<string>}>}
     */
    private static function summary(string $zoneName, array $data): array
    {
        $sheets = [];
        foreach ($data as $sheetName => $rows) {
            $columns = $rows ? array_keys($rows[0]) : [];
            $sheets[$sheetName] = ['row_count' => count($rows), 'column_count' => count($columns), 'columns' => $columns];
        }

        return ['name' => $zoneName, 'total_sheets' => count($data), 'sheets' => $sheets];
    }

    /**
     * The rows as a CSV download (with a BOM for Excel); several sheets each start with a "--- name ---" line.
     *
     * @param  array<string, list<array<string, ?string>>>  $data
     */
    private static function csv(array $data, ?string $sheetName): Response
    {
        if (! $data) {
            return response('', 200, ['Content-Type' => 'text/csv']);
        }

        $quote = fn (?string $value) => '"'.str_replace('"', '""', (string) $value).'"';
        $output = '';
        foreach ($data as $currentName => $rows) {
            if (! $rows) {
                continue;
            }
            if (! $sheetName && count($data) > 1) {
                $output .= "--- {$currentName} ---\n";
            }
            $output .= implode(',', array_map($quote, array_map('strval', array_keys($rows[0]))))."\n";
            foreach ($rows as $row) {
                $output .= implode(',', array_map($quote, $row))."\n";
            }
            $output .= "\n";
        }
        $filename = ($sheetName ?: 'zone_data').'_'.now()->format('Y-m-d_H-i-s').'.csv';

        return response("\xEF\xBB\xBF".$output, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', "\r", "\n"], '', $filename).'"',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
