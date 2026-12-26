<?php

namespace Wazza\DomTranslate\Helpers;

use Wazza\DomTranslate\Controllers\TranslateController;
use Wazza\DomTranslate\Controllers\LogController;

class TranslateHelper
{
    /**
     * Pattern of an accepted language code, i.e. en, zh-CN, pt_BR or zh-Hans
     */
    public const LANGUAGE_CODE_PATTERN = '/^[a-z]{2,3}([-_][a-z]{2,4})?$/iD';

    private const DEFAULT_SYSTEM_LANGUAGE = 'en';
    private const COOKIE_LIFETIME_MINUTES = 60 * 24 * 365; // 1 year

    /**
     * Auto-translate using the current user's language preference
     *
     * @param string $text
     * @param string|null $targetLanguage
     * @param string|null $sessionAndCookieName
     * @return string
     */
    public static function autoTransl8(
        string $text,
        ?string $targetLanguage = null,
        ?string $sessionAndCookieName = null
    ): string {
        // use the current language if no target specified
        $language = $targetLanguage ?? self::currentDefinedLanguageCode($sessionAndCookieName);

        // if it's English or no translation needed, return original
        if ($language === self::DEFAULT_SYSTEM_LANGUAGE) {
            return $text;
        }

        // try and translate using the TranslateController
        try {
            // Access the TranslateController singleton from the service container
            $translator = app(TranslateController::class);
            // return the translated text
            return $translator->translate(
                $text,
                $language,
                self::DEFAULT_SYSTEM_LANGUAGE
            );
        } catch (\Exception $e) {
            // if translation fails, log it and return original text
            LogController::log('error', 1, 'Translation failed: ' . $e->getMessage(), [
                'text' => $text,
                'target_language' => $language
            ]);

            // return the original text if translation fails
            return $text;
        }
    }

    /**
     * Get the current user's preferred language
     *
     * @param string|null $sessionAndCookieName
     * @return string
     */
    public static function currentDefinedLanguageCode(?string $sessionAndCookieName = null): string
    {
        // get the session or cookie name from config if not provided
        $sessionAndCookieName = $sessionAndCookieName ?? config('dom_translate.session.language_key', 'app_language_code');

        // return the preferred language set in session or cookie, or default to app locale
        return session($sessionAndCookieName) // preferred language set in session (user select a language from a dropdown and we set it in a long session)
            ?? request()->cookie($sessionAndCookieName) // check for a cookie set by the app (..or, we set the selected language in a cookie)
            ?? config('dom_translate.language.dest') // our default destination language defined in the translation config
            ?? config('app.locale', self::DEFAULT_SYSTEM_LANGUAGE) // absolute fallback to the app's locale if nothing else is set
            ?? self::DEFAULT_SYSTEM_LANGUAGE; // if all else fails, default to English
    }

    /**
     * Set the user's preferred language and return a json response with a cookie
     *
     * @param string $langCode
     * @param string|null $sessionAndCookieName
     * @return \Illuminate\Http\JsonResponse
     */
    public static function setLanguage(
        string $langCode = 'en',
        ?string $sessionAndCookieName = null
    ) {
        // Validate the language code
        $sessionAndCookieName = $sessionAndCookieName ?? config('dom_translate.session.language_key', 'app_language_code');

        // store in session
        session([$sessionAndCookieName => $langCode]);
        LogController::log('info', 1, 'Language preference set via session: ' . $langCode);

        // also set a cookie for 1 year as backup — httpOnly and secure flags follow app config
        $cookie = cookie(
            $sessionAndCookieName,
            $langCode,
            self::COOKIE_LIFETIME_MINUTES,
            '/',
            null,
            config('session.secure', false), // honour app HTTPS setting
            true  // httpOnly — prevents JS access (XSS protection)
        );
        LogController::log('info', 1, 'Language preference set via cookie: ' . $langCode);

        // return a JSON response with the new language preference
        return response()->json([
            'message' => 'Language preference set successfully.',
            'language' => $langCode
        ])->cookie($cookie);
    }

    /**
     * Get the current language preference
     *
     * @param string|null $sessionAndCookieName
     * @return \Illuminate\Http\JsonResponse
     */
    public static function getLanguage(?string $sessionAndCookieName = null)
    {
        $language = self::currentDefinedLanguageCode($sessionAndCookieName);

        return response()->json([
            'language' => $language
        ]);
    }
}
