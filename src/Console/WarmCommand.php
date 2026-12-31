<?php

namespace Wazza\DomTranslate\Console;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Wazza\DomTranslate\Contracts\CloudTranslateBatchInterface;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Helpers\PhraseHelper;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Support\ApiPause;
use Wazza\DomTranslate\Translation;

class WarmCommand extends Command
{
    /** Limits of one API call. Both are well within what Google and Azure accept. */
    private const BATCH_PHRASES = 100;
    private const BATCH_CHARACTERS = 5000;

    /** Give up after this many failed calls in a row. More than it takes to single out one phrase of a batch. */
    private const MAX_FAILURES = 10;

    protected $signature = 'dom-translate:warm
        {languages* : The language codes to translate to, i.e. fr sv}';

    protected $description = 'Translate all stored phrases that have no translation yet in the given languages';

    private int $calls = 0;

    private int $translated = 0;

    private int $skipped = 0;

    private int $failuresInARow = 0;

    public function handle(CloudTranslateInterface $cloud, ApiPause $pause): int
    {
        if (!filter_var(config('dom_translate.use_database', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->error('This command requires DOM_TRANSLATE_USE_DATABASE=true.');
            return self::FAILURE;
        }

        // check all languages before the first (paid) API call
        $languages = [];
        foreach ($this->argument('languages') as $argument) {
            $code = PhraseHelper::normaliseLanguageCode($argument);
            $languages[$code] = Language::findByCode($code);

            if ($languages[$code] === null) {
                $this->error("Language (code: {$code}) does not exist in the domt_languages table.");
                return self::FAILURE;
            }
        }

        $complete = true;

        foreach ($languages as $code => $language) {
            $this->calls = $this->translated = $this->skipped = $this->failuresInARow = 0;
            $error = null;

            try {
                $this->warm($cloud, $pause, $language, $code);
            } catch (Exception $e) {
                $error = $e;
            }

            $this->line("{$code}: {$this->translated} phrase(s) translated with {$this->calls} API call(s)"
                . ($this->skipped > 0 ? ", {$this->skipped} skipped." : '.'));

            if ($error !== null) {
                LogController::log('error', 1, 'Exception Error: ' . $error->getMessage());
                $this->error('Stopped: ' . $error->getMessage());
                $this->line('Run the command again to translate the remaining phrases.');
                return self::FAILURE;
            }

            $complete = $complete && $this->skipped === 0;
        }

        return $complete ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @throws Exception if there is no point in continuing
     */
    private function warm(CloudTranslateInterface $cloud, ApiPause $pause, Language $language, string $code): void
    {
        Phrase::query()
            ->with('language')
            ->whereNotNull('value')
            ->where('language_id', '!=', $language->id)
            ->whereDoesntHave('translations', fn ($query) => $query
                ->where('language_id', $language->id)
                ->whereNotNull('value'))
            ->chunkById(500, function (Collection $phrases) use ($cloud, $pause, $language, $code) {
                $phrases = $phrases->filter(fn (Phrase $phrase) => trim($phrase->value) !== '');

                foreach ($phrases->groupBy('language_id') as $group) {
                    $source = PhraseHelper::normaliseLanguageCode($group->first()->language->code);
                    $values = $group->pluck('value', 'id')->all();

                    foreach ($this->batches($values, $cloud instanceof CloudTranslateBatchInterface) as $batch) {
                        $this->translateBatch($cloud, $pause, $batch, $language, $code, $source);
                    }
                }
            });
    }

    /**
     * @param array<int, string> $values Phrases by id
     * @return array<int, array<int, string>>
     */
    private function batches(array $values, bool $supported): array
    {
        $limit = $supported ? self::BATCH_PHRASES : 1;
        $batches = [];
        $batch = [];
        $characters = 0;

        foreach ($values as $id => $value) {
            $length = mb_strlen($value);

            if ($batch !== [] && (count($batch) >= $limit || $characters + $length > self::BATCH_CHARACTERS)) {
                $batches[] = $batch;
                $batch = [];
                $characters = 0;
            }

            $batch[$id] = $value;
            $characters += $length;
        }

        return $batch === [] ? $batches : [...$batches, $batch];
    }

    /**
     * Translate and store a batch. If it fails, it is split until the phrase that causes this is found.
     *
     * @param array<int, string> $batch Phrases by id
     * @throws Exception if there is no point in continuing
     */
    private function translateBatch(
        CloudTranslateInterface $cloud,
        ApiPause $pause,
        array $batch,
        Language $language,
        string $code,
        string $source
    ): void {
        try {
            $this->calls++;
            $translations = $cloud instanceof CloudTranslateBatchInterface
                ? $cloud->cloudTranslateBatch($batch, $code, $source)
                : array_map(fn (string $value) => $cloud->cloudTranslate($value, $code, $source), $batch);
        } catch (Exception $e) {
            if (ApiPause::isNeededFor($e) || ++$this->failuresInARow >= self::MAX_FAILURES) {
                throw $e;
            }

            if (count($batch) === 1) {
                $this->skipped++;
                $this->warn('Phrase (ID: ' . array_key_first($batch) . ') skipped: ' . $e->getMessage());
                return;
            }

            foreach (array_chunk($batch, (int) ceil(count($batch) / 2), true) as $half) {
                $this->translateBatch($cloud, $pause, $half, $language, $code, $source);
            }
            return;
        }

        $this->failuresInARow = 0;

        // the API works, so let the page views use it again as well
        if ($this->translated === 0) {
            $pause->clear();
        }

        foreach ($translations as $phraseId => $value) {
            Translation::storeAutomatic($phraseId, $language->id, $value);
            $this->translated++;
        }
    }
}
