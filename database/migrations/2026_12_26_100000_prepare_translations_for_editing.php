<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Every step can be repeated, should one of them fail.
     */
    public function up(): void
    {
        // Simultaneous requests could store the same phrase or translation more than once
        DB::transaction(function () {
            $this->mergeDuplicatePhrases();
            $this->removeDuplicateTranslations();
        });

        if (!Schema::hasIndex('domt_phrases', 'domt_phrases_hash_language_unique')) {
            Schema::table('domt_phrases', function (Blueprint $table) {
                $table->unique(['hash', 'language_id'], 'domt_phrases_hash_language_unique');
            });
        }

        if (!Schema::hasIndex('domt_translations', 'domt_translations_phrase_language_unique')) {
            Schema::table('domt_translations', function (Blueprint $table) {
                $table->unique(['phrase_id', 'language_id'], 'domt_translations_phrase_language_unique');
            });
        }

        if (!Schema::hasColumn('domt_translations', 'edited_at')) {
            Schema::table('domt_translations', function (Blueprint $table) {
                $table->text('original_value')->nullable()->comment('The automatic translation, if it was corrected');
                $table->string('edited_by', 191)->nullable()->comment('Who corrected the translation');
                $table->timestamp('edited_at')->nullable()->comment('When the translation was corrected');
            });
        }
    }

    /**
     * Reverse the migrations. Corrected translations are kept.
     */
    public function down(): void
    {
        // MySQL needs an index for the foreign key before the unique one can go
        if (!Schema::hasIndex('domt_translations', 'domt_translations_phrase_id_index')) {
            Schema::table('domt_translations', function (Blueprint $table) {
                $table->index('phrase_id', 'domt_translations_phrase_id_index');
            });
        }

        Schema::table('domt_translations', function (Blueprint $table) {
            $table->dropUnique('domt_translations_phrase_language_unique');
            $table->dropColumn(['original_value', 'edited_by', 'edited_at']);
        });

        Schema::table('domt_phrases', function (Blueprint $table) {
            $table->dropUnique('domt_phrases_hash_language_unique');
        });
    }

    /**
     * Keep the oldest record of each phrase, and move the translations of the others to it.
     */
    private function mergeDuplicatePhrases(): void
    {
        $duplicates = DB::table('domt_phrases')
            ->select('hash', 'language_id')
            ->whereNotNull('hash')
            ->whereNotNull('language_id')
            ->groupBy('hash', 'language_id')
            ->havingRaw('count(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $ids = DB::table('domt_phrases')
                ->where('hash', $duplicate->hash)
                ->where('language_id', $duplicate->language_id)
                ->orderBy('id')
                ->pluck('id');
            $keep = $ids->shift();

            foreach ($ids->chunk(500) as $chunk) {
                DB::table('domt_translations')->whereIn('phrase_id', $chunk)->update(['phrase_id' => $keep]);
                DB::table('domt_phrases')->whereIn('id', $chunk)->delete();
            }
        }
    }

    /**
     * Keep the translation that is shown on the site: the oldest one that has a value.
     */
    private function removeDuplicateTranslations(): void
    {
        $duplicates = DB::table('domt_translations')
            ->select('phrase_id', 'language_id')
            ->whereNotNull('phrase_id')
            ->whereNotNull('language_id')
            ->groupBy('phrase_id', 'language_id')
            ->havingRaw('count(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $rows = DB::table('domt_translations')
                ->where('phrase_id', $duplicate->phrase_id)
                ->where('language_id', $duplicate->language_id)
                ->orderBy('id')
                ->get(['id', 'value']);
            $keep = $rows->firstWhere('value', '!==', null) ?? $rows->first();

            foreach ($rows->pluck('id')->reject(fn ($id) => $id === $keep->id)->chunk(500) as $chunk) {
                DB::table('domt_translations')->whereIn('id', $chunk)->delete();
            }
        }
    }
};
