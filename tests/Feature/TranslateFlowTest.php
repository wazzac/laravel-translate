<?php

namespace Wazza\DomTranslate\Tests\Feature;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\TranslateController;
use Wazza\DomTranslate\Helpers\PhraseHelper;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Tests\TestCase;
use Wazza\DomTranslate\Translation;

/**
 * Covers the full translation flow with a fake cloud provider (no API key needed).
 */
class TranslateFlowTest extends TestCase
{
    private object $cloud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cloud = new class implements CloudTranslateInterface {
            public array $calls = [];
            public bool $fail = false;
            public bool $unreachable = false;

            public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
            {
                $this->calls[] = [$phrase, $langdest, $langsrc];
                if ($this->unreachable) {
                    throw new ConnectException('Timeout', new Request('POST', 'https://api.test'));
                }
                if ($this->fail) {
                    throw new \Exception('API down');
                }
                return "[{$langdest}] {$phrase}";
            }
        };
        $this->app->instance(CloudTranslateInterface::class, $this->cloud);
    }

    /** Simulates the start of a new request: per-request state is dropped. */
    private function newRequest(): void
    {
        $this->app->forgetScopedInstances();
        $this->app->forgetInstance(TranslateController::class);
    }

    private function translate(?string $phrase, ?string $dest = null, ?string $src = null): string
    {
        return app(TranslateController::class)->translate($phrase, $dest, $src);
    }

    /** @return array<string, array{string, string}> */
    public static function directives(): array
    {
        return [
            'default languages'       => ['@transl8("Hello")', '[af] Hello'],
            'explicit destination'    => ['@transl8("Hello", "de")', '[de] Hello'],
            'explicit dest and src'   => ['@transl8("Hallo", "en", "af")', '[en] Hallo'],
            'comma in phrase'         => ['@transl8("Hello, world")', '[af] Hello, world'],
            'comma and destination'   => ["@transl8('One, two, three', 'fr')", '[fr] One, two, three'],
            'language shortcut'       => ['@transl8nl("Hello, world")', '[nl] Hello, world'],
            'regional shortcut'       => ['@transl8zhcn("Hello")', '[zh-CN] Hello'],
            'arabic shortcut'         => ['@transl8ar("Hello")', '[ar] Hello'],
            'auto'                    => ['@transl8auto("Hello, world")', '[af] Hello, world'],
            'inner quotes at the end' => ["@transl8de('She said \"yes\"')", '[de] She said "yes"'],
        ];
    }

    #[Test]
    #[DataProvider('directives')]
    public function blade_directives_translate_and_are_cached_in_the_database(string $blade, string $expected): void
    {
        $this->assertSame($expected, trim(Blade::render($blade)));
        $this->newRequest();
        $this->assertSame($expected, trim(Blade::render($blade)));

        $this->assertCount(1, $this->cloud->calls, 'The second render must be served from the DB.');
        $this->assertSame(1, Translation::count());
    }

    #[Test]
    public function the_raw_argument_string_format_of_phrase_still_works(): void
    {
        $controller = app(TranslateController::class);

        $this->assertSame('[fr] Hello, you', $controller->phrase('"Hello, you","fr","en"'));
        $this->assertSame("[nl] Bye", $controller->phrase("'Bye','nl'"));
        $this->assertSame('', $controller->phrase(null));
    }

    #[Test]
    public function language_codes_are_matched_regardless_of_case(): void
    {
        $this->assertSame('[zh-CN] Hello', $this->translate('Hello', 'ZH-cn', 'EN'));
        $this->assertSame(1, Translation::count());
    }

    #[Test]
    public function the_api_is_not_called_when_no_translation_is_possible_or_needed(): void
    {
        $this->assertSame('Hello', $this->translate('Hello', 'en', 'en'));
        $this->assertSame('', $this->translate(''));
        $this->assertSame('', $this->translate(null));
        // unknown language: the result could never be stored, so every render would be billed
        $this->assertSame('Hello', $this->translate('Hello', 'xx', 'en'));

        $this->assertSame([], $this->cloud->calls);
        $this->assertSame(0, Phrase::count());
    }

    #[Test]
    public function an_api_failure_returns_the_source_and_is_retried_later(): void
    {
        $this->cloud->fail = true;
        $this->assertSame('Hello', $this->translate('Hello', 'de'));
        $this->assertSame(0, Translation::count());

        $this->cloud->fail = false;
        $this->assertSame('[de] Hello', $this->translate('Hello', 'de'));
        $this->assertSame(1, Phrase::count());
    }

    #[Test]
    public function an_unreachable_api_is_only_waited_for_once_per_request(): void
    {
        $this->translate('Stored', 'de');
        $this->newRequest();
        $this->cloud->calls = [];
        $this->cloud->unreachable = true;

        foreach (['One', 'Two', 'Three'] as $phrase) {
            $this->assertSame($phrase, $this->translate($phrase, 'de'));
        }
        $this->assertCount(1, $this->cloud->calls);
        $this->assertSame('[de] Stored', $this->translate('Stored', 'de'));

        $this->cloud->unreachable = false;
        $this->newRequest();
        $this->assertSame('[de] One', $this->translate('One', 'de'));
    }

    #[Test]
    public function a_stored_null_translation_does_not_crash(): void
    {
        $this->translate('Hello', 'de');
        Translation::query()->update(['value' => null]);
        $this->newRequest();

        $this->assertSame('[de] Hello', $this->translate('Hello', 'de'));
        $this->assertSame(1, Translation::count());
    }

    #[Test]
    public function existing_v2_5_rows_are_still_found(): void
    {
        // hash as written by v2.5.0 for this phrase with the default salt/algo
        $phrase = new Phrase();
        $phrase->language_id = Language::where('code', 'en')->value('id');
        $phrase->hash = hash_hmac('sha256', 'Existing phrase.', 'DzBQ2DxKhNaF');
        $phrase->value = 'Existing phrase.';
        $phrase->save();
        $translation = new Translation();
        $translation->language_id = Language::where('code', 'nl')->value('id');
        $translation->phrase_id = $phrase->id;
        $translation->value = 'Bestaande zin.';
        $translation->save();

        $this->assertSame('Bestaande zin.', $this->translate('Existing phrase.', 'nl'));
        $this->assertSame([], $this->cloud->calls);
    }

    #[Test]
    public function repeated_phrases_in_one_request_are_only_queried_once(): void
    {
        $this->translate('Hello', 'de');
        $this->newRequest();

        DB::enableQueryLog();
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame('[de] Hello', $this->translate('Hello', 'de'));
        }
        $this->assertCount(1, DB::getQueryLog());
    }

    #[Test]
    public function the_session_cache_is_used_when_enabled(): void
    {
        config(['dom_translate.use_session' => true]);
        $this->translate('Hello', 'de');
        $this->newRequest();

        DB::enableQueryLog();
        $this->assertSame('[de] Hello', $this->translate('Hello', 'de'));
        $this->assertCount(0, DB::getQueryLog());
        $this->assertCount(1, $this->cloud->calls);
    }

    #[Test]
    public function the_database_flag_accepts_the_usual_env_values(): void
    {
        config(['dom_translate.use_database' => '1']);
        $this->translate('Stored', 'de');
        $this->assertSame(1, Translation::count());

        config(['dom_translate.use_database' => 'off']);
        $this->assertSame('[de] Not stored', $this->translate('Not stored', 'de'));
        $this->assertSame(1, Translation::count());
    }

    #[Test]
    public function sanitise_only_removes_a_matching_pair_of_wrapping_quotes(): void
    {
        $this->assertSame('Hello', PhraseHelper::sanitise('"Hello"'));
        $this->assertSame('Hello', PhraseHelper::sanitise("'Hello'"));
        $this->assertSame('She said "yes"', PhraseHelper::sanitise('She said "yes"'));
        $this->assertSame("the users'", PhraseHelper::sanitise("the users'"));
        $this->assertSame('"', PhraseHelper::sanitise('"'));
        $this->assertSame('', PhraseHelper::sanitise(null));
    }
}
