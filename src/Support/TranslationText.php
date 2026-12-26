<?php

namespace Wazza\DomTranslate\Support;

/**
 * Converts translations between their stored form (HTML, as it is printed unescaped by the Blade
 * directives) and the form that is shown in the translation editor.
 */
class TranslationText
{
    /** An HTML tag or comment, including attribute values that contain a > */
    private const TAG = '/<[a-z\/!?][^<>"\']*(?:"[^"]*"[^<>"\']*|\'[^\']*\'[^<>"\']*)*>/i';

    /**
     * Make a stored translation readable, i.e. l&#39;eau => l'eau
     */
    public static function toEditor(?string $stored): string
    {
        $text = str_replace(['&#39;', '&#039;', '&quot;'], ["'", "'", '"'], (string) $stored);

        // keep the ampersand encoded if it would otherwise form another entity
        return preg_replace('/&amp;(?!#?[a-z0-9]+;)/i', '&', $text) ?? (string) $stored;
    }

    /**
     * Encode everything that is not a tag. As the result has no loose <, > or quotes, it can neither
     * start a tag nor break out of an HTML attribute.
     */
    public static function toStored(string $input): string
    {
        $input = str_replace(["\r\n", "\r"], "\n", $input);
        preg_match_all(self::TAG, $input, $tags);
        $result = '';

        foreach (preg_split(self::TAG, $input) ?: [] as $i => $text) {
            $result .= self::encode($text) . ($tags[0][$i] ?? '');
        }

        return $result;
    }

    public static function encode(string $text): string
    {
        return str_replace('&#039;', '&#39;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false));
    }

    /**
     * Whether both texts hold exactly the same tags, in any order.
     */
    public static function hasSameTags(string $a, string $b): bool
    {
        return self::tags($a) === self::tags($b);
    }

    /**
     * @return array<int, string>
     */
    private static function tags(string $text): array
    {
        preg_match_all(self::TAG, $text, $matches);
        $tags = $matches[0];
        sort($tags, SORT_STRING);

        return $tags;
    }
}
