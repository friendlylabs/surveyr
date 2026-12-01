<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasHash;
use App\Support\AssetStorage;
use Database\Factories\FormAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\FilesystemAdapter;

/**
 * FormAsset
 *
 * An image used in a form itself (a logo, a background, a picture in a question or a picture choice), uploaded in the
 * builder and kept in the public asset storage that was chosen then (disk: local, s3 or r2, AssetStorage), so switching
 * storage later leaves it where it is. The form refers to it by a stable address of the app (url(),
 * Public\FormAssetsController), never by where it's kept, so a new domain or storage never breaks a form. Deleting it
 * (or its form) deletes its file.
 */
#[Fillable(['disk', 'path', 'name', 'type', 'size'])]
#[Hidden(['id', 'workspace_id', 'form_id', 'disk', 'path'])]
class FormAsset extends Model
{
    /** @use HasFactory<FormAssetFactory> */
    use BelongsToWorkspace, HasFactory, HasHash;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /** Deleting it deletes its file. */
    protected static function booted(): void
    {
        static::deleted(fn (FormAsset $asset) => $asset->storage()->delete($asset->path));
    }

    /** The form it belongs to. */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** The storage it's kept in. */
    public function storage(): FilesystemAdapter
    {
        return AssetStorage::disk($this->disk);
    }

    /**
     * A copy of it in another form (a theme pasted from one form to another), in the asset storage active now. The copy's
     * path is named after this asset, so copying it to the same form again returns the copy made before.
     */
    public function copyTo(Form $form): FormAsset
    {
        $path = 'forms/'.$form->hash.'/from-'.$this->hash.'.'.(pathinfo($this->path, PATHINFO_EXTENSION) ?: 'png');
        $existing = FormAsset::withoutGlobalScopes()->whereBelongsTo($form)->where('path', $path)->first();
        if ($existing) {
            return $existing;
        }

        $disk = AssetStorage::active();
        AssetStorage::disk($disk)->writeStream($path, $this->storage()->readStream($this->path));

        $copy = new FormAsset([
            'disk' => $disk,
            'path' => $path,
            'name' => $this->name,
            'type' => $this->type,
            'size' => $this->size,
        ]);
        $copy->workspace_id = $form->workspace_id;
        $copy->form()->associate($form)->save();

        return $copy;
    }

    /** Its address in the form: the app's, relative (so a new domain keeps it working). */
    public function url(): string
    {
        return route('public.forms.asset', ['form' => $this->form->hash, 'asset' => $this->hash], false);
    }
}
