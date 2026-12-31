<?php

namespace Wazza\DomTranslate\Controllers;

use Illuminate\Support\Facades\App;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Helpers\PhraseHelper;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Support\ApiPause;
use Wazza\DomTranslate\Support\SessionCache;
use Wazza\DomTranslate\Translation;
use Exception;

class TranslateController extends BaseController
{
    /** Seconds spent on API calls during this request. */
    private float $apiSeconds = 0;

    private bool $apiLimitLogged = false;

    private ApiPause $apiPause;

    /**
     * Translations already resolved during this request, keyed by hash and language codes.
     * The controller is registered as a scoped binding, so this never outlives a request or queued job.
     *
     * @var array<string, string>
     */
    private array $resolved = [];

    /**
     * Language ids already looked up during this request (null = unknown language).
     *
     * @var array<string, int|null>
     */
    private array $languageIds = [];

    private SessionCache $session;

    public function __construct()
    {
        $this->session = new SessionCache();
        $this->apiPause = new ApiPause();
    }

    /**
     * Translate from a single string that holds all the arguments.
     * The Blade directives call translate() directly; this remains for callers that have the raw argument string.
     *
     * @param string|null $string String containing - "phrase to translate","fr","en" (or single quotes)
     * @return string
     */
    public function phrase(?string $string = null): string
    {
        $arguments = array_map(
            fn ($argument) => PhraseHelper::sanitise($argument),
            PhraseHelper::splitTranslateArgs((string) $string)
        );

        return $this->translate($arguments[0] ?? null, $arguments[1] ?? null, $arguments[2] ?? null);
    }

    /**
     * Primary translation method.
     * Lookup order: current request, session (if enabled), database (if enabled), cloud API.
     *
     * @param string|null $srcPhrase The phrase to be translated
     * @param string|null $destCode The destination language code - i.e. fr (defaults would be retrieved from the config file)
     * @param string|null $srcCode The source language code - i.e. en (defaults would be retrieved from the config file)
     * @return string The translation, or the source phrase if it could not be translated
     */
    public function translate(?string $srcPhrase = null, ?string $destCode = null, ?string $srcCode = null): string
    {
        $srcPhrase = PhraseHelper::sanitise($srcPhrase);
        $destCode = PhraseHelper::prepDestLanguage($destCode);
        $srcCode = PhraseHelper::prepSrcLanguage($srcCode);

        // nothing to translate
        if (trim($srcPhrase) === '' || $srcCode === $destCode) {
            return $srcPhrase;
        }

        $srcHash = PhraseHelper::hash($srcPhrase);
        $key = $srcHash . $srcCode . $destCode;

        // (1) already resolved during this request
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        LogController::log('notice', 2, "Translation request: {$srcCode} to {$destCode}.");
        LogController::log('notice', 3, "Phrase (hash: {$srcHash}): {$srcPhrase}");

        try {
            $useSession = $this->enabled('use_session', false);
            $useDatabase = $this->enabled('use_database', true);

            // (2) session
            if ($useSession && ($cached = $this->session->get($key)) !== null) {
                LogController::log('notice', 2, 'Translation located in Session.');
                return $this->resolved[$key] = $cached;
            }

            // (3) database
            $translated = $useDatabase ? $this->findStoredTranslation($srcHash, $srcCode, $destCode) : null;

            if ($translated !== null) {
                LogController::log('notice', 2, 'Translation located in DB.');
            } else {
                // (4) cloud API. Both languages must be known when the DB is used: the result could
                // otherwise not be stored, and the same phrase would be billed again on every render.
                if ($useDatabase) {
                    $srcId = $this->languageId($srcCode);
                    $destId = $this->languageId($destCode);
                }

                if ($this->apiPause->isActive() || $this->apiTimeIsUp()) {
                    return $srcPhrase;
                }

                LogController::log('notice', 1, 'Translation not stored yet. Calling the API provider - ' . config('dom_translate.api.provider'));
                $start = microtime(true);
                try {
                    $translated = App::make(CloudTranslateInterface::class)->cloudTranslate($srcPhrase, $destCode, $srcCode);
                } catch (Exception $e) {
                    if (ApiPause::isNeededFor($e)) {
                        $this->apiPause->start($e);
                    }
                    throw $e;
                } finally {
                    $this->apiSeconds += microtime(true) - $start;
                }

                if ($useDatabase) {
                    $translated = $this->storeTranslation($srcHash, $srcPhrase, $srcId, $destId, $translated);
                }
            }

            if ($useSession) {
                $this->session->put($key, $translated);
            }

            return $this->resolved[$key] = $translated;
        } catch (Exception $e) {
            // something went wrong, return the source and log the error
            LogController::log('error', 1, 'Exception Error: ' . $e->getMessage());
            return $srcPhrase;
        }
    }

    /**
     * Read a boolean config flag. Accepts the usual .env notations (true, 1, on, yes).
     */
    private function enabled(string $flag, bool $default): bool
    {
        return filter_var(config('dom_translate.' . $flag, $default), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Whether this request has spent its time on API calls (`dom_translate.api_time_limit`).
     * The remaining phrases are translated by later requests.
     */
    private function apiTimeIsUp(): bool
    {
        $limit = (float) config('dom_translate.api_time_limit', 0);

        if ($limit <= 0 || $this->apiSeconds < $limit) {
            return false;
        }

        if (!$this->apiLimitLogged) {
            $this->apiLimitLogged = true;
            LogController::log('notice', 1, "API time limit ({$limit}s) reached. The remaining new phrases are translated by later requests.");
        }

        return true;
    }

    /**
     * Find a stored translation with a single query, driven by the indexed phrase hash.
     */
    private function findStoredTranslation(string $hash, string $srcCode, string $destCode): ?string
    {
        return Translation::query()
            ->join('domt_phrases', 'domt_phrases.id', '=', 'domt_translations.phrase_id')
            ->join('domt_languages as src_language', 'src_language.id', '=', 'domt_phrases.language_id')
            ->join('domt_languages as dest_language', 'dest_language.id', '=', 'domt_translations.language_id')
            ->where('domt_phrases.hash', $hash)
            ->whereIn('src_language.code', PhraseHelper::languageCodeVariants($srcCode))
            ->whereIn('dest_language.code', PhraseHelper::languageCodeVariants($destCode))
            ->whereNotNull('domt_translations.value')
            ->orderBy('domt_translations.id')
            ->value('domt_translations.value');
    }

    /**
     * Get the id of a language.
     *
     * @throws Exception if the language is not in the domt_languages table
     */
    private function languageId(string $code): int
    {
        if (!array_key_exists($code, $this->languageIds)) {
            $this->languageIds[$code] = Language::findByCode($code)?->id;
        }

        return $this->languageIds[$code]
            ?? throw new Exception("Language (code: {$code}) does not exist in the domt_languages table.");
    }

    /**
     * Store a new translation, together with its phrase if that does not exist yet.
     *
     * @return string the stored translation
     */
    private function storeTranslation(string $hash, string $srcPhrase, int $srcId, int $destId, string $translated): string
    {
        $phrase = Phrase::unguarded(fn () => Phrase::firstOrCreate(
            ['hash' => $hash, 'language_id' => $srcId],
            ['value' => $srcPhrase]
        ));
        $translation = Translation::storeAutomatic($phrase->id, $destId, $translated);

        LogController::log('notice', 1, "Translation (ID: {$translation->id}) stored for phrase (ID: {$phrase->id}).");

        return $translation->value;
    }
}
