<?php

namespace App\Support;

/**
 * FormSchema
 *
 * Cleans a form's SurveyJS definition before it's saved, quietly: nothing in it may be a file kept as text. An image in
 * the form (a logo, an image question, a picture choice) is uploaded and referred to by its address, so one written in
 * as a data URL is dropped, and one inside an HTML question's markup is emptied; and no file question or signature pad
 * keeps its answers as text, so storeDataAsText is removed (every file a respondent sends is uploaded to storage).
 *
 *   $content = FormSchema::clean($content);
 */
class FormSchema
{
    /** A file written in as text: a base64 data URL (matched within a longer string too, such as HTML). */
    const DATA_URL = '#data:[a-z0-9.+-]+/[a-z0-9.+-]+(;[a-z0-9.+=-]+)*;base64,[a-z0-9+/=\s]*#i';

    /**
     * The definition with every file kept as text taken out.
     *
     * @param  array<array-key, mixed>  $content
     * @return array<array-key, mixed>
     */
    public static function clean(array $content): array
    {
        $isList = array_is_list($content);
        foreach ($content as $key => $value) {
            if ($key === 'storeDataAsText') {
                unset($content[$key]);
            } elseif (is_array($value)) {
                $content[$key] = self::clean($value);
            } elseif (is_string($value) && preg_match(self::DATA_URL, $value, $match)) {
                // the whole value a data URL (an image's address): dropped; inside markup: emptied where it was
                if (trim($value) === trim($match[0])) {
                    unset($content[$key]);
                } else {
                    $content[$key] = preg_replace(self::DATA_URL, '', $value);
                }
            }
        }

        return $isList ? array_values($content) : $content;
    }
}
