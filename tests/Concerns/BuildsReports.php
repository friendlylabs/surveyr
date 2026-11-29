<?php

namespace Tests\Concerns;

use App\Enums\SpaceRole;
use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\Report;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Models\Workspace;

/**
 * BuildsReports
 *
 * For the report tests: a workspace with an owner and a water survey (a choice, a number, free text and a file), its
 * members by role, responses, and reports over it.
 */
trait BuildsReports
{
    protected Workspace $workspace;

    protected User $owner;

    protected Form $form;

    /** The workspace, its owner (a plain member owning the form) and the form. */
    protected function setUpReports(): void
    {
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member();
        $this->form = $this->surveyForm('Water survey');
    }

    /** A form owned by the owner, asking the survey's questions. */
    protected function surveyForm(string $title, ?User $owner = null): Form
    {
        return Form::factory()->in($this->workspace)->ownedBy($owner ?? $this->owner)->create(['title' => $title, 'content' => ['pages' => [['elements' => [
            ['type' => 'radiogroup', 'name' => 'source', 'title' => 'Water source', 'choices' => [['value' => 'bh', 'text' => 'Borehole'], ['value' => 'rv', 'text' => 'River']]],
            ['type' => 'text', 'name' => 'size', 'title' => 'Household size', 'inputType' => 'number'],
            ['type' => 'comment', 'name' => 'notes', 'title' => 'Notes'],
            ['type' => 'file', 'name' => 'photo', 'title' => 'Photo'],
        ]]]]]);
    }

    /** A workspace member with the given workspace role. */
    protected function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** A member who can see the form but not change it (a space Viewer). */
    protected function viewer(?Form $form = null): User
    {
        $viewer = $this->member();
        ($form ?? $this->form)->spaces()->attach(Space::factory()->in($this->workspace)->withMember($viewer, SpaceRole::Viewer)->create());

        return $viewer;
    }

    /** A response to the form with these answers. */
    protected function respond(array $data, ?Form $form = null, array $attributes = []): Submission
    {
        return Submission::factory()->to($form ?? $this->form)->create(['data' => $data] + $attributes);
    }

    /** A report the owner started over the form, with these sections. */
    protected function report(array $sections = [], ?Form ...$forms): Report
    {
        return Report::factory()->by($this->owner)->on(...($forms ?: [$this->form]))->sections($sections)->create();
    }

    /** A charts section holding one chart of the form's water source. */
    protected function chartsSection(string $chartId = 'cc000001'): array
    {
        return ['id' => 'aa000001', 'title' => 'Sources', 'body' => '', 'charts' => [
            ['id' => $chartId, 'form' => $this->form->hash, 'kind' => 'question', 'title' => '', 'rules' => ['question' => 'source', 'visual' => null, 'sort' => 'form', 'limit' => 0]],
        ]];
    }
}
