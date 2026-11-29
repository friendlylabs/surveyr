<?php

namespace App\Support\Zones;

use App\Models\User;
use App\Models\Zone;
use App\Models\ZoneChange;
use App\Models\ZoneSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ZoneChanges
 *
 * Saves a batch of a zone's changes, as the sheet library's workbook (resources/js/libs/surveyr_sheets workbook.js) writes them:
 * each op names its sheet ({..., sheet: hash}); the workbook's own ops add, rename, delete, freeze or reset a sheet,
 * the rest are a sheet's cell, row and column ops (ZoneSheetChanges applies those). A malformed batch is refused whole
 * (422); otherwise the ops apply in order, in one transaction with the zone locked, and one that can't apply is left
 * out and reported back with its reason (conflict, gone, invalid). The applied ops are kept under the zone's next
 * version (ZoneChange) for other editors' pages, and the version change rebuilds the public link's file.
 */
class ZoneChanges
{
    /** Most ops a batch carries. */
    const MAX_OPS = 5000;

    /** Most sheets a zone has. */
    const MAX_SHEETS = 20;

    /** Longest sheet name. */
    const SHEET_NAME_MAX = 100;

    /** The workbook's own ops. */
    const SHEET_OPS = ['addSheet', 'renameSheet', 'deleteSheet', 'freezeSheet', 'resetSheet'];

    /** @var array<string, ZoneSheet> the zone's sheets while the batch applies, by hash */
    private array $sheets = [];

    /** @var array<string, ZoneSheetChanges> each touched sheet's applier, by hash */
    private array $appliers = [];

    /** @var array<string, list<array<string, mixed>>> each sheet's ops in the batch, by hash */
    private array $opsBySheet = [];

    public function __construct(private Zone $zone, private ?User $user = null) {}

    /**
     * Applies the batch.
     *
     * @return array{version: int, applied: int, rejected: list<array{index: int, reason: string, current?: mixed}>}
     *
     * @throws ValidationException when the batch isn't a list of well-formed ops
     */
    public function apply(mixed $ops): array
    {
        $ops = $this->wellFormed($ops);
        foreach ($ops as $op) {
            $this->opsBySheet[$op['sheet']][] = $op;
        }

        return DB::transaction(function () use ($ops) {
            $zone = Zone::withoutGlobalScopes()->lockForUpdate()->findOrFail($this->zone->id);
            $this->sheets = $zone->sheets()->get()->keyBy('hash')->all();

            $applied = [];
            $rejected = [];
            foreach ($ops as $index => $op) {
                $problem = in_array($op['op'], self::SHEET_OPS, true) ? $this->applySheetOp($zone, $op) : $this->applyCellOp($op);
                if ($problem === null) {
                    $applied[] = $op;
                } else {
                    $rejected[] = ['index' => $index] + $problem;
                }
            }

            if ($applied) {
                foreach ($this->appliers as $hash => $applier) {
                    if (isset($this->sheets[$hash])) {
                        $applier->persist();
                    }
                }
                foreach ($this->sheets as $sheet) {
                    if ($sheet->isDirty()) {
                        $sheet->save();
                    }
                }
                $zone->increment('version');
                ZoneChange::create(['zone_id' => $zone->id, 'version' => $zone->version, 'user_id' => $this->user?->id, 'ops' => $applied]);
            }

            return ['version' => $zone->version, 'applied' => count($applied), 'rejected' => $rejected];
        });
    }

    /**
     * The batch, when it's a list of well-formed ops, each naming its sheet.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function wellFormed(mixed $ops): array
    {
        $message = __('The changes could not be read. Reload the sheet and try again.');
        if (! is_array($ops) || ! array_is_list($ops) || count($ops) > self::MAX_OPS) {
            throw ValidationException::withMessages(['ops' => $message]);
        }
        foreach ($ops as $index => $op) {
            $sheetNamed = is_array($op) && is_string($op['sheet'] ?? null) && preg_match('/^[a-f0-9]{20}$/', $op['sheet']);
            $valid = $sheetNamed && (in_array($op['op'] ?? null, self::SHEET_OPS, true) ? $this->sheetShapeIsValid($op) : ZoneSheetChanges::shapeIsValid($op));
            if (! $valid) {
                throw ValidationException::withMessages(["ops.$index" => $message]);
            }
        }

        return $ops;
    }

    /** True when a workbook op has the fields its kind needs. */
    private function sheetShapeIsValid(array $op): bool
    {
        return match ($op['op']) {
            'addSheet' => is_string($op['name'] ?? null) && is_numeric($op['position'] ?? null) && is_array($op['columns'] ?? []),
            'renameSheet' => is_string($op['name'] ?? null),
            'deleteSheet' => true,
            'freezeSheet' => in_array($op['value'] ?? null, [0, 1], true),
            'resetSheet' => is_array($op['columns'] ?? null),
            default => false,
        };
    }

