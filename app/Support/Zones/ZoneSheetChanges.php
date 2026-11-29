<?php

namespace App\Support\Zones;

use App\Models\User;
use App\Models\ZoneRow;
use App\Models\ZoneSheet;

/**
 * ZoneSheetChanges
 *
 * Applies one sheet's share of a zone's batch of changes (ZoneChanges runs the batch), as the sheet library's engine
 * writes them: set, insertRows, deleteRows, moveRows, addColumn, updateColumn, deleteColumn, moveColumn, and reset
 * (an import over the sheet). An op that can't apply is left out and reported back:
 *   - conflict: a cell changed since the editor saw it (its `previous` no longer matches); `current` is the value now
 *   - gone:     the row or column it names was deleted
 *   - invalid:  a value its column's type doesn't take, or a limit passed
 * Values are checked against their column as it stands at the end of the batch, so a type change and the converted
 * values that go with it (in either order, as an undo replays them) pass together.
 */
class ZoneSheetChanges
{
    /** Most ops a batch carries. */
    const MAX_OPS = 5000;

    /** Most rows a sheet has. */
    const MAX_ROWS = 200000;

    /** Most columns a sheet has. */
    const MAX_COLUMNS = 100;

    /** Longest text a cell holds. */
    const TEXT_MAX = 2000;

    /** Longest column name. */
    const NAME_MAX = 100;

    /** The op names the library writes. */
    const OPS = ['set', 'insertRows', 'deleteRows', 'moveRows', 'addColumn', 'updateColumn', 'deleteColumn', 'moveColumn'];

    /** @var list<array<string, mixed>> the sheet's columns while the batch applies */
    private array $columns = [];

    /** @var array<string, array<string, mixed>> each column as it ends up after the batch, by key */
    private array $finalColumns = [];

    /** @var array<string, ZoneRow> the rows the batch touches, by hash */
    private array $rows = [];

    /** @var array<string, true> rows deleted by the batch */
    private array $deleted = [];

    /** @var list<string> keys of columns deleted by the batch, whose cells go from every row */
    private array $droppedKeys = [];

    /** True once the batch reset the sheet: its stored rows all go before the batch's are written. */
    private bool $truncate = false;

    /** The sheet's rows while the batch applies. */
    private int $rowCount = 0;

    public function __construct(private ZoneSheet $sheet, private ?User $user = null) {}

    /**
     * Gets ready for the batch's ops on this sheet: the columns as they stand and as the batch leaves them, the rows
     * it names, the row count.
     *
     * @param  list<array<string, mixed>>  $ops
     */
    public function prepare(array $ops): void
    {
        $this->columns = array_values($this->sheet->columns ?? []);
        $this->finalColumns = $this->finalColumns($ops);
        $this->loadRows($this->sheet, $ops);
        $this->rowCount = $this->sheet->exists ? $this->sheet->rows()->count() : 0;
    }

    /**
     * Resets the sheet (an import over it): every row goes and the columns become these; false when one is wrong.
     */
    public function reset(mixed $columns): bool
    {
        $clean = [];
        foreach (is_array($columns) ? $columns : [] as $column) {
            $column = is_array($column) && is_string($column['key'] ?? null) ? self::cleanColumn($column) : null;
            if (! $column || isset($clean[$column['key']]) || count($clean) >= self::MAX_COLUMNS) {
                return false;
            }
            $clean[$column['key']] = $column;
        }
        $this->columns = array_values($clean);
        $this->rows = [];
        $this->deleted = [];
        $this->droppedKeys = [];
        $this->truncate = true;
        $this->rowCount = 0;

        return true;
    }

    /** True when the op has the fields its kind needs, of the right kinds (a cell op; ZoneChanges checks sheet ops). */
    public static function shapeIsValid(mixed $op): bool
    {
        if (! is_array($op) || ! in_array($op['op'] ?? null, self::OPS, true)) {
            return false;
        }
        $hash = fn ($value) => is_string($value) && preg_match('/^[a-f0-9]{20}$/', $value);
        $key = fn ($value) => is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,32}$/', $value);
        $rows = fn ($value) => is_array($value) && array_is_list($value) && count($value) <= self::MAX_ROWS;

