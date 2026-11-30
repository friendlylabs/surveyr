<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\FlagGroup;
use App\Models\Submission;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * FlagGroupsController
 *
 * The workspace's flag groups (FlagGroup): the list, starting one, changing its name and flags (a flag kept keeps its
 * responses), and deleting it, which leaves its forms without a group and their responses unflagged. Access follows
 * FlagGroupPolicy.
 */
class FlagGroupsController extends Controller
{
    /** Rows per page on the flags list. */
    const PER_PAGE = 20;

    /** The flag groups, by name, with how many forms use each. */
    public function index(Request $request): View
    {
        $this->groups = FlagGroup::query()->with('user')->withCount('forms')
            ->when($request->query('q'), fn ($query, string $q) => $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        // nothing to filter yet: the list hides its search
        $this->hasGroups = FlagGroup::query()->exists();

        return view('app.flags.index', $this->data);
    }

    /** Starts a group. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', FlagGroup::class);

        $group = new FlagGroup($this->validated($request));
        $group->user_id = $request->user()->id;
        $group->save();
        $this->redirect = route('flags');
        Audit::record('flag_group.created', $group);

        return $this->jsonSuccess(__(':name created', ['name' => $group->name]));
    }

    /** Renames the group or changes its flags; responses flagged with a flag taken out go unflagged. */
    public function update(Request $request, FlagGroup $flagGroup): JsonResponse
    {
        Gate::authorize('update', $flagGroup);

        $data = $this->validated($request, $flagGroup);
        DB::transaction(function () use ($flagGroup, $data) {
            $dropped = array_diff($flagGroup->keys(), array_column($data['flags'], 'key'));
            $flagGroup->update($data);
            if ($dropped) {
                self::unflag($flagGroup, $dropped);
            }
        });
        $this->redirect = route('flags');

        Audit::record('flag_group.updated', $flagGroup, ['flags' => array_column($flagGroup->flags ?? [], 'label')]);

        return $this->jsonSuccess(__(':name updated', ['name' => $flagGroup->name]));
    }

    /** Deletes the group: its forms are left without one and their responses unflagged. */
    public function destroy(FlagGroup $flagGroup): JsonResponse
    {
        Gate::authorize('delete', $flagGroup);

        DB::transaction(function () use ($flagGroup) {
            self::unflag($flagGroup);
            $flagGroup->delete();
        });
        $this->redirect = route('flags');

        Audit::record('flag_group.deleted', $flagGroup);

        return $this->jsonSuccess(__(':name deleted', ['name' => $flagGroup->name]));
    }

    /**
     * Clears the flags of the group's forms' responses: those given, or every one.
     *
     * @param  list<string>|null  $keys
     */
    private static function unflag(FlagGroup $group, ?array $keys = null): void
    {
        Submission::withoutGlobalScopes()
            ->whereIn('form_id', $group->forms()->withoutGlobalScopes()->select('id'))
            ->when($keys !== null, fn ($query) => $query->whereIn('flag', $keys))
            ->update(['flag' => null, 'flagged_by' => null, 'flagged_at' => null]);
    }

    /**
     * The group's name, description and flags from the request (FlagGroup::cleanFlags).
     *
     * @return array{name: string, description: ?string, flags: list<array{key: string, label: string, color: string}>}
     */
    private function validated(Request $request, ?FlagGroup $group = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'description' => ['nullable', 'string', 'max:300'],
            'flags' => ['nullable', 'array'],
        ]);

        return [
            'name' => trim($data['name']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'flags' => FlagGroup::cleanFlags($data['flags'] ?? [], $group?->keys() ?? []),
        ];
    }

    /** Registers the routes (inside the flags prefix). */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('flags');
        Route::post('/', [self::class, 'store'])->name('flags.store');
        Route::post('/{flagGroup}', [self::class, 'update'])->name('flags.update');
        Route::post('/{flagGroup}/delete', [self::class, 'destroy'])->name('flags.destroy');
    }
}
