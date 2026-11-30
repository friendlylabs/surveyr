<?php

namespace App\Http\Resources\Api\V2;

use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * FormResource
 *
 * A form on the API: its name, schedule, status and response count, and links to it. One form on its own
 * (FormsController@show) also carries its definition (the SurveyJS JSON) and revision.
 *
 * @mixin Form
 */
class FormResource extends JsonResource
{
    /** Whether to include the definition. */
    private bool $withContent = false;

    /** With the form's definition and revision. */
    public function withContent(): static
    {
        $this->withContent = true;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->hash,
            'title' => $this->title,
            'description' => $this->description,
            // open, scheduled, closed or archived
            'status' => $this->status(),
            'opens_at' => $this->opens_at?->toIso8601String(),
            'closes_at' => $this->closes_at?->toIso8601String(),
            'responses_count' => $this->whenCounted('submissions'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'revision' => $this->when($this->withContent, fn () => $this->revision),
            'content' => $this->when($this->withContent, fn () => (object) ($this->content ?? [])),
            'links' => [
                'self' => route('api.v2.forms.show', $this->resource),
                'responses' => route('api.v2.forms.responses.index', $this->resource),
                'public' => route('public.forms.show', $this->resource),
            ],
        ];
    }
}
