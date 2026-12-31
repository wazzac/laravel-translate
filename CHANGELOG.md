# Release Notes

## v2.6.1 `2026-12-31`

### Added
- **`dom-translate:warm` command**, i.e. `php artisan dom-translate:warm fr sv`. Translates every stored phrase that has no translation yet in the given languages, with up to 100 phrases per API call. Run it after a deploy or when you add a language, so that visitors do not have to wait for the API. Existing and corrected translations are never overwritten.
- **`DOM_TRANSLATE_API_TIME_LIMIT`:** the maximum number of seconds that one request may spend on API calls. The remaining new phrases are shown in the source language, and translated by later requests. Default: 0 (no limit).
- **`CloudTranslateBatchInterface`** for providers that can translate several phrases with one request. Google and Bing both implement it. Custom providers that only implement `CloudTranslateInterface` keep working.
- **`CloudTranslateException`**, thrown by both providers if the API answers with an error. Its code is the HTTP status code.

### Fixed
- **Every new phrase made its own failing API call if the API answered with an error**, on every page view. After a 401, 403, 429 or 5xx, the API is no longer called for the rest of that request (at most 30 seconds). After a 401 or 403, other requests do not call it for 5 minutes either, unless the provider settings (such as the API key) change.
- **API errors were logged without their cause.** The log now contains the error message of the API, once per pause. The API key is removed from it.

---

## v2.6.0 `2026-12-26`

### Added
- **Translation editor:** a page to search for translations, correct them, and restore the automatic ones. Disabled by default. Access is limited to listed users, a Laravel gate, or a username and password. See the README.
- **`dom-translate:admin-password` command** to generate the settings of the password login.
- **Laravel 13 and Guzzle 8 support**, next to Laravel 12 and Guzzle 7.
- **API timeouts:** `DOM_TRANSLATE_HTTP_TIMEOUT` (10s) and `DOM_TRANSLATE_HTTP_CONNECT_TIMEOUT` (5s). Requests had no timeout, so a provider outage could hang page renders. If the API cannot be reached, it is not called again for the rest of that request (at most 30 seconds).
- **Tests** for the full translation flow, all Blade directives and both API providers. None of them need an API key.

### Changed
- **New migration (`php artisan migrate`):** merges duplicate phrases and translations, adds unique indexes, and adds the columns for the editor to `domt_translations`.
- **Faster lookups:** a stored translation is found with one join on the phrase hash, instead of nested `EXISTS` subqueries. Phrases that are repeated within a request are only looked up once.
- **`TranslateController` is a scoped binding** (was: singleton), so its in-memory translations do not go stale in Octane or queue workers.
- **Default log level is 1** (was: 3). Successful lookups are now logged from level 2.
- **Composer packages updated.** This resolves all known security advisories in the locked (development) dependencies.

### Fixed
- **`@transl8` ignored its language arguments** and always used the default languages.
- **`@transl8` cut phrases off at the first comma.**
- **`@transl8ar` never worked with the database enabled:** it used `ar-SA`, which is not in `domt_languages`.
- **`@transl8zhcn` / `@transl8zhtw` failed on case-sensitive databases** (PostgreSQL, SQLite), as language codes were lowercased.
- **Repeated API charges:** the API was called on every render if the language is not in `domt_languages`, or if the source and destination language are the same. It is no longer called in these cases.
- **Quotes at the start or end of a phrase were removed**, even if they did not wrap the whole phrase.
- **Bing:** language codes that Azure names differently (Chinese, Hebrew, Filipino, Norwegian, Serbian) are now converted.
- **`DOM_TRANSLATE_USE_DATABASE=1` (or `on`) silently disabled the database.** The same applied to `DOM_TRANSLATE_USE_SESSION`.
- **Simultaneous requests could store a phrase or translation twice.**
- **Server error on a stored translation without a value.**
- **`SetLocaleMiddleware` was lost** if the HTTP kernel synced its middleware groups after the package booted, such as in HTTP tests.
- **PHP 8.4 deprecation** of `str_getcsv()` without an escape argument.

### Security
- **Google API key is sent as a header** instead of in the URL, which ended up in the logs when a connection failed.
- **`set-language` validates the format of the language code.** A value such as `a/b` was stored, and then caused a server error on every later request of that visitor. Codes such as `zh-Hans` are now accepted.

