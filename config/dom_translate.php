<?php

return [
    // If set to true, 'phrase' => 'translation' pairs will also be stored in the local session.
    // This feature adds an additional layer above the normal DB storing functionality,
    // enabling the avoidance of unnecessary DB calls by retrieving translations from the session when available.
    // ------------------------------------------------------------
    'use_session' => env('DOM_TRANSLATE_USE_SESSION', false),

    // If set to true, 'phrase' => 'translation' pairs will be stored in the database.
    // This feature enables the storage of translations in the database, allowing for quick retrieval of translations.
    // By default this should be set to `true` to ensure that we don't make repeated API calls.
    // ------------------------------------------------------------
    'use_database' => env('DOM_TRANSLATE_USE_DATABASE', true),

    // Determines the level of logging. For production environments, we recommend using either 0 or 1.
    // `level`: 0=None; 1=High-Level; 2=Mid-Level or 3=Low-Level
    // `indicator`: Log indicator used to locate specific items in the log file.
    // ------------------------------------------------------------
    'logging' => [
        'level' => env('DOM_TRANSLATE_LOG_LEVEL', 1),
        'indicator' => env('DOM_TRANSLATE_LOG_INDICATOR', 'dom-translate'),
    ],

    // 3rd party translation service providers.
    // ------------------------------------------------------------
    'api' => [
        'provider' => env('DOM_TRANSLATE_PROVIDER', 'google'),
        'google' => [
            'controller' => "Wazza\DomTranslate\Controllers\ApiTranslate\GoogleTranslate",
            'endpoint' => "https://www.googleapis.com/language/translate/v2",
            'action' => "POST",
            'key' => env('DOM_TRANSLATE_GOOGLE_KEY', null), // https://console.cloud.google.com/apis/credentials
        ],
        'bing' => [
            'controller' => "Wazza\DomTranslate\Controllers\ApiTranslate\BingTranslate",
            'endpoint' => "https://api.cognitive.microsofttranslator.com/translate",
            'action' => "POST",
            'key' => env('DOM_TRANSLATE_BING_KEY', null), // https://portal.azure.com/#home
            'region' => env('DOM_TRANSLATE_BING_REGION', null), // optional (required for regional/multi-service resources)
        ],
        // ... add more providers here
    ],

    // Timeouts (in seconds) of the API requests. Without these, a provider outage would hang your page renders.
    // ------------------------------------------------------------
    'http' => [
        'timeout' => env('DOM_TRANSLATE_HTTP_TIMEOUT', 10),
        'connect_timeout' => env('DOM_TRANSLATE_HTTP_CONNECT_TIMEOUT', 5),
    ],

    // Maximum time (in seconds) that one request may spend on API calls for new phrases (0 = no limit).
    // Once it is reached, the remaining new phrases are shown in the source language, and translated by later requests.
    // The time is checked before each call, so the last call can still exceed it.
    // ------------------------------------------------------------
    'api_time_limit' => env('DOM_TRANSLATE_API_TIME_LIMIT', 0),

    // Below details will be used to hash a given phrase for quick loading (via index)
    // IMPORTANT: Do not change these once translations are stored. Existing phrases would no longer be found,
    // and everything would be translated (and billed) again. `algo` must be supported by hash_hmac().
    // ------------------------------------------------------------
    'hash' => [
        'salt' => env('DOM_TRANSLATE_HASH_SALT', 'DzBQ2DxKhNaF'),
        'algo' => env('DOM_TRANSLATE_HASH_ALGO', 'sha256'),
    ],

    // Only ISO-639-1 formats:
    // @link: https://en.wikipedia.org/wiki/List_of_ISO_639-1_codes
    // ------------------------------------------------------------
    'language' => [
        'src' => env('DOM_TRANSLATE_LANG_SRC', 'en'), // default source language
        'dest' => env('DOM_TRANSLATE_LANG_DEST', 'af'), // default destination language
    ],

    // Route configuration for language endpoints
    // ------------------------------------------------------------
    'routes' => [
        'enabled' => env('DOM_TRANSLATE_ROUTES_ENABLED', true), // enable/disable automatic route registration
        'prefix' => env('DOM_TRANSLATE_ROUTES_PREFIX', 'api/translate'), // route prefix
        'middleware' => env('DOM_TRANSLATE_ROUTES_MIDDLEWARE', 'web'), // middleware to apply
    ],

    // Session configuration for language preference storage
    // ------------------------------------------------------------
    'session' => [
        'language_key' => env('DOM_TRANSLATE_SESSION_KEY', 'app_language_code'), // session/cookie key name
    ],

    // Middleware configuration for automatic locale setting
    // ------------------------------------------------------------
    'middleware' => [
        'auto_locale' => env('DOM_TRANSLATE_MIDDLEWARE_ENABLED', true), // enable/disable SetLocaleMiddleware
        'auto_apply' => env('DOM_TRANSLATE_MIDDLEWARE_AUTO_APPLY', true), // automatically apply to 'web' middleware group
    ],

    // Translation editor: a page where selected people can search for translations and correct them.
    // Anything that is missing, empty or misspelled here denies access.
    // ------------------------------------------------------------
    'admin' => [
        'enabled' => env('DOM_TRANSLATE_ADMIN_ENABLED', false),
        'path' => env('DOM_TRANSLATE_ADMIN_PATH', 'translations-admin'),

        // Who has access? Only the settings of the selected mode are used.
        // `users`: the logged in users that are listed below
        // `gate`: the logged in users that pass the Laravel gate / permission below
        // `password`: anyone with the username and password below (for sites without user accounts)
        'access' => env('DOM_TRANSLATE_ADMIN_ACCESS', 'users'),

        // `users` and `gate`: the auth guard to use (null = the default guard of the site).
        // Set this if your site has separate logins, i.e. for customers and staff: their ids overlap!
        'guard' => env('DOM_TRANSLATE_ADMIN_GUARD', null),

        // `users`: comma separated lists (or arrays). Ids are the safest choice; emails must be verified.
        'user_ids' => env('DOM_TRANSLATE_ADMIN_USER_IDS', ''),
        'user_emails' => env('DOM_TRANSLATE_ADMIN_USER_EMAILS', ''),

        // `gate`: name of the gate or permission
        'gate' => env('DOM_TRANSLATE_ADMIN_GATE', 'manage-translations'),

        // `password`: generate these with `php artisan dom-translate:admin-password`
        'username' => env('DOM_TRANSLATE_ADMIN_USERNAME', null),
        'password_hash' => env('DOM_TRANSLATE_ADMIN_PASSWORD_HASH', null),
    ],
];
