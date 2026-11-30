<?php

namespace App\Support;

use App\Models\Form;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FormContent
 *
 * Changing a form's SurveyJS definition, the same way from the builder, the settings and the API. Each real change
 * counts as a revision, so a save made against an older revision is refused (409 in the builder and on the API) rather
 * than silently overwriting someone else's. The survey's title and the form's title change together.
 *   FormContent::save($form, $content, $revision)   the saved form, or null when $revision is no longer the latest
 *   FormContent::change($form, fn ($content) => ...) changes it in memory, counting a revision when it really changed
 */
class FormContent
{
    /** The largest definition that may be saved, in bytes of JSON. */
    const MAX_BYTES = 2_000_000;

    /** Why the definition can't be saved (too large), or null when it can. */
    public static function problem(array $content): ?string
    {
        return strlen(json_encode($content)) > self::MAX_BYTES ? __('This form is too large to save.') : null;
    }

    /**
     * Stores the definition when $revision is still the form's latest; its title becomes the form's. Files or images
     * kept as text are quietly taken out (FormSchema::clean). Null when someone saved since.
     */
    public static function save(Form $form, array $content, int $revision): ?Form
    {
        $content = FormSchema::clean($content);

        return DB::transaction(function () use ($form, $content, $revision) {
            $current = Form::whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            if ($current->revision !== $revision) {
                return null;
            }

            $current->content = $content;
            $current->title = self::titleFrom($content) ?? $current->title;
            $current->revision++;
            $current->save();

            return $current;
        });
    }

    /**
     * Changes the definition in memory and counts a revision when it really changed; the caller saves the form.
     *
     * @param  Closure(array): array  $change
     */
    public static function change(Form $form, Closure $change): void
    {
        $before = $form->content ?? [];
        $after = $change($before);

        if ($after !== $before) {
            $form->content = $after;
            $form->revision++;
        }
    }

    /** The definition with its title set (the default language's, for a translated title). */
    public static function withTitle(array $content, string $title): array
    {
        if (is_array($content['title'] ?? null)) {
            $content['title']['default'] = $title;
        } else {
            $content['title'] = $title;
        }

        return $content;
    }

    /** The definition with respondents sent to this page once they finish (SurveyJS's navigateToUrl), or not. */
    public static function withRedirect(array $content, ?string $url): array
    {
        if (filled($url)) {
            $content['navigateToUrl'] = $url;
        } else {
            unset($content['navigateToUrl']);
        }

        return $content;
    }

    /** The survey's own title (the default language's, for a translated one), or null when it has none. */
    public static function titleFrom(array $content): ?string
    {
        $title = $content['title'] ?? null;
        if (is_array($title)) {
            $title = $title['default'] ?? reset($title);
        }

        return is_string($title) && trim($title) !== '' ? Str::limit(trim(strip_tags($title)), 255, '') : null;
    }
}
