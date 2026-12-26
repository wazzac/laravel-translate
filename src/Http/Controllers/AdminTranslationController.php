<?php

namespace Wazza\DomTranslate\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Support\AdminAccess;
use Wazza\DomTranslate\Support\SessionCache;
use Wazza\DomTranslate\Support\TranslationText;
use Wazza\DomTranslate\Translation;

/**
 * The translation editor: search for stored translations and correct them.
 */
class AdminTranslationController extends Controller
{
    private const PER_PAGE = 20;

    /** Size of a TEXT column in MySQL */
    private const MAX_BYTES = 65535;

    public function index(Request $request, AdminAccess $access): View
    {
        $filters = $this->filters($request);

        $translations = Translation::query()
            ->with(['phrase.language', 'language'])
            ->whereHas('phrase')
            ->whereNotNull('value')
            ->when($filters['language'] ?? null, fn (Builder $query, string $code) => $query
                ->whereHas('language', fn (Builder $language) => $language->where('code', $code)))
            ->when($filters['edited'] ?? null, fn (Builder $query) => $query->whereNotNull('edited_at'))
            ->when($filters['q'] ?? null, fn (Builder $query, string $search) => $query
                ->where(fn (Builder $either) => $either
                    ->where(fn (Builder $value) => $this->whereContains($value, $search))
                    ->orWhereHas('phrase', fn (Builder $phrase) => $phrase
                        ->where(fn (Builder $value) => $this->whereContains($value, $search)))))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->appends($filters);

        return view('dom-translate::admin.index', [
            'translations' => $translations,
            'languages' => Language::whereHas('translations')->orderBy('name')->get(),
            'filters' => $filters,
            'canLogout' => $access->mode() === AdminAccess::MODE_PASSWORD,
        ]);
    }

    public function update(Request $request, AdminAccess $access, int $id): RedirectResponse
    {
        // errors are shown at the translation they belong to
        $errorBag = 'translation' . $id;
        $request->validateWithBag($errorBag, ['value' => ['required', 'string', 'max:20000']]);

        $value = TranslationText::toStored($request->input('value'));

        if (strlen($value) > self::MAX_BYTES) {
            return $this->reject($request, $errorBag, 'The translation is too long.');
        }

        return DB::transaction(function () use ($request, $access, $id, $errorBag, $value) {
            $translation = Translation::with('phrase')->lockForUpdate()->findOrFail($id);
            $automatic = $translation->edited_at ? $translation->original_value : $translation->value;

            // Translations are printed unescaped, so an editor must not be able to add any HTML.
            if (!TranslationText::hasSameTags($value, (string) $translation->phrase?->value)
                && !TranslationText::hasSameTags($value, (string) $automatic)) {
                return $this->reject($request, $errorBag, 'The HTML tags must be the same as in the original phrase.');
            }

            if (TranslationText::toEditor($value) === TranslationText::toEditor($translation->value)) {
                return $this->backToList($request, 'Nothing was changed.');
            }

            $translation->original_value = $automatic;
            $translation->value = $value;
            $translation->edited_by = $access->editor();
            $translation->edited_at = now();
            $translation->save();
            $this->changed($translation, $access);

            return $this->backToList($request, 'The translation was saved.');
        });
    }

    /**
     * Bring back the automatic translation.
     */
    public function restore(Request $request, AdminAccess $access, int $id): RedirectResponse
    {
        return DB::transaction(function () use ($request, $access, $id) {
            $translation = Translation::lockForUpdate()->findOrFail($id);

            if ($translation->edited_at === null) {
                return $this->backToList($request, 'Nothing was changed.');
            }

            $translation->value = $translation->original_value;
            $translation->original_value = null;
            $translation->edited_by = null;
            $translation->edited_at = null;
            $translation->save();
            $this->changed($translation, $access);

            return $this->backToList($request, 'The automatic translation was restored.');
        });
    }

    private function changed(Translation $translation, AdminAccess $access): void
    {
        // only once the change is visible to other requests
        DB::afterCommit(fn () => SessionCache::invalidate());
        LogController::log('info', 1, "Translation (ID: {$translation->id}) changed by " . $access->editor());
    }

    /**
     * Search the `value` column, for the text as typed as well as for its stored (encoded) form.
     */
    private function whereContains(Builder $query, string $search): void
    {
        $column = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn('value'));
        $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        foreach (array_unique([$search, TranslationText::encode($search)]) as $text) {
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text) . '%';
            $query->orWhereRaw("{$column} {$operator} ? escape '!'", [$pattern]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        $filters = [];

        foreach (['q', 'language', 'edited'] as $name) {
            $value = $request->query($name);
            if (is_string($value) && trim($value) !== '') {
                $filters[$name] = mb_substr(trim($value), 0, 200);
            }
        }

        return $filters;
    }

    private function backToList(Request $request, ?string $status = null): RedirectResponse
    {
        $page = max(1, (int) $request->query('page', 1));

        return redirect()
            ->route('dom-translate.admin.index', $this->filters($request) + ($page > 1 ? ['page' => $page] : []))
            ->with('dom_translate_status', $status);
    }

    private function reject(Request $request, string $errorBag, string $message): RedirectResponse
    {
        return $this->backToList($request)->withInput($request->only('value'))->withErrors(['value' => $message], $errorBag);
    }
}