    /**
     * Applies a workbook op; null when it applied, else why not.
     *
     * @param  array<string, mixed>  $op
     * @return array{reason: string}|null
     */
    private function applySheetOp(Zone $zone, array $op): ?array
    {
        $hash = $op['sheet'];
        $sheet = $this->sheets[$hash] ?? null;
        switch ($op['op']) {
            case 'addSheet':
                $name = trim($op['name']);
                if ($sheet || count($this->sheets) >= self::MAX_SHEETS || ! $this->nameIsFree($name)) {
                    return ['reason' => 'invalid'];
                }
                $sheet = $zone->sheets()->make(['name' => $name, 'position' => (int) $op['position'], 'columns' => [], 'frozen_columns' => (int) ($op['frozenColumns'] ?? 0) ? 1 : 0]);
                $sheet->forceFill(['hash' => $hash])->save();
                $this->sheets[$hash] = $sheet;
                // its columns come in as a reset of the new, empty sheet
                if (! $this->applier($hash)->reset($op['columns'] ?? [])) {
                    return ['reason' => 'invalid'];
                }

                return null;

            case 'renameSheet':
                $name = trim($op['name']);
                if (! $sheet) {
                    return ['reason' => 'gone'];
                }
                if (! $this->nameIsFree($name, $hash)) {
                    return ['reason' => 'invalid'];
                }
                $sheet->name = $name;

                return null;

            case 'deleteSheet':
                if (! $sheet) {
                    return null;
                }
                if (count($this->sheets) <= 1) {
                    return ['reason' => 'invalid'];
                }
                $sheet->delete();
                unset($this->sheets[$hash], $this->appliers[$hash]);

                return null;

            case 'freezeSheet':
                if (! $sheet) {
                    return ['reason' => 'gone'];
                }
                $sheet->frozen_columns = $op['value'];

                return null;

            case 'resetSheet':
                if (! $sheet) {
                    return ['reason' => 'gone'];
                }
                $sheet->frozen_columns = 0;

                return $this->applier($hash)->reset($op['columns']) ? null : ['reason' => 'invalid'];
        }

        return ['reason' => 'invalid'];
    }

    /**
     * Applies a cell, row or column op to its sheet; null when it applied, else why not.
     *
     * @param  array<string, mixed>  $op
     * @return array{reason: string, current?: mixed}|null
     */
    private function applyCellOp(array $op): ?array
    {
        if (! isset($this->sheets[$op['sheet']])) {
            return ['reason' => 'gone'];
        }

        return $this->applier($op['sheet'])->applyOne($op);
    }

    /** The sheet's applier, made (and readied for its ops) the first time it's needed. */
    private function applier(string $hash): ZoneSheetChanges
    {
        if (! isset($this->appliers[$hash])) {
            $applier = new ZoneSheetChanges($this->sheets[$hash], $this->user);
            $applier->prepare($this->opsBySheet[$hash] ?? []);
            $this->appliers[$hash] = $applier;
        }

        return $this->appliers[$hash];
    }

    /** True when a sheet name is usable: not empty, not too long, not another sheet's. */
    private function nameIsFree(string $name, ?string $except = null): bool
    {
        if ($name === '' || mb_strlen($name) > self::SHEET_NAME_MAX) {
            return false;
        }
        foreach ($this->sheets as $hash => $sheet) {
            if ($hash !== $except && $sheet->name === $name) {
                return false;
            }
        }

        return true;
    }
}
