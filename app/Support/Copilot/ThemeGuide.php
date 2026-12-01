<?php

namespace App\Support\Copilot;

use App\Support\FormTheme;

/**
 * ThemeGuide
 *
 * The theme's choices as the Creator assistant reads them (describe_type "theme"), from FormTheme's lists, each with a
 * word on what it looks like so the model can choose well.
 */
class ThemeGuide
{
    /** What each style looks like. */
    const STYLES = [
        'classic' => 'rounded corners, thin borders',
        'brutalist' => 'square corners, heavy borders, hard offset shadows',
        'soft' => 'very round corners, no borders',
        'minimal' => 'no corners or borders, underlined fields',
        'editorial' => 'large serif questions on clear fields with a solid edge',
    ];

    /** Each palette's colour. */
    const PALETTES = [
        'surveyr' => 'green', 'crimson' => 'red', 'ember' => 'orange', 'saffron' => 'gold', 'lagoon' => 'teal',
        'ocean' => 'blue', 'violet' => 'purple', 'berry' => 'pink', 'slate' => 'grey',
    ];

    /** The guide's text. */
    public static function text(): string
    {
        $styles = implode('; ', array_map(fn ($key) => $key.': '.self::STYLES[$key], FormTheme::STYLES));
        $palettes = implode(', ', array_map(fn ($key) => $key.' ('.self::PALETTES[$key].')', array_keys(self::PALETTES)));
        $x = implode('|', FormTheme::POSITIONS_X);
        $y = implode('|', FormTheme::POSITIONS_Y);

        return implode("\n", [
            'theme: the form\'s look, stored apart from its questions. Change with update_theme {patch} (shallow merge).',
            ' style('.implode('|', FormTheme::STYLES).')=classic: '.$styles,
            ' layout('.implode('|', FormTheme::LAYOUTS).')=panels: questions in cards, or straight on the page',
            ' palette('.implode('|', FormTheme::PALETTES).')=surveyr: '.$palettes.'; custom takes any color:#rrggbb',
            ' when palette=custom: color:#rrggbb (required)',
            ' mode('.implode('|', FormTheme::MODES).')=light',
            ' font('.implode('|', FormTheme::FONTS).')=default: default is Nunito Sans, system the device\'s own, serif, mono',
            ' backgroundColor:#rrggbb: the page colour; null uses the palette\'s',
            ' backgroundImage: an uploaded image\'s name (THEME lists them), or null for none',
            ' when backgroundImage is set: backgroundPlacement('.implode('|', FormTheme::BACKGROUND_PLACEMENTS).')=cover (behind the form, or filling that half beside the questions), backgroundOpacity:0-100=100',
            ' headerView('.implode('|', FormTheme::HEADER_VIEWS).')=basic: basic is a plain title band; advanced places the logo and title in a grid',
            ' when headerView=advanced: headerWidth('.implode('|', FormTheme::HEADER_WIDTHS).')=survey, headerHeight:0-'.FormTheme::HEADER_MAX_HEIGHT.'=0 (0 fits), headerLogoX('.$x.')=left, headerLogoY('.$y.')=top, headerTitleX('.$x.')=left, headerTitleY('.$y.')=bottom, headerBackground('.implode('|', FormTheme::HEADER_BACKGROUNDS).')=none, headerImage (an uploaded image\'s name), headerImageOpacity:0-100=100',
            ' when headerBackground=custom: headerColor:#rrggbb (required)',
        ]);
    }
}