---

## v2.5.0 `2026-05-22`

### Added
- **BingTranslate provider:** Full implementation of Azure Cognitive Translator v3 (`BingTranslate.php`). Set `DOM_TRANSLATE_PROVIDER=bing` and `DOM_TRANSLATE_BING_KEY=...` to use it alongside or instead of Google.
- **LanguageFactory:** Added `database/factories/LanguageFactory.php` — the `Language` model factory was missing, causing `Language::newFactory()` to silently fall back to `PhraseFactory`.
- **Laravel 12 support:** Package now targets `laravel/framework: ^12.0`.

### Changed
- **PHP minimum raised to `^8.2`:** Drops PHP 8.1 and aligns with Laravel 12's own requirement.
- **Anonymous migration classes:** All three migration files converted to `return new class extends Migration {}` syntax (required for Laravel 9+ compatibility and Laravel 12 best practices).
- **Return types on all Eloquent relationship methods:** `HasMany`, `BelongsTo`, and collection return types added across `Language`, `Phrase`, and `Translation` models.
- **`CloudTranslateInterface::cloudTranslate()` return type:** Added `: string` to the interface contract, enforced on both `GoogleTranslate` and `BingTranslate`.
- **Provider binding moved to `ServiceProvider::register()`:** `App::bind(CloudTranslateInterface::class, ...)` was previously called on every single translation request inside `TranslateController::translate()`. It is now bound once at container-registration time in `DomTranslateServiceProvider::register()`.
- **`Phrase` union types:** `addTranslations()`, `removeTranslations()` now declare `Translation|Collection` parameter and return types.
- **`PhraseHelper::sanitise()` null-safe:** Parameter changed to `?string` with an explicit `(string)` cast, preventing type errors when `null` is passed.
- **Test suite modernised:** PHPUnit doc-comment annotations (`@test`, `@group`) replaced with PHP 8 attributes (`#[Test]`, `#[Group]`). SQLite test database switched from file path to `:memory:`. `APP_KEY` now configured in `phpunit.xml` and `getEnvironmentSetUp()` to prevent `MissingAppKeyException`.
- **`BladeTranslateTest` skips without API key:** Test is now skipped (via `markTestSkipped()`) when `DOM_TRANSLATE_GOOGLE_KEY` is empty, instead of failing with an HTTP error.
- **`LanguageControllerTest` correct base class:** Was erroneously extending `Tests\TestCase` (application-level); corrected to `Wazza\DomTranslate\Tests\TestCase`.
- **Removed legacy `DatabaseTransactions` and `withFactories()`** from `TestCase` — incompatible with `DatabaseMigrations` and not available in modern Testbench.
- **Removed deprecated `DispatchesJobs` and `ValidatesRequests`** traits from `BaseController` — removed in Laravel 11+.
- **Autoload-dev namespace collision fixed:** Duplicate `"Wazza\\DomTranslate\\": "src/"` entry in `autoload-dev` removed; it conflicted with the canonical `autoload` entry and caused test namespace resolution issues.
- **Removed `laravel/legacy-factories`** from `require-dev` — not needed with modern Eloquent factories.

### Fixed
- **SQL injection in languages migration:** `DB::statement("INSERT INTO ... '{$code}','{$name}'...")` replaced with `DB::table('domt_languages')->insert([...])` using parameterised arrays.
- **`Language::newFactory()` wrong factory:** Was returning `PhraseFactory::new()` instead of the (newly created) `LanguageFactory`.
- **`Phrase::removeTranslations()` single-item branch:** Added an early `return;` so the method does not continue into collection logic and call `pluck()` on a `Translation` instance.
- **`TranslateController` typo:** Exception message `"destincation"` corrected to `"destination"`.
- **`BladeTranslateTest` static call:** `TranslateController::translate()` is not a static method; call corrected to `app(TranslateController::class)->translate()`.

### Security
- **Cookie `httpOnly` flag set to `true`** in `TranslateHelper::setLanguage()`: prevents JavaScript from reading the language preference cookie (XSS mitigation).
- **Cookie `secure` flag** now honours `config('session.secure', false)` instead of being hard-coded `false`, ensuring the cookie is HTTPS-only on production.
- **SQL injection eliminated** in the `domt_languages` migration seeding (see above).

