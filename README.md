<p align="center">
    <a href="https://github.com/wazzac/laravel-translate/releases"><img alt="Version" src="https://img.shields.io/github/v/tag/wazzac/laravel-translate?label=version&sort=semver"></a>
    <a href="https://github.com/wazzac/laravel-translate/actions"><img alt="Tests" src="https://img.shields.io/badge/tests-passing-brightgreen"></a>
    <img alt="Laravel" src="https://img.shields.io/badge/Laravel-12.x%20%7C%2013.x-red?logo=laravel">
    <img alt="PHP" src="https://img.shields.io/badge/PHP-8.2%2B-blue?logo=php">
    <a href="https://github.com/wazzac/laravel-translate/blob/main/LICENSE"><img alt="License" src="https://img.shields.io/github/license/wazzac/laravel-translate"></a>
    <a href="https://github.com/wazzac/laravel-translate/issues"><img alt="Issues" src="https://img.shields.io/github/issues/wazzac/laravel-translate"></a>
    <a href="https://buymeacoffee.com/wazzac"><img alt="Buy me a coffee" src="https://img.shields.io/badge/Buy%20me%20a%20coffee-☕-yellow?style=flat&logo=buy-me-a-coffee"></a>
</p>

# Laravel Translate Package

A Laravel package that uses Blade directives to provide real-time translations for any phrase in your views — backed by a smart caching layer (session → database → cloud API) to minimise API calls and costs.

_Write your Blade templates in English, serve every visitor in their own language — automatically._

---

## Table of Contents

