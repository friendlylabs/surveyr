<?php

namespace App\Http\Resources\Api\V2;

use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ResponseResource
 *
 * A response on the API: its number (RSP-12), when it came in and changed, whether it's archived, its flag, who
 * collected it, and its answers as SurveyJS gives them, each of its files a signed link that lasts FILE_LINK_MINUTES.
 *
 * @mixin Submission
 */
class ResponseResource extends JsonResource
{
    /** How long a file link in the answers works, in minutes. */
    const FILE_LINK_MINUTES = 60;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $flag = $this->flag ? $this->form?->flagGroup?->flag($this->flag) : null;

        return [
            'id' => $this->hash,
            'number' => $this->number,
            'reference' => $this->reference,
            'client_id' => $this->client_id,
            'submitted_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'archived' => $this->archived_at !== null,
            'flag' => $flag ? ['key' => $flag['key'], 'label' => $flag['label']] : null,
            'collected_by' => $this->collector ? ['id' => $this->collector->hash, 'name' => $this->collector->name] : null,
            // not "data": a single resource would then lose its { data } wrapper
            'answers' => (object) $this->dataWithFileLinks(now()->addMinutes(self::FILE_LINK_MINUTES)),
        ];
    }
}
