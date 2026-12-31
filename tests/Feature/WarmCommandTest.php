<?php

namespace Wazza\DomTranslate\Tests\Feature;

use Exception;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Contracts\CloudTranslateBatchInterface;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\TranslateController;
use Wazza\DomTranslate\Exceptions\CloudTranslateException;
use Wazza\DomTranslate\Helpers\PhraseHelper;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Support\ApiPause;
use Wazza\DomTranslate\Tests\TestCase;
use Wazza\DomTranslate\Translation;

class WarmCommandTest extends TestCase
{
    private object $cloud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cloud = new class implements CloudTranslateBatchInterface {
            /** @var array<int, array{int, string, string}> */
            public array $calls = [];
            public ?string $reject = null;
            public ?Exception $error = null;
            public int $failFrom = 1;

            public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
            {
                return $this->cloudTranslateBatch([$phrase], $langdest, $langsrc)[0];
            }

            public function cloudTranslateBatch(array $phrases, ?string $langdest = null, ?string $langsrc = null): array
            {
                $this->calls[] = [count($phrases), $langdest, $langsrc];
                if ($this->error && count($this->calls) >= $this->failFrom) {
                    throw $this->error;
                }
                if ($this->reject !== null && in_array($this->reject, $phrases, true)) {
                    throw new CloudTranslateException('Bad phrase', 400);
                }
                return array_map(fn ($phrase) => "[{$langdest}] {$phrase}", $phrases);
            }
        };
        $this->app->instance(CloudTranslateInterface::class, $this->cloud);
    }

    private function phrase(?string $value, string $language = 'en'): Phrase
    {
        return Phrase::unguarded(fn () => Phrase::create([
            'value' => $value,
            'hash' => PhraseHelper::hash((string) $value),
            'language_id' => Language::where('code', $language)->value('id'),
        ]));
    }

    private function phrases(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->phrase("Phrase {$i}");
        }
    }

    #[Test]
    public function missing_translations_are_filled_in_with_few_api_calls(): void
    {
        $this->phrases(250);

        $this->artisan('dom-translate:warm', ['languages' => ['fr', 'SV', 'sv']])
            ->expectsOutput('fr: 250 phrase(s) translated with 3 API call(s).')
            ->expectsOutput('sv: 250 phrase(s) translated with 3 API call(s).')
            ->assertSuccessful();

        $this->assertCount(6, $this->cloud->calls);
        $this->assertSame(500, Translation::count());

        // page views use them
        $this->assertSame('[sv] Phrase 137', app(TranslateController::class)->translate('Phrase 137', 'sv', 'en'));
        $this->assertCount(6, $this->cloud->calls);

        // nothing left to do
        $this->artisan('dom-translate:warm', ['languages' => ['fr', 'sv']])->assertSuccessful();
        $this->assertCount(6, $this->cloud->calls);
    }

    #[Test]
    public function long_phrases_are_spread_over_more_calls(): void
    {
        foreach (['a', 'b', 'c'] as $letter) {
            $this->phrase(str_repeat($letter, 2000));
        }
        $this->phrase(str_repeat('d', 6000));

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();
        $this->assertSame([2, 1, 1], array_column($this->cloud->calls, 0));
    }

    #[Test]
    public function existing_and_corrected_translations_are_kept(): void
    {
        $languageId = Language::where('code', 'fr')->value('id');
        Translation::storeAutomatic($this->phrase('Stored')->id, $languageId, 'Automatic');
        $corrected = Translation::storeAutomatic($this->phrase('Corrected')->id, $languageId, 'Wrong');
        $corrected->value = 'Correction';
        $corrected->edited_at = now();
        $corrected->save();
        $empty = Translation::storeAutomatic($this->phrase('No value')->id, $languageId, 'x');
        Translation::whereKey($empty->id)->update(['value' => null]);

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();

        $this->assertSame([[1, 'fr', 'en']], $this->cloud->calls);
        $this->assertSame(['Automatic', 'Correction', '[fr] No value'], Translation::orderBy('id')->pluck('value')->all());

        // also if it was corrected while the API call was made
        $this->assertSame('Correction', Translation::storeAutomatic($corrected->phrase_id, $languageId, 'Late')->value);
    }

    #[Test]
    public function phrases_are_translated_from_their_own_language(): void
    {
        $this->phrase('Hello');
        $this->phrase('Hallo', 'af');
        $this->phrase('Bonjour', 'fr');
        $this->phrase(null);
        $this->phrase(' ');

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();
        $this->assertSame([[1, 'fr', 'en'], [1, 'fr', 'af']], $this->cloud->calls);
    }

    #[Test]
    public function a_phrase_that_the_api_rejects_does_not_block_the_others(): void
    {
        $this->phrases(100);
        $this->cloud->reject = 'Phrase 1';

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])
            ->expectsOutputToContain('skipped: Bad phrase')
            ->assertFailed();

        $this->assertSame(99, Translation::count());
        $this->assertLessThan(20, count($this->cloud->calls));
    }

    #[Test]
    public function the_command_stops_when_the_api_refuses_and_continues_later(): void
    {
        $this->phrases(250);
        $this->cloud->error = new CloudTranslateException('Too many requests', 429);
        $this->cloud->failFrom = 2;

        $this->artisan('dom-translate:warm', ['languages' => ['fr', 'sv']])
            ->expectsOutput('Stopped: Too many requests')
            ->assertFailed();
        $this->assertCount(2, $this->cloud->calls);
        $this->assertSame(100, Translation::count());

        $this->cloud->error = null;
        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();
        $this->assertSame(250, Translation::count());
        $this->assertCount(4, $this->cloud->calls);
    }

    #[Test]
    public function the_command_gives_up_when_every_call_is_rejected(): void
    {
        $this->phrases(100);
        $this->cloud->error = new CloudTranslateException('API key not valid', 400);

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertFailed();
        $this->assertCount(10, $this->cloud->calls);
    }

    #[Test]
    public function a_successful_run_ends_the_pause_of_the_page_views(): void
    {
        (new ApiPause())->start(new CloudTranslateException('Refused', 403));
        $this->assertTrue((new ApiPause())->isActive());
        $this->phrases(1);

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();
        $this->assertFalse((new ApiPause())->isActive());
    }

    #[Test]
    public function invalid_use_makes_no_api_calls(): void
    {
        $this->phrases(1);

        $this->artisan('dom-translate:warm', ['languages' => ['fr', 'xx']])
            ->expectsOutputToContain('xx')
            ->assertFailed();

        config(['dom_translate.use_database' => false]);
        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertFailed();

        $this->assertSame([], $this->cloud->calls);
    }

    #[Test]
    public function custom_providers_without_batches_still_work(): void
    {
        $cloud = new class implements CloudTranslateInterface {
            public int $calls = 0;

            public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
            {
                $this->calls++;
                return "[{$langdest}] {$phrase}";
            }
        };
        $this->app->instance(CloudTranslateInterface::class, $cloud);
        $this->phrases(3);

        $this->artisan('dom-translate:warm', ['languages' => ['fr']])->assertSuccessful();
        $this->assertSame(3, $cloud->calls);
        $this->assertSame('[fr] Phrase 3', Translation::orderByDesc('id')->value('value'));
    }
}