---

## v2.4.1 `2025-08-18`

### Fixed
- Fixed a bug where the `./src/Helpers/PhraseHelper.php` file was incorrectly named (started with a small p).

## v2.4.0 `2025-07-27`

### Added
- **Auto-Translation API Routes:** Added automatic HTTP endpoints (`/set-language/{code}` and `/get-language`) for seamless language management via AJAX/JavaScript
- **SetLocaleMiddleware:** New middleware that automatically synchronizes Laravel's application locale with the translation system and Carbon date localization
- **Automatic View Cache Clearing:** Language changes now automatically clear Laravel's view cache to ensure immediate translation updates
- **Enhanced TranslateHelper:** Added `currentDefinedLanguageCode()` method and improved `setLanguage()` with automatic cache clearing
- **LanguageController:** New dedicated controller for handling language preference API endpoints with proper validation and JSON responses
- **Comprehensive Documentation:** Extensively enhanced README.md with step-by-step Google Cloud Translation API setup, JavaScript examples, Vue.js components, troubleshooting guides, and best practices

### Changed
- **Unified Language Experience:** The package now provides seamless integration between custom translations and Laravel's built-in localization system
- **Improved Performance:** Automatic cache management ensures optimal performance without manual intervention
- **Enhanced Developer Experience:** Complete documentation with real-world examples, troubleshooting guides, and implementation patterns

### Fixed
- **View Cache Persistence:** Resolved issues where translated content would persist in view cache after language changes
- **Locale Synchronization:** Fixed discrepancies between custom translation system and Laravel's locale settings


## v2.3.0 `2025-06-17`

### Changed
- Refactored `TranslateController` to use instance (non-static) methods and registered it as a singleton in the service provider.
- Updated all Blade directives in `DomTranslateServiceProvider` to use the singleton instance via `app(TranslateController::class)`.
- Improved Blade directive registration for proper PHP syntax and singleton usage.


## v2.2.1 `2024-07-21`
### Updated
- Renamed the `PhraseHelper.php` class to conform to PSR-1.

## v2.2.0 `2024-07-15`
### Added
- Added `DOM_TRANSLATE_USE_DATABASE` to the config file. This will allow you enable or disable the db phrase and translation storage.

### Updated
- Updated the Readme.md documentation and made a few improvements.
- General improvements to package logging.

## v2.1.0 `2024-06-25`
### Added
- `CODE_OF_CONDUCT.md` file.
- `CONTRIBUTING.md` file.
- `SECURITY.md` file.

### Updated
- Composer packages.

## v2.0.0 `2023-10-26`
### Added
- **Support for Laravel v10.x:** Updated domTranslate to Laravel.v10 support. _(Previous versions v1.x supported Laravel v7, and v2.x supports Laravel v10.)_
- **Additional Blade Directives:** Included more language-specific Blade directives for enhanced translation capabilities. New supported options include:
    ```blade
    {{-- Original --}}
    <p>@transl8fr("This phrase will be translated to French.")</p>
    <p>@transl8de("This phrase will be translated to German.")</p>
    <p>@transl8je("This phrase will be translated to Japanese.")</p>
    {{-- New --}}
    <p>@transl8nl("This phrase will be translated to Dutch.")</p>
    <p>@transl8es("This phrase will be translated to Spanish.")</p>
    <p>@transl8it("This phrase will be translated to Italian.")</p>
    <p>@transl8pt("This phrase will be translated to Portuguese.")</p>
    <p>@transl8ru("This phrase will be translated to Russian.")</p>
    <p>@transl8zhcn("This phrase will be translated to Chinese Simplefied.")</p>
    <p>@transl8zhtw("This phrase will be translated to Chinese Traditional.")</p>
    <p>@transl8af("This phrase will be translated to Afrikaans.")</p>
    <p>@transl8ar("This phrase will be translated to Arabic.")</p>
    ```
- **Improved Documentation:** Enriched the documentation for easier integration and usage.
- **Enhanced Testing:** Updated testing to ensure compatibility and proper functionality. All tests succeeded.
