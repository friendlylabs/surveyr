<?php

namespace App\Support;

use App\Models\Form;
use App\Models\FormAsset;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * FormTheme
 *
 * The builder's theme choices as stored on a form (forms.theme): which style, layout, palette (or custom colour),
 * mode, font, page colour, background image (where it goes and how much of it shows), and how the header is arranged. The SurveyJS theme itself is built from them in the browser
 * (resources/js/surveyjs/theme.js), whose lists these keys must match.
 */
class FormTheme
{
    const STYLES = ['classic', 'brutalist', 'soft', 'minimal', 'editorial'];

    const LAYOUTS = ['panels', 'panelless'];

    const PALETTES = ['surveyr', 'crimson', 'ember', 'saffron', 'lagoon', 'ocean', 'violet', 'berry', 'slate', 'custom'];

    const MODES = ['light', 'dark'];

    const FONTS = ['default', 'system', 'serif', 'mono'];

    /** basic: SurveyJS's own title band; advanced: logo, title and description placed in a grid (the header keys). */
    const HEADER_VIEWS = ['basic', 'advanced'];

    /** survey: as wide as the form; container: the whole page. */
    const HEADER_WIDTHS = ['survey', 'container'];

    const HEADER_BACKGROUNDS = ['none', 'accent', 'custom'];

    const POSITIONS_X = ['left', 'center', 'right'];

    const POSITIONS_Y = ['top', 'middle', 'bottom'];

    /** cover: behind the whole form; left / right: filling that half of the page, the questions in the other. */
    const BACKGROUND_PLACEMENTS = ['cover', 'left', 'right'];

    /** A background (or header) image's opacity, in percent: 0 hides it, 100 shows it fully. */
    const DEFAULT_BACKGROUND_OPACITY = 100;

    /** The tallest a header can be set, in pixels; 0 fits it to what's in it. */
    const HEADER_MAX_HEIGHT = 1000;

