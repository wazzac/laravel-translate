<?php

namespace Wazza\DomTranslate\Tests\Unit;

use Wazza\DomTranslate\Tests\TestCase;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Translation;

class PhraseTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /** A phrase has one translation per language; ids start at 10 to stay clear of those used in the tests. */
    private function translationsInDifferentLanguages(int $count)
    {
        return Translation::factory()
            ->count($count)
            ->sequence(fn ($sequence) => ['language_id' => 10 + $sequence->index])
            ->create();
    }

    public function testAssociateTranslationToPhrase()
    {
        /**
         * @var Phrase $phrase
         */
        $phrase = Phrase::factory()->create();

        /**
         * @var Translation $translationOne
         */
        $translationOne = Translation::factory()->create(['language_id' => 2]);

        /**
         * @var Translation $translationTwo
         */
        $translationTwo = Translation::factory()->create(['language_id' => 3]);

        // when
        $phrase->addTranslation($translationOne);
        $phrase->addTranslation($translationTwo);

        // then
        $this->assertEquals(2, $phrase->translations()->count());
    }

    public function testAssociateMultipleTranslationsToPhrase()
    {
        // given
        $phrase = Phrase::factory()->create();
        $translationOne = Translation::factory()->create(['language_id' => 4]);
        $translationTwo = Translation::factory()->create(['language_id' => 5]);
        $translationMultiple = $this->translationsInDifferentLanguages(3);

        // when
        $phrase->addTranslation($translationOne);
        $phrase->addTranslation($translationTwo);
        $phrase->addTranslations($translationMultiple);

        // then
        $this->assertEquals(5, $phrase->translations()->count());
    }

    public function testDissociateTranslationFromPhrase()
    {
        // given
        $phrase = Phrase::factory()->create();
        $translationOne = Translation::factory()->create(['language_id' => 2]);
        $translationTwo = Translation::factory()->create(['language_id' => 3]);
        $translationThree = Translation::factory()->create(['language_id' => 4]);
        $translationMany = $this->translationsInDifferentLanguages(5);

        // when
        $phrase->addTranslation($translationOne);
        $phrase->addTranslation($translationTwo);
        $phrase->addTranslation($translationThree);
        $phrase->addTranslations($translationMany);

        $this->assertEquals(8, $phrase->translations()->count());

        // then
        $phrase->removeTranslation($translationTwo);
        $phrase->removeTranslations($translationMany);

        // then
        $this->assertEquals(2, $phrase->translations()->count());
    }

    public function testDissociateAllTranslationsFromPhrase()
    {
        // given
        $phrase = Phrase::factory()->create();
        $translations = $this->translationsInDifferentLanguages(5);

        // when
        $phrase->addTranslations($translations);

        // then
        $phrase->removeAllTranslations();

        // then
        $this->assertEquals(0, $phrase->translations()->count());
    }
}