        return match ($op['op']) {
            'set' => $hash($op['row'] ?? null) && $key($op['col'] ?? null) && (is_scalar($op['value'] ?? null) || ($op['value'] ?? null) === null),
            'insertRows' => $rows($op['rows'] ?? null) && collect($op['rows'])->every(fn ($row) => is_array($row) && $hash($row['hash'] ?? null)
                && is_numeric($row['position'] ?? null) && (! isset($row['cells']) || is_array($row['cells']))),
            'deleteRows' => $rows($op['rows'] ?? null) && collect($op['rows'])->every(fn ($row) => is_array($row) && $hash($row['hash'] ?? null)),
            'moveRows' => $rows($op['moves'] ?? null) && collect($op['moves'])->every(fn ($move) => is_array($move) && $hash($move['hash'] ?? null) && is_numeric($move['to'] ?? null)),
            'addColumn' => is_array($op['column'] ?? null) && $key($op['column']['key'] ?? null) && is_int($op['index'] ?? null)
                && (! isset($op['cells']) || is_array($op['cells'])),
            'updateColumn' => $key($op['key'] ?? null) && is_array($op['changes'] ?? null),
            'deleteColumn' => is_array($op['column'] ?? null) && $key($op['column']['key'] ?? null),
            'moveColumn' => $key($op['key'] ?? null) && is_int($op['to'] ?? null),
        };
    }

    /**
     * Each column as the batch leaves it, by key (deleted ones left out).
     *
     * @param  list<array<string, mixed>>  $ops
     * @return array<string, array<string, mixed>>
     */
    private function finalColumns(array $ops): array
    {
        $columns = collect($this->columns)->keyBy('key')->all();
        foreach ($ops as $op) {
            match ($op['op']) {
                'addColumn' => $columns[$op['column']['key']] ??= $op['column'],
                'updateColumn' => isset($columns[$op['key']]) ? $columns[$op['key']] = array_merge($columns[$op['key']], $op['changes']) : null,
                'deleteColumn' => $columns = array_diff_key($columns, [$op['column']['key'] => true]),
                // an import over the sheet (or a new sheet) starts its columns again
                'resetSheet', 'addSheet' => $columns = collect(is_array($op['columns'] ?? null) ? $op['columns'] : [])->filter(fn ($column) => is_array($column) && isset($column['key']))->keyBy('key')->all(),
                default => null,
            };
        }

        return $columns;
    }

    /**
     * Loads the rows the batch names, by hash.
     *
     * @param  list<array<string, mixed>>  $ops
     */
    private function loadRows(ZoneSheet $sheet, array $ops): void
    {
        $hashes = [];
        foreach ($ops as $op) {
            match ($op['op']) {
                'set' => $hashes[] = $op['row'],
                'insertRows', 'deleteRows' => array_push($hashes, ...array_column($op['rows'], 'hash')),
                'moveRows' => array_push($hashes, ...array_column($op['moves'], 'hash')),
                'addColumn' => array_push($hashes, ...array_map('strval', array_keys($op['cells'] ?? []))),
                default => null,
            };
        }
        if (! $sheet->exists) {
            return;
        }
        foreach (array_chunk(array_values(array_unique($hashes)), 1000) as $chunk) {
            foreach ($sheet->rows()->getQuery()->whereIn('hash', $chunk)->get() as $row) {
                $this->rows[$row->hash] = $row;
            }
        }
    }

    /**
     * Applies one op to the batch's columns and rows; null when it applied, else why not.
     *
     * @param  array<string, mixed>  $op
     * @return array{reason: string, current?: mixed}|null
     */
    public function applyOne(array $op): ?array
    {
        $rowCount = &$this->rowCount;
        switch ($op['op']) {
            case 'set':
                $row = $this->liveRow($op['row']);
                if (! $row || ! $this->columnIndex($op['col'], true)) {
                    return ['reason' => 'gone'];
                }
                $value = $op['value'] === '' ? null : $op['value'];
                if (! $this->valueFits($op['col'], $value)) {
                    return ['reason' => 'invalid'];
                }
                $cells = $row->cells ?? [];
                $current = $cells[$op['col']] ?? null;
                if (array_key_exists('previous', $op) && ! self::same($current, $op['previous'])) {
                    return ['reason' => 'conflict', 'current' => $current];
                }
                if ($value === null) {
                    unset($cells[$op['col']]);
                } else {
                    $cells[$op['col']] = $value;
                }
                $row->cells = $cells;

                return null;

            case 'insertRows':
                if ($rowCount + count($op['rows']) > self::MAX_ROWS) {
                    return ['reason' => 'invalid'];
                }
                foreach ($op['rows'] as $data) {
                    if (isset($this->rows[$data['hash']]) && ! isset($this->deleted[$data['hash']])) {
                        return ['reason' => 'invalid'];
                    }
                    foreach ($data['cells'] ?? [] as $key => $value) {
                        if (! $this->valueFits((string) $key, $value)) {
                            return ['reason' => 'invalid'];
                        }
                    }
                }
                foreach ($op['rows'] as $data) {
                    $row = $this->rows[$data['hash']] ?? new ZoneRow(['hash' => $data['hash']]);
                    $row->position = (float) $data['position'];
                    // cells of columns the sheet doesn't have (or loses in this batch) are left out
                    $row->cells = array_filter($data['cells'] ?? [], fn ($value, $key) => $value !== null && $value !== '' && isset($this->finalColumns[$key]), ARRAY_FILTER_USE_BOTH);
                    $this->rows[$data['hash']] = $row;
                    unset($this->deleted[$data['hash']]);
                    $rowCount++;
                }

                return null;

            case 'deleteRows':
                foreach ($op['rows'] as $data) {
                    if ($this->liveRow($data['hash'])) {
                        $this->deleted[$data['hash']] = true;
                        $rowCount--;
                    }
                }

                return null;

            case 'moveRows':
                foreach ($op['moves'] as $move) {
                    $this->liveRow($move['hash'])?->setAttribute('position', (float) $move['to']);
                }

                return null;

            case 'addColumn':
                $column = self::cleanColumn($op['column']);
                if (! $column || $this->columnIndex($column['key']) !== null || count($this->columns) >= self::MAX_COLUMNS) {
                    return ['reason' => 'invalid'];
                }
                array_splice($this->columns, max(0, min($op['index'], count($this->columns))), 0, [$column]);
                $this->droppedKeys = array_values(array_diff($this->droppedKeys, [$column['key']]));
                foreach ($op['cells'] ?? [] as $hash => $value) {
                    $row = $this->liveRow((string) $hash);
                    if ($row && $value !== null && $value !== '' && $this->valueFits($column['key'], $value)) {
                        $row->cells = [...($row->cells ?? []), $column['key'] => $value];
                    }
                }

                return null;

            case 'updateColumn':
                $index = $this->columnIndex($op['key']);
                if ($index === null) {
                    return ['reason' => 'gone'];
                }
                $column = self::cleanColumn(array_merge($this->columns[$index], $op['changes']));
                if (! $column) {
                    return ['reason' => 'invalid'];
                }
                $this->columns[$index] = $column;

                return null;

            case 'deleteColumn':
                $index = $this->columnIndex($op['column']['key']);
                if ($index === null) {
                    return null;
                }
                array_splice($this->columns, $index, 1);
                $this->droppedKeys[] = $op['column']['key'];

                return null;

            case 'moveColumn':
                $index = $this->columnIndex($op['key']);
                if ($index === null) {
                    return ['reason' => 'gone'];
                }
                [$column] = array_splice($this->columns, $index, 1);
                array_splice($this->columns, max(0, min($op['to'], count($this->columns))), 0, [$column]);

                return null;
        }

        return ['reason' => 'invalid'];
    }

    /** The row with the hash, unless it's gone (never there, or deleted by this batch). */
    private function liveRow(string $hash): ?ZoneRow
    {
        return isset($this->deleted[$hash]) ? null : ($this->rows[$hash] ?? null);
    }

    /** The column's index in the batch's columns, or null; with $truthy, true / false instead. */
    private function columnIndex(string $key, bool $truthy = false): int|bool|null
    {
        foreach ($this->columns as $index => $column) {
            if ($column['key'] === $key) {
                return $truthy ?: $index;
            }
        }

        return $truthy ? false : null;
    }

    /**
     * A column as stored: its known fields, checked; null when one is wrong. Names may be any text (even empty or
     * repeated): they're what's typed in the sheet's row 1.
     *
     * @param  array<string, mixed>  $column
     * @return array<string, mixed>|null
     */
    public static function cleanColumn(array $column): ?array
    {
        $name = $column['name'] ?? '';
        $type = $column['type'] ?? 'text';
        if (! is_string($name) || mb_strlen($name) > self::NAME_MAX || ! in_array($type, ZoneSheet::TYPES, true)) {
            return null;
        }
        $clean = ['key' => $column['key'], 'name' => $name, 'type' => $type, 'public' => (bool) ($column['public'] ?? true)];
        if ($type === 'choice') {
            $options = $column['options'] ?? [];
            if (! is_array($options) || count($options) > 500 || collect($options)->contains(fn ($option) => ! is_string($option) || mb_strlen($option) > 200)) {
                return null;
            }
            $clean['options'] = array_values($options);
        }
        if (isset($column['width'])) {
            if (! is_int($column['width']) || $column['width'] < 40 || $column['width'] > 2000) {
                return null;
            }
            $clean['width'] = $column['width'];
        }

        return $clean;
    }

    /** True when the value fits its column as the batch leaves it (any value fits a column the batch deletes). */
    private function valueFits(string $key, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        $column = $this->finalColumns[$key] ?? null;
        if (! $column) {
            // the batch deletes this column: its value goes with it
            return true;
        }

        return match ($column['type'] ?? 'text') {
            'number' => (is_int($value) || is_float($value)) && is_finite((float) $value),
            'choice' => is_string($value) && in_array($value, $column['options'] ?? [], true),
            'date' => is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]),
            default => is_string($value) && mb_strlen($value) <= self::TEXT_MAX,
        };
    }

    /** Two cell values as the same (900 and 900.0 alike; empty and null alike). */
    private static function same(mixed $a, mixed $b): bool
    {
        $a = $a === '' ? null : $a;
        $b = $b === '' ? null : $b;
        if (is_numeric($a) && is_numeric($b) && ! is_string($a) && ! is_string($b)) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }

    /** Writes the batch's rows: new ones inserted, changed ones updated, deleted ones removed, dropped cells cleared. */
    public function persist(): void
    {
        $sheet = $this->sheet;
        $now = now();
        $userId = $this->user?->id;
        $sheet->columns = $this->columns;
        $sheet->save();

        // reset by the batch: every stored row goes first
        if ($this->truncate) {
            $sheet->rows()->getQuery()->delete();
        }
        if ($this->deleted) {
            foreach (array_chunk(array_keys($this->deleted), 1000) as $chunk) {
                $sheet->rows()->getQuery()->whereIn('hash', $chunk)->delete();
            }
        }

        $inserts = [];
        foreach ($this->rows as $hash => $row) {
            if (isset($this->deleted[$hash])) {
                continue;
            }
            if (! $row->exists) {
                $inserts[] = [
                    'sheet_id' => $sheet->id,
                    'hash' => $hash,
                    'position' => $row->position,
                    'cells' => json_encode((object) ($row->cells ?? []), JSON_UNESCAPED_UNICODE),
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            } elseif ($row->isDirty()) {
                $row->updated_by = $userId;
                $row->save();
            }
        }
        foreach (array_chunk($inserts, 500) as $chunk) {
            ZoneRow::query()->insert($chunk);
        }

        // a deleted column's cells go from every row
        if ($this->droppedKeys) {
            $sheet->rows()->getQuery()->select(['id', 'cells'])->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    $cells = $row->cells ?? [];
                    $kept = array_diff_key($cells, array_flip($this->droppedKeys));
                    if (count($kept) !== count($cells)) {
                        $row->cells = $kept;
                        $row->save();
                    }
                }
            });
        }
    }
}
