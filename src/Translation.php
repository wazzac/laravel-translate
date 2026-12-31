<?php

namespace Wazza\DomTranslate;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wazza\DomTranslate\Database\Factories\TranslationFactory;

class Translation extends Model
{
    use HasFactory;

    public static function newFactory(): TranslationFactory
    {
        return TranslationFactory::new();
    }

    /**
     * The database table used by the model.
     * @var string
     */
    protected $table = 'domt_translations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'value'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'edited_at' => 'datetime',
    ];

    /**
     * Store an automatic translation, unless there already is one. Another request may have stored it
     * in the meantime, or somebody may have corrected it, so an existing translation is never overwritten.
     *
     * @return self the stored translation
     */
    public static function storeAutomatic(int $phraseId, int $languageId, string $value): self
    {
        $translation = static::unguarded(fn () => static::firstOrCreate(
            ['phrase_id' => $phraseId, 'language_id' => $languageId],
            ['value' => $value]
        ));

        if ($translation->value === null) {
            static::query()->whereKey($translation->id)->whereNull('value')->update(['value' => $value]);
            $translation->refresh();
        }

        return $translation;
    }

    /**
     * The Language for the given Translation.
     */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'language_id', 'id');
    }

    /**
     * The Phrase for the given Translation.
     */
    public function phrase(): BelongsTo
    {
        return $this->belongsTo(Phrase::class, 'phrase_id', 'id');
    }

    /**
     * Return a count of Translations.
     */
    public function countTranslations(): int
    {
        return $this->count();
    }
}
