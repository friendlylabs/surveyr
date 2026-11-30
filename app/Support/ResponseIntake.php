<?php

namespace App\Support;

use App\Models\Form;
use App\Models\Submission;
use App\Models\Upload;
use App\Support\Connectors\Connectors;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ResponseIntake
 *
 * Taking in a form's responses and their files, the same way from the public form (Public\FormsController) and the API
 * (Api\V2\ResponsesController). A file is uploaded first and kept privately (FileStorage), belonging to no response;
 * the answer refers to it as "upload:{hash}", and storing the response claims the uploads its sender made. References
 * to any other upload are dropped. Answers holding a file as text (a data URL) are refused. The form's webhook, and any
 * spreadsheet connected to it, are told about each response stored (Webhooks, Connectors).
 *   ResponseIntake::problem($answers)                              why the answers can't be taken, or null
 *   ResponseIntake::upload($form, $file)                           an Upload, not yet any response's
 *   ResponseIntake::store($form, $answers, $meta, $claimable, ...) the stored Submission
 */
class ResponseIntake
{
    /** The largest response that may be sent, in bytes of JSON. */
    const MAX_RESPONSE_BYTES = 1_000_000;

    /** Why the answers can't be taken (too large, a file held as text), or null when they can. */
    public static function problem(array $answers): ?string
    {
        if (strlen(json_encode($answers)) > self::MAX_RESPONSE_BYTES) {
            return __('This response is too large to send.');
        }

        $asText = false;
        array_walk_recursive($answers, function (mixed $value) use (&$asText) {
            $asText = $asText || (is_string($value) && preg_match(FormSchema::DATA_URL, $value));
        });

        return $asText ? __('This response has a file written into it as text. Reload the form and attach the file again.') : null;
    }

    /** Keeps a file for the form in the active storage; no response has it until one claims it. */
    public static function upload(Form $form, UploadedFile $file): Upload
    {
        $disk = FileStorage::active();
        $path = 'forms/'.$form->hash.'/'.Str::random(40);
        FileStorage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        $upload = new Upload([
            'disk' => $disk,
            'path' => $path,
            'name' => Str::limit($file->getClientOriginalName() ?: 'file', 250, ''),
            'type' => Str::limit($file->getMimeType() ?: 'application/octet-stream', 150, ''),
            'size' => $file->getSize(),
        ]);
        $upload->workspace_id = $form->workspace_id;
        $upload->form()->associate($form)->save();

        return $upload;
    }

    /**
     * Stores a response, numbered after the form's last, claiming the uploads among $claimable it refers to. With a
     * client id the form already has a response for, that response comes back instead and nothing is stored.
     *
     * @param  array{locale?: ?string, seconds?: ?int}  $meta
     * @param  list<string>  $claimable  hashes of the uploads the sender made to the form
     */
    public static function store(
        Form $form,
        array $answers,
        array $meta,
        array $claimable,
        ?int $collectedBy = null,
        ?string $ip = null,
        ?string $clientId = null,
        ?CarbonInterface $submittedAt = null,
    ): Submission {
        if ($clientId !== null && ($existing = self::sent($form, $clientId))) {
            return $existing;
        }

        $submission = new Submission([
            'data' => $answers,
            'meta' => array_filter(['locale' => $meta['locale'] ?? null, 'seconds' => $meta['seconds'] ?? null], fn ($value) => $value !== null),
        ]);
        $submission->workspace_id = $form->workspace_id;
        $submission->collected_by = $collectedBy;
        $submission->ip_address = $ip;
        $submission->client_id = $clientId;
        if ($submittedAt) {
            $submission->created_at = $submittedAt;
        }
        $submission->form()->associate($form);

        try {
            // the form's row is locked while the response takes the next number; the files it refers to become its own
            DB::transaction(function () use ($form, $submission, $claimable) {
                Form::withoutGlobalScopes()->whereKey($form->id)->lockForUpdate()->value('id');
                $available = Upload::withoutGlobalScopes()->where('form_id', $form->id)->whereNull('submission_id')->whereIn('hash', $claimable)->pluck('hash')->all();
                $claimed = [];
                $submission->data = self::claim($submission->data, $available, $claimed);
                $submission->save();
                Upload::withoutGlobalScopes()->where('form_id', $form->id)->whereNull('submission_id')->whereIn('hash', $claimed)
                    ->update(['submission_id' => $submission->id]);
                Webhooks::queue($form, $submission);
                Connectors::responseStored($form, $submission);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // the same client id sent twice at once: the other request stored it
            return ($clientId !== null ? self::sent($form, $clientId) : null) ?? throw $exception;
        }

        return $submission;
    }

    /** The form's response with this client id, if it has one. */
    private static function sent(Form $form, string $clientId): ?Submission
    {
        return Submission::withoutGlobalScopes()->where('form_id', $form->id)->where('client_id', $clientId)->first();
    }

    /**
     * The answers with each file reference ("upload:{hash}") kept only when its upload is available; the rest dropped.
     * Notes those kept in $claimed.
     *
     * @param  list<string>  $available
     * @param  list<string>  $claimed
     */
    private static function claim(array $value, array $available, array &$claimed): array
    {
        $isList = array_is_list($value);
        foreach ($value as $key => $item) {
            // a signature pad's answer is the reference itself; a file question's is {name, type, content}
            $hash = is_string($item) ? Upload::hashFrom($item) : (is_array($item) ? Upload::hashFrom($item['content'] ?? null) : null);
            if ($hash !== null) {
                if (in_array($hash, $available, true)) {
                    $claimed[] = $hash;
                } else {
                    unset($value[$key]);
                }

                continue;
            }
            if (is_array($item)) {
                $value[$key] = self::claim($item, $available, $claimed);
            }
        }

        return $isList ? array_values($value) : $value;
    }
}