    /**
     * Validation rules for the choices. A background image (the page's or the header's) must be one of the form's own
     * uploads, so a theme can't pull images (and their tracking) from elsewhere. The header keys are optional: themes
     * saved before them have none, and read as the basic header.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Form $form): array
    {
        return [
            'style' => ['required', Rule::in(self::STYLES)],
            'layout' => ['required', Rule::in(self::LAYOUTS)],
            'palette' => ['required', Rule::in(self::PALETTES)],
            'color' => ['nullable', 'required_if:palette,custom', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'mode' => ['required', Rule::in(self::MODES)],
            'font' => ['required', Rule::in(self::FONTS)],
            'backgroundImage' => ['nullable', 'string', 'max:2048', 'starts_with:'.self::assetPrefix($form)],
            'backgroundOpacity' => ['nullable', 'integer', 'min:0', 'max:100'],
            'backgroundPlacement' => ['nullable', Rule::in(self::BACKGROUND_PLACEMENTS)],
            'backgroundColor' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'headerView' => ['nullable', Rule::in(self::HEADER_VIEWS)],
            'headerWidth' => ['nullable', Rule::in(self::HEADER_WIDTHS)],
            'headerHeight' => ['nullable', 'integer', 'min:0', 'max:'.self::HEADER_MAX_HEIGHT],
            'headerLogoX' => ['nullable', Rule::in(self::POSITIONS_X)],
            'headerLogoY' => ['nullable', Rule::in(self::POSITIONS_Y)],
            'headerTitleX' => ['nullable', Rule::in(self::POSITIONS_X)],
            'headerTitleY' => ['nullable', Rule::in(self::POSITIONS_Y)],
            'headerBackground' => ['nullable', Rule::in(self::HEADER_BACKGROUNDS)],
            'headerColor' => ['nullable', 'required_if:headerBackground,custom', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'headerImage' => ['nullable', 'string', 'max:2048', 'starts_with:'.self::assetPrefix($form)],
            'headerImageOpacity' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * The choices as stored: only known keys, the colour only with the custom palette, the background opacity and placement
     * only with a background image, the header's arrangement only
     * with the advanced header (its colour only with a custom header background, its image's opacity only with an
     * image).
     *
     * @param  array<string, mixed>  $choices
     * @return array<string, string|int|null>
     */
    public static function clean(array $choices): array
    {
        $advanced = ($choices['headerView'] ?? null) === 'advanced';
        $headerBackground = $advanced ? ($choices['headerBackground'] ?? 'none') : null;
        $headerImage = $advanced ? ($choices['headerImage'] ?? null) : null;

        return [
            'style' => $choices['style'],
            'layout' => $choices['layout'],
            'palette' => $choices['palette'],
            'color' => $choices['palette'] === 'custom' ? strtolower($choices['color']) : null,
            'mode' => $choices['mode'],
            'font' => $choices['font'],
            'backgroundImage' => $choices['backgroundImage'] ?? null,
            'backgroundOpacity' => empty($choices['backgroundImage']) ? null : (int) ($choices['backgroundOpacity'] ?? self::DEFAULT_BACKGROUND_OPACITY),
            'backgroundPlacement' => empty($choices['backgroundImage']) ? null : ($choices['backgroundPlacement'] ?? 'cover'),
            'backgroundColor' => empty($choices['backgroundColor']) ? null : strtolower($choices['backgroundColor']),
            'headerView' => $advanced ? 'advanced' : 'basic',
            'headerWidth' => $advanced ? ($choices['headerWidth'] ?? 'survey') : null,
            'headerHeight' => $advanced ? (int) ($choices['headerHeight'] ?? 0) : null,
            'headerLogoX' => $advanced ? ($choices['headerLogoX'] ?? 'left') : null,
            'headerLogoY' => $advanced ? ($choices['headerLogoY'] ?? 'top') : null,
            'headerTitleX' => $advanced ? ($choices['headerTitleX'] ?? 'left') : null,
            'headerTitleY' => $advanced ? ($choices['headerTitleY'] ?? 'bottom') : null,
            'headerBackground' => $headerBackground,
            'headerColor' => $headerBackground === 'custom' ? strtolower($choices['headerColor']) : null,
            'headerImage' => $headerImage,
            'headerImageOpacity' => $headerImage ? (int) ($choices['headerImageOpacity'] ?? self::DEFAULT_BACKGROUND_OPACITY) : null,
        ];
    }

    /** The theme keys that hold an image (one of the form's uploads). */
    const IMAGE_KEYS = ['backgroundImage', 'headerImage'];

    /**
     * A theme pasted from another form keeps working: each image that's one of another form's uploads, on a form
     * `$canView` allows, is copied into this form (FormAsset::copyTo) and its address swapped for the copy's. Anything
     * else is left as it is, for the rules to refuse.
     *
     * @param  array<string, mixed>  $choices
     * @param  Closure(Form): bool  $canView
     * @return array<string, mixed>
     */
    public static function adoptImages(Form $form, array $choices, Closure $canView): array
    {
        $pattern = '#^'.str_replace(['FORMHASH', 'ASSETHASH'], ['([0-9a-f]{20})', '([0-9a-f]{20})'],
            preg_quote(route('public.forms.asset', ['form' => 'FORMHASH', 'asset' => 'ASSETHASH'], false), '#')).'$#';

        foreach (self::IMAGE_KEYS as $key) {
            $value = $choices[$key] ?? null;
            if (! is_string($value) || ! preg_match($pattern, $value, $match) || $match[1] === $form->hash) {
                continue;
            }

            $source = Form::withoutGlobalScopes()->where('hash', $match[1])->first();
            $asset = $source ? FormAsset::withoutGlobalScopes()->whereBelongsTo($source)->where('hash', $match[2])->first() : null;
            if ($asset && $canView($source)) {
                $choices[$key] = $asset->copyTo($form)->url();
            }
        }

        return $choices;
    }

    /** Where the form's images answer (FormAsset::url), relative: every one of them starts with it. */
    public static function assetPrefix(Form $form): string
    {
        return Str::before(route('public.forms.asset', ['form' => $form->hash, 'asset' => str_repeat('0', 20)], false), str_repeat('0', 20));
    }
}
