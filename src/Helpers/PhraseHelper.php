<?php

namespace Wazza\DomTranslate\Helpers;

class PhraseHelper
{
    /**
     * Sanitise a given Phrase, removing the pair of single or double quotes that wraps it (if any).
     * Quotes that belong to the phrase itself are kept, i.e. She said "yes"
     *
     * @param string|null $string
     * @return string
     */
    public static function sanitise(?string $string): string
    {
        $string = (string) $string;

        if (strlen($string) >= 2 && in_array($string[0], ['"', "'"], true) && $string[-1] === $string[0]) {
            return substr($string, 1, -1);
        }

        return $string;
    }

    /**
     * Split a given string, generally as it comes form the Blade drective, and split it into an array.
     * Important: When splitting the string by commas, make sure commas inside the enclosed quotes are ignored.
     *
     * @param string $string The string to be split into array. format: "phrase", "dest lang", "src lang"
     * @return array [0] Phrase, [1] Destiation Language, [2] Source Language
     * @todo a better method might be found
     */
    public static function splitTranslateArgs(string $string): array
    {
        return str_getcsv($string, ",", substr($string, 0, 1) == '"' ? "\"" : "'", "\\");
    }

    /**
     * Hash a given Phrase
     *
     * Important: the stored hashes depend on the configured algo and salt. Changing either one
     * means that no existing phrase will be found, and that everything is translated again.
     *
     * @param string $string
     * @return string
     */
    public static function hash(string $string): string
    {
        return hash_hmac(
            config('dom_translate.hash.algo'),
            $string,
            config('dom_translate.hash.salt')
        );
    }

    /**
     * Return the correctly defined Destination Language Code
     *
     * @param string|null $destCode
     * @return string
     */
    public static function prepDestLanguage(?string $destCode = null): string
    {
        return self::normaliseLanguageCode(!empty($destCode) ? $destCode : config('dom_translate.language.dest'));
    }

    /**
     * Return the correctly defined Source Language Code
     *
     * @param string|null $srcCode
     * @return string
     */
    public static function prepSrcLanguage(?string $srcCode = null): string
    {
        return self::normaliseLanguageCode(!empty($srcCode) ? $srcCode : config('dom_translate.language.src'));
    }

    /**
     * Normalise a Language Code to its conventional casing, i.e. EN => en, zh-cn => zh-CN, zh_hans => zh-Hans
     *
     * @param string|null $code
     * @return string
     */
    public static function normaliseLanguageCode(?string $code): string
    {
        $parts = explode('-', str_replace('_', '-', strtolower(trim((string) $code))));

        foreach (array_slice($parts, 1, null, true) as $i => $part) {
            $parts[$i] = strlen($part) === 4 ? ucfirst($part) : strtoupper($part);
        }

        return implode('-', $parts);
    }

    /**
     * Not every database compares strings case-insensitively, so match both zh-CN and zh-cn.
     *
     * @param string $code
     * @return array<int, string>
     */
    public static function languageCodeVariants(string $code): array
    {
        return array_values(array_unique([$code, strtolower($code)]));
    }
}