- [How it Works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Translation Providers](#translation-providers)
  - [Google Cloud Translation](#google-cloud-translation-setup)
  - [Bing / Azure Cognitive Translator](#bing--azure-cognitive-translator-setup)
- [Blade Directives](#blade-directives)
- [Auto-Translation (`@transl8auto`)](#auto-translation-transl8auto)
- [Language Preference API Routes](#language-preference-api-routes)
- [SetLocale Middleware](#setlocale-middleware)
- [Translating in Advance](#translating-in-advance)
- [Translation Editor](#translation-editor)
- [Using the Helper Directly](#using-the-helper-directly)
- [Upgrading to v2.6.1](#upgrading-to-v261)
- [Upgrading to v2.6](#upgrading-to-v26)
- [Upgrading to v2.5](#upgrading-to-v25)
- [Troubleshooting](#troubleshooting)
- [Contributing](#contributing)

---

## How it Works

Three database tables (`domt_languages`, `domt_phrases`, `domt_translations`) power a three-level cache:

1. **Session** _(fastest)_ — if `DOM_TRANSLATE_USE_SESSION=true`, translations are stored in the user's session after the first retrieval.
2. **Database** _(fast)_ — if `DOM_TRANSLATE_USE_DATABASE=true` _(default)_, translations are stored and retrieved from the DB. Each phrase is hashed (SHA-256 HMAC) and stored in an indexed column for fast lookups, and fetched with a single query.
3. **Cloud API** _(fallback)_ — only when no cached translation exists. The result is immediately stored in the DB (and session) to prevent future API calls.

> Within a single request, a repeated phrase is only looked up once. Each _different_ phrase on a page takes one session or database lookup per request; the cloud API is only called the first time a phrase is seen in a language.
>
> No lookup is made at all when the source and destination language are the same.

### The first visit is slower

The first time a phrase is shown in a language, it has to be translated by the cloud API while the page renders. Each new phrase takes its own API call, one after another, so **the very first visit to a page in a new language can be slow**, especially if the page has many phrases.

This happens only once per phrase and language. The translation is then stored in the database, and every later visit, by any visitor, is much quicker. For example, a page with many new phrases took 30 seconds on its first visit in Swedish, and 0.5 seconds on the second.

To spare your visitors the slow first visit:

- **Translate in advance (recommended):** run `php artisan dom-translate:warm fr sv` when you add a language, or after a deploy. See [Translating in Advance](#translating-in-advance).
- **Limit the waiting time:** set `DOM_TRANSLATE_API_TIME_LIMIT` to show the remaining new phrases in the source language, and translate them on later visits.

> This requires `DOM_TRANSLATE_USE_DATABASE=true` _(default)_. Without the database, translations are not shared between visitors, and the API is called far more often.

---

## Requirements

| Requirement | Version |
|---|---|
| PHP | **^8.2** |
| Laravel | **^12.0 \|\| ^13.0** (Laravel 13 requires PHP 8.3+) |
| GuzzleHTTP | `^7.8 \|\| ^8.0` (auto-installed) |
| Cloud API key | Google _or_ Bing (at least one) |

---

## Installation

```bash
composer require wazza/dom-translate
```

Publish the config and migrations, then run the migrations:

```bash
php artisan vendor:publish --tag="dom-translate-config"
php artisan vendor:publish --tag="dom-translate-migrations"
php artisan migrate
```

Add your API key(s) to `.env`:

```env
DOM_TRANSLATE_GOOGLE_KEY=your_google_key_here
# or
DOM_TRANSLATE_BING_KEY=your_bing_key_here
DOM_TRANSLATE_PROVIDER=bing
```

Clear config cache:

```bash
php artisan config:clear
```

> **Auto-discovery:** The service provider is auto-discovered. No manual registration is needed in `bootstrap/providers.php` unless you have disabled package discovery.

---

## Configuration

After publishing, the config file is at `config/dom_translate.php`. All settings are also controllable via `.env`:

```env
# Caching layers
DOM_TRANSLATE_USE_SESSION=false         # Cache translations in the user's session
DOM_TRANSLATE_USE_DATABASE=true         # Cache translations in the database (recommended)

# Translation provider
DOM_TRANSLATE_PROVIDER=google           # 'google' or 'bing'
DOM_TRANSLATE_GOOGLE_KEY=               # Google Cloud Translation API v2 key
DOM_TRANSLATE_BING_KEY=                 # Azure Cognitive Services subscription key
DOM_TRANSLATE_BING_REGION=              # Azure region (required for regional/multi-service resources)
DOM_TRANSLATE_HTTP_TIMEOUT=10           # Max. seconds an API request may take
DOM_TRANSLATE_HTTP_CONNECT_TIMEOUT=5    # Max. seconds to wait for the API connection
DOM_TRANSLATE_API_TIME_LIMIT=0          # Max. seconds one request may spend on API calls (0 = no limit)

# Languages
DOM_TRANSLATE_LANG_SRC=en              # Default source language (ISO 639-1)
DOM_TRANSLATE_LANG_DEST=af             # Default destination language (ISO 639-1)

# Phrase hashing
DOM_TRANSLATE_HASH_SALT=DzBQ2DxKhNaF  # Change this — used in HMAC hash
DOM_TRANSLATE_HASH_ALGO=sha256

# Logging (0=off, 1=high, 2=mid, 3=verbose)
DOM_TRANSLATE_LOG_LEVEL=1
DOM_TRANSLATE_LOG_INDICATOR=dom-translate

# Language preference routes
DOM_TRANSLATE_ROUTES_ENABLED=true
DOM_TRANSLATE_ROUTES_PREFIX=api/translate
DOM_TRANSLATE_ROUTES_MIDDLEWARE=web

# Session/cookie key for language preference
DOM_TRANSLATE_SESSION_KEY=app_language_code

# SetLocale middleware
DOM_TRANSLATE_MIDDLEWARE_ENABLED=true
DOM_TRANSLATE_MIDDLEWARE_AUTO_APPLY=true
```

> **Important:** Choose `DOM_TRANSLATE_HASH_SALT` (a unique value per application) and `DOM_TRANSLATE_HASH_ALGO` _before_ you store your first translation, and leave them alone after that. Changing either one means that existing phrases are no longer found, so everything is translated and billed again.

> **Which hash algorithm?** Keep `sha256`. Hashing a phrase takes about a microsecond or less with any algorithm, which is negligible next to the database query that follows. On modern CPUs SHA-256 is often as fast as, or faster than, SHA-1. Non-cryptographic algorithms such as `xxh128` are not supported by PHP's `hash_hmac()` and will throw an error.

---

## Translation Providers

### Google Cloud Translation Setup

1. Visit [Google Cloud Console](https://console.cloud.google.com/) and create a project.
2. Enable **Cloud Translation API** under _APIs & Services → Library_.
3. Create an API key under _APIs & Services → Credentials_.
4. Restrict the key to **Cloud Translation API** to limit exposure.
5. Add to `.env`:
   ```env
   DOM_TRANSLATE_PROVIDER=google
   DOM_TRANSLATE_GOOGLE_KEY=your_key_here
   ```

**Free tier:** 500,000 characters/month. Billing account required even for free tier.

**Test with curl:**
```bash
curl -X POST \
  "https://www.googleapis.com/language/translate/v2?key=YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"q":"Hello world","target":"fr","source":"en"}'
```

---

### Bing / Azure Cognitive Translator Setup

1. Sign in to the [Azure Portal](https://portal.azure.com/).
2. Create a **Cognitive Services** resource (or a dedicated **Translator** resource).
3. Copy one of the subscription keys from _Keys and Endpoint_.
4. Add to `.env`:
   ```env
   DOM_TRANSLATE_PROVIDER=bing
   DOM_TRANSLATE_BING_KEY=your_azure_key_here
   DOM_TRANSLATE_BING_REGION=westeurope   # only for regional/multi-service resources
   ```

The language codes in `domt_languages` are Google's. Those that Azure names differently (`zh-CN`, `zh-TW`, `iw`, `tl`, `no`, `sr`) are converted automatically.

**Free tier:** 2,000,000 characters/month (F0 tier).

---

### When the API returns an error

Phrases that are already stored are not affected. New phrases are shown in the source language, and the API is left alone for a while:

| Error | No API calls for |
|---|---|
| No connection or timeout, `429`, `5xx` | The rest of the request (at most 30 seconds) |
| `401`, `403` (key or subscription refused) | 5 minutes, for all requests |
| `400` | No pause, as a single phrase can cause it |

The API's error message is logged once per pause. The 5 minutes are kept in your application cache. They end early if you change the provider's settings, such as its key, or if `dom-translate:warm` translates a phrase.

### Custom providers

Implement `CloudTranslateInterface`, and add your class to `api` in the config file. Implement `CloudTranslateBatchInterface` instead if the API accepts several phrases per request. Throw a `CloudTranslateException` with the HTTP status code to get the pauses above.

---

## Blade Directives

### `@transl8(phrase[, dest[, src]])`

The primary directive. Translates a phrase to the destination language.

```blade
{{-- Use config defaults for src/dest languages --}}
<p>@transl8("I like this feature.")</p>

{{-- Specify destination --}}
<p>@transl8("We need to test it in staging.", "de")</p>

{{-- Specify both source and destination --}}
<p>@transl8("Wie weet waar Willem Wouter woon?", "en", "af")</p>
```

> **Output is not escaped.** The directives print the translation as-is, so that phrases may contain HTML. Never pass user input to them.

### Language-Specific Shortcuts

Pre-registered directives for common languages:

```blade
<p>@transl8fr("Translated to French")</p>
<p>@transl8de("Translated to German")</p>
<p>@transl8nl("Translated to Dutch")</p>
<p>@transl8es("Translated to Spanish")</p>
<p>@transl8it("Translated to Italian")</p>
<p>@transl8pt("Translated to Portuguese")</p>
<p>@transl8ru("Translated to Russian")</p>
<p>@transl8zhcn("Translated to Chinese Simplified")</p>
<p>@transl8zhtw("Translated to Chinese Traditional")</p>
<p>@transl8af("Translated to Afrikaans")</p>
<p>@transl8ar("Translated to Arabic")</p>
```

**Adding more languages** in your `AppServiceProvider::register()`:

```php
use Wazza\DomTranslate\Controllers\TranslateController;

Blade::directive('transl8ja', function ($string) {
    return "<?= app(\\" . TranslateController::class . "::class)->translate({$string}, 'ja', 'en'); ?>";
});
```

### `@transl8auto(phrase)`

Translates to whatever language is stored in the user's session or cookie. See [Auto-Translation](#auto-translation-transl8auto) below.

```blade
<h1>@transl8auto("Welcome to our website!")</h1>
<p>@transl8auto("This content adapts to the visitor's preferred language.")</p>
```

---

## Auto-Translation (`@transl8auto`)

`@transl8auto` is the most powerful directive. It reads the user's language preference (set via a language switcher) and translates accordingly — no per-phrase language specification needed.

### Language priority order

1. **Session** — `session('app_language_code')`
2. **Cookie** — `cookie('app_language_code')`
3. **Config default** — `dom_translate.language.dest`
4. **App locale** — `config('app.locale')`
5. **English** — final fallback

### Building a language switcher

**1. Add a selector to your layout:**

```blade
<select id="languageSelector">
    <option value="en">English</option>
    <option value="fr">Français</option>
    <option value="de">Deutsch</option>
    <option value="es">Español</option>
    <option value="nl">Nederlands</option>
    <option value="af">Afrikaans</option>
</select>
```

**2. Wire it up with JavaScript:**

```javascript
const selector = document.getElementById('languageSelector');

// Restore current preference on load
fetch('/api/translate/get-language')
    .then(r => r.json())
    .then(data => { selector.value = data.language; });

// Persist change and reload
selector.addEventListener('change', async function () {
    await fetch('/api/translate/set-language', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({ language: this.value })
    });
    window.location.reload();
});
```

### Vue 3 Component Example

```vue
<template>
  <select v-model="language" @change="switchLanguage">
    <option value="en">English</option>
    <option value="fr">Français</option>
    <option value="de">Deutsch</option>
    <option value="es">Español</option>
  </select>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import axios from 'axios'

const language = ref('en')

onMounted(async () => {
    const { data } = await axios.get('/api/translate/get-language')
    language.value = data.language
})

async function switchLanguage() {
    await axios.post('/api/translate/set-language', { language: language.value })
    window.location.reload()
}
</script>
```

---

## Language Preference API Routes

Enabled by default. Can be disabled with `DOM_TRANSLATE_ROUTES_ENABLED=false`.

### `POST /api/translate/set-language`

```http
POST /api/translate/set-language
Content-Type: application/json

{ "language": "fr" }
```

Response:
```json
{
    "message": "Language preference set successfully.",
    "language": "fr"
}
```

Also sets a 1-year, `httpOnly` cookie with the preference.

### `GET /api/translate/get-language`

```http
GET /api/translate/get-language
```

Response:
```json
{ "language": "fr" }
```

### Disable routes and roll your own

```env
DOM_TRANSLATE_ROUTES_ENABLED=false
```

```php
use Wazza\DomTranslate\Helpers\TranslateHelper;

class LanguageController extends Controller
{
    public function set(Request $request)
    {
        $request->validate(['language' => ['required', 'string', 'regex:' . TranslateHelper::LANGUAGE_CODE_PATTERN]]);
        return TranslateHelper::setLanguage($request->input('language'));
    }

    public function get()
    {
        return TranslateHelper::getLanguage();
    }
}
```

---

## SetLocale Middleware

`SetLocaleMiddleware` automatically syncs Laravel's application locale — and Carbon's locale — to the user's language preference on every request.

This ensures `__()`, `trans()`, `@lang`, validation messages, and Carbon date formatting all use the same language as the translate directives.

**Enabled by default.** To disable:

```env
DOM_TRANSLATE_MIDDLEWARE_ENABLED=false
```

To keep the middleware but not auto-apply it to the `web` group:

```env
DOM_TRANSLATE_MIDDLEWARE_AUTO_APPLY=false
```

Then apply it manually where needed:

```php
// routes/web.php
Route::middleware(['web', 'dom-translate.locale'])->group(function () {
    // your routes
});
```

---

## Translating in Advance

```bash
php artisan dom-translate:warm fr sv
```

This translates all phrases in `domt_phrases` that have no translation yet in French and Swedish. Phrases are sent in batches of up to 100 (or 5,000 characters), so it takes far fewer API calls than page views would. Run it when you add a language, or after a deploy.

- Existing translations are never overwritten, including those that were corrected in the [translation editor](#translation-editor). If nothing is missing, no API calls are made.
- The command only knows phrases that were translated before, in any language. To include the phrases of a new page, first visit it in one language.
- If the API refuses or cannot be reached, the command stops. Everything translated so far is stored; run it again to continue.
- The exit code is not 0 if some phrases were not translated. Use `|| true` if this should not stop your deploy script.
- Your provider charges for the translated characters as usual.

To also keep page views fast for phrases that are still new, limit the time that each request may spend on API calls:

```env
DOM_TRANSLATE_API_TIME_LIMIT=3
```

Once the limit is reached, the remaining new phrases are shown in the source language, and translated by later requests. Do not use this if you cache whole pages, as a partly translated page could be cached. The time is checked before each call, so the last call can exceed it. The limit also applies to `translate()` calls in your own commands and queued jobs.

---

## Translation Editor

A page where selected people can search for a phrase or translation, and correct it. Corrections are shown on the site immediately, and the automatic translation can always be restored.

The editor is **disabled by default**. Run `php artisan migrate`, choose one of the access modes below, and open `/translations-admin` (change the address with `DOM_TRANSLATE_ADMIN_PATH`). It requires `DOM_TRANSLATE_USE_DATABASE=true`.

### Who has access?

Exactly one mode is active. The settings of the other modes are ignored, and settings that are missing, empty or misspelled admit nobody.

**1. `users`: specific users of your site** _(default)_

```env
DOM_TRANSLATE_ADMIN_ENABLED=true
DOM_TRANSLATE_ADMIN_ACCESS=users
DOM_TRANSLATE_ADMIN_USER_IDS=1,42
```

You can also, or instead, set `DOM_TRANSLATE_ADMIN_USER_EMAILS`. Ids are the safest choice. Email addresses only count if they are verified (`hasVerifiedEmail()` on your user model), as anyone could otherwise register with a listed address.

**2. `gate`: a Laravel gate or permission**

```env
DOM_TRANSLATE_ADMIN_ENABLED=true
DOM_TRANSLATE_ADMIN_ACCESS=gate
DOM_TRANSLATE_ADMIN_GATE=manage-translations
```

```php
// AppServiceProvider::boot()
Gate::define('manage-translations', fn (User $user) => $user->is_admin);
```

Permissions of packages that register them with Laravel's gate, such as `spatie/laravel-permission`, work by name.

**3. `password`: one username and password, for sites without user accounts**

```bash
php artisan dom-translate:admin-password
```

Copy the printed lines to your `.env`, including the single quotes around the hash. Plain text passwords are refused. Login attempts are limited, and changing the password logs everyone out. Only use this mode over HTTPS.

> **Separate logins for customers and staff?** Set `DOM_TRANSLATE_ADMIN_GUARD` to the guard of your staff. Customer 1 and staff member 1 are different people with the same id!

> Do you use `config:cache` or `route:cache`? Run these again after each change, also when you remove someone's access.

### What can be corrected?

- The HTML tags of a correction must be the same as in the original phrase (or its automatic translation), as translations are printed unescaped.
- Other special characters, such as quotes, are stored as HTML entities. If you print a translation with `{{ }}` instead of a directive, these are visible as `&#39;`; Google's own translations have the same effect.
- With `DOM_TRANSLATE_USE_SESSION=true`, corrections reach visitors through your application cache. If your site runs on several servers, use a cache that they share (Redis, database).

To change the look of the page, publish it with `php artisan vendor:publish --tag="dom-translate-views"`.

---

## Using the Helper Directly

`TranslateHelper` and `PhraseHelper` are also available for use in controllers, jobs, or anywhere outside Blade:

```php
use Wazza\DomTranslate\Helpers\TranslateHelper;
use Wazza\DomTranslate\Controllers\TranslateController;

// Translate directly
$translated = app(TranslateController::class)->translate('Hello world', 'fr', 'en');

// Auto-translate using current user's preference
$translated = TranslateHelper::autoTransl8('Hello world');

// Get current user's language code
$lang = TranslateHelper::currentDefinedLanguageCode();

// Set language preference (returns JsonResponse with cookie)
return TranslateHelper::setLanguage('de');
```

---

## Upgrading to v2.6.1

There are no new migrations, and no config changes are needed. If you use `config:cache`, run it again.

---

## Upgrading to v2.6

Back up your database, and then run the new migration. Clear the compiled views as well, so that the corrected directives are used:

```bash
php artisan migrate
php artisan view:clear
```

The migration prepares the tables for the [translation editor](#translation-editor). It also merges phrases and translations that were stored more than once by simultaneous requests, and prevents new duplicates. The translation that is currently shown on your site is the one that is kept.

A phrase can now have only one translation per language. Your own code gets a `UniqueConstraintViolationException` if it adds a second one, i.e. with `Phrase::addTranslation()`.

No config changes are needed. Some output may change, because of bugs that were fixed:

1. **`@transl8("phrase", "de")` now translates to German.** The language arguments were ignored, and `DOM_TRANSLATE_LANG_DEST` was always used.
2. **`@transl8("Hello, world")` now works.** Phrases with a comma were cut off at the first comma.
3. **Phrases that start or end with a quote keep it**, i.e. `She said "yes"`. These particular phrases are translated once more, as their hash changes.
4. **The default log level is now 1** instead of 3, if you have neither published the config nor set `DOM_TRANSLATE_LOG_LEVEL`. Successful lookups are only logged from level 2.
5. **`SetLocaleMiddleware` now also runs in your HTTP tests**, as it already did in production. Tests that rely on the locale may need `DOM_TRANSLATE_LANG_DEST` or `DOM_TRANSLATE_MIDDLEWARE_AUTO_APPLY=false` in `phpunit.xml`.

---

## Upgrading to v2.5

If you are upgrading from v2.4.x:

1. **Re-publish migrations** — the migration files have been updated to anonymous class syntax (required by Laravel 12). If you have already run the old migrations, no action is needed for existing databases. For fresh installs, re-publish:
   ```bash
   php artisan vendor:publish --tag="dom-translate-migrations" --force
   php artisan migrate
   ```

2. **No breaking changes** — all Blade directives, config keys, and `.env` variables remain identical.

3. **BingTranslate is now implemented** — if you set `DOM_TRANSLATE_PROVIDER=bing` in your `.env`, it will now work with the Azure Cognitive Translator v3 API.

4. **Cookie security** — the language preference cookie is now `httpOnly=true` (XSS protection). This is transparent to your application.

5. **`DOM_TRANSLATE_HASH_SALT`** — if you are using a custom salt, ensure it remains set in your `.env` to preserve existing hash lookups in the database.

---

## Troubleshooting

### The first page load in a new language is very slow

This is expected: new phrases are translated by the cloud API once, and served from the database after that. See [The first visit is slower](#the-first-visit-is-slower) for how to avoid it.

### `E_STRICT` deprecation warnings during `composer install`

```
Deprecation Notice: Constant E_STRICT is deprecated in /usr/share/php/Composer/Util/Silencer.php
```

This is **not** caused by this package. It is caused by an outdated system-level Composer installation (typically `/usr/share/php/Composer/`). Update your server's Composer:

```bash
sudo composer self-update
# or, on Debian/Ubuntu:
sudo apt-get install --only-upgrade composer
```

### Translations not showing / returning original phrase

1. Check your API key is set: `DOM_TRANSLATE_GOOGLE_KEY` or `DOM_TRANSLATE_BING_KEY`.
2. Review Laravel's log for API errors (`DOM_TRANSLATE_LOG_LEVEL` must be at least 1). The API's own message explains the cause.
3. Did you fix a `401` or `403` at Google or Azure, without changing your `.env`? New phrases are translated again after 5 minutes at most, see [When the API returns an error](#when-the-api-returns-an-error).
4. Ensure the destination language code (`DOM_TRANSLATE_LANG_DEST`) exists in the `domt_languages` table.
5. Clear config and view cache:
   ```bash
   php artisan config:clear
   php artisan view:clear
   ```

### `MissingAppKeyException` in tests

Ensure `APP_KEY` is set in `phpunit.xml` or your `.env.testing`. The package's test suite sets a dummy key automatically for its own tests.

### Language not persisting between requests

Ensure `DOM_TRANSLATE_USE_SESSION=true` or that cookies are being sent with requests. For AJAX requests, verify the `X-CSRF-TOKEN` header is included in `POST` calls.

---

## Contributing

Contributions are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request. For security vulnerabilities, see [SECURITY.md](SECURITY.md).

---

<p align="center">Made with ☕ by <a href="https://www.wazzac.dev">Warren Coetzee</a></p>
