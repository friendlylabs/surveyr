<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use Database\Factories\FlagGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * FlagGroup
 *
 * A named set of flags ({key, label, color}) a form uses to mark its responses for review: a response carries one
 * flag of its form's group, by its key (Submission::flag), so a flag keeps its responses when it's renamed or
 * recoloured. Anyone in the workspace starts one and uses it on forms they can edit; its starter and the workspace's
 * managers change or delete it (FlagGroupPolicy).
 */
#[Fillable(['name', 'description', 'flags'])]
#[Hidden(['id', 'workspace_id', 'user_id'])]
class FlagGroup extends Model
{
    /** @use HasFactory<FlagGroupFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** Most flags a group has. */
    const MAX_FLAGS = 20;

    /** Longest flag label. */
    const LABEL_MAX = 30;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'flags' => 'array',
        ];
    }

    /** Who started it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The forms using it. */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /**
     * Its flags' keys, in order.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_column($this->flags ?? [], 'key');
    }

    /**
     * The flag with the given key, or null.
     *
     * @return array{key: string, label: string, color: string}|null
     */
    public function flag(?string $key): ?array
    {
        foreach ($this->flags ?? [] as $flag) {
            if ($flag['key'] === $key) {
                return $flag;
            }
        }

        return null;
    }

    /**
     * Flags as the group editor posts them (rows of key, label and color), cleaned: blank rows dropped, labels unique
     * (ignoring case) and short, colours #rrggbb; a row keeps its key when the group already has it (its responses
     * stay flagged), otherwise it gets a new one.
     *
     * @param  list<string>  $known  the group's keys before the edit
     * @return list<array{key: string, label: string, color: string}>
     *
     * @throws ValidationException when a label repeats, a colour is malformed, or there's no flag at all
     */
    public static function cleanFlags(mixed $rows, array $known = []): array
    {
        $flags = [];
        $seen = [];
        foreach (array_values(is_array($rows) ? $rows : []) as $index => $row) {
            $label = is_array($row) && is_string($row['label'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $row['label'])) : '';
            if ($label === '') {
                continue;
            }
            if (mb_strlen($label) > self::LABEL_MAX) {
                throw ValidationException::withMessages(["flags.$index.label" => __('A flag\'s label is at most :count characters.', ['count' => self::LABEL_MAX])]);
            }
            if (isset($seen[mb_strtolower($label)])) {
                throw ValidationException::withMessages(["flags.$index.label" => __('":label" is listed twice.', ['label' => $label])]);
            }
            $color = is_string($row['color'] ?? null) ? strtolower(trim($row['color'])) : '';
            if (! preg_match('/^#[0-9a-f]{6}$/', $color)) {
                throw ValidationException::withMessages(["flags.$index.color" => __('Pick a colour for ":label".', ['label' => $label])]);
            }
            $seen[mb_strtolower($label)] = true;
            $key = is_string($row['key'] ?? null) && in_array($row['key'], $known, true) ? $row['key'] : self::newKey([...$known, ...array_column($flags, 'key')]);
            $flags[] = ['key' => $key, 'label' => $label, 'color' => $color];
        }

        if (! $flags) {
            throw ValidationException::withMessages(['flags' => __('Add at least one flag.')]);
        }
        if (count($flags) > self::MAX_FLAGS) {
            throw ValidationException::withMessages(['flags' => __('A group has at most :count flags.', ['count' => self::MAX_FLAGS])]);
        }

        return $flags;
    }

    /**
     * A new flag key: 8 hex characters not among those taken.
     *
     * @param  list<string>  $taken
     */
    private static function newKey(array $taken): string
    {
        do {
            $key = bin2hex(random_bytes(4));
        } while (in_array($key, $taken, true));

        return $key;
    }
}
