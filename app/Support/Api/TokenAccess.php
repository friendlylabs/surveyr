<?php

namespace App\Support\Api;

use App\Models\Form;
use App\Models\Integration;
use App\Models\User;
use App\Models\Zone;
use App\Policies\Concerns\ChecksWorkspaceRole;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * TokenAccess
 *
 * What an API token's owner may reach, before its abilities are counted: a person (personal token) what they may in
 * the app, an integration key the forms chosen for it (and every zone, as zones are the whole workspace's). Both stay
 * inside the request's workspace.
 *   app(TokenAccess::class)->forms($request->user())                  the reachable forms, as a query
 *   app(TokenAccess::class)->canRead($request->user(), $form)         reading it and its responses, sending responses
 *   app(TokenAccess::class)->can($request->user(), 'update', $form)   a form or zone ability (FormPolicy, ZonePolicy)
 */
class TokenAccess
{
    use ChecksWorkspaceRole;

    /** The forms the owner may reach. */
    public function forms(Authenticatable $owner): Builder
    {
        return match (true) {
            $owner instanceof Integration => $owner->reachableForms(),
            $owner instanceof User => Form::query()->unless($this->managesWorkspace($owner), fn (Builder $query) => $query->visibleTo($owner)),
            default => Form::query()->whereRaw('1 = 0'),
        };
    }

    /** Whether the owner may read the form and its responses. */
    public function canRead(Authenticatable $owner, Form $form): bool
    {
        return match (true) {
            $owner instanceof Integration => $owner->reachableForms()->whereKey($form->getKey())->exists(),
            $owner instanceof User => Gate::forUser($owner)->allows('view', $form),
            default => false,
        };
    }

    /**
     * Whether the owner may do this to the form or zone (a policy ability: create, update, archive). An integration may
     * on the forms it reaches and on any zone; it makes forms only while it has a maker to own them.
     *
     * @param  Form|Zone|class-string  $subject
     */
    public function can(Authenticatable $owner, string $ability, Form|Zone|string $subject): bool
    {
        return match (true) {
            $owner instanceof Integration => match (true) {
                $subject instanceof Form => $this->canRead($owner, $subject),
                $subject === Form::class => $owner->user_id !== null,
                default => true,
            },
            $owner instanceof User => Gate::forUser($owner)->allows($ability, $subject),
            default => false,
        };
    }
}
