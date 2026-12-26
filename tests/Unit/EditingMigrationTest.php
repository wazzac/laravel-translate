<?php

namespace Wazza\DomTranslate\Tests\Unit;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Tests\TestCase;

class EditingMigrationTest extends TestCase
{
    #[Test]
    public function duplicates_are_merged_and_the_visible_translation_is_kept(): void
    {
        $migration = require __DIR__ . '/../../database/migrations/2026_12_26_100000_prepare_translations_for_editing.php';
        $migration->down();
        $this->assertFalse(Schema::hasColumn('domt_translations', 'edited_at'));

        DB::table('domt_phrases')->insert([
            ['id' => 1, 'language_id' => 1, 'hash' => 'a', 'value' => 'A'],
            ['id' => 2, 'language_id' => 1, 'hash' => 'a', 'value' => 'A'],
            ['id' => 3, 'language_id' => 2, 'hash' => 'a', 'value' => 'A in another language'],
            ['id' => 4, 'language_id' => 1, 'hash' => 'b', 'value' => 'B'],
        ]);
        DB::table('domt_translations')->insert([
            ['id' => 1, 'phrase_id' => 2, 'language_id' => 5, 'value' => null],
            ['id' => 2, 'phrase_id' => 2, 'language_id' => 5, 'value' => 'shown'],
            ['id' => 3, 'phrase_id' => 1, 'language_id' => 5, 'value' => 'hidden'],
            ['id' => 4, 'phrase_id' => 2, 'language_id' => 6, 'value' => 'only on the duplicate'],
            ['id' => 5, 'phrase_id' => 3, 'language_id' => 5, 'value' => 'untouched'],
            ['id' => 6, 'phrase_id' => 4, 'language_id' => 5, 'value' => 'untouched'],
        ]);

        $migration->up();
        $migration->up(); // can be repeated

        $this->assertSame([1, 3, 4], DB::table('domt_phrases')->orderBy('id')->pluck('id')->all());
        $this->assertSame(
            [2 => 1, 4 => 1, 5 => 3, 6 => 4],
            DB::table('domt_translations')->orderBy('id')->pluck('phrase_id', 'id')->all()
        );

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('domt_phrases')->insert(['language_id' => 1, 'hash' => 'a', 'value' => 'A']);
    }
}
