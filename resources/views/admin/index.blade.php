@extends('dom-translate::admin.layout')
@use('Wazza\DomTranslate\Support\TranslationText')

@section('content')
@php($query = $filters + ($translations->currentPage() > 1 ? ['page' => $translations->currentPage()] : []))
<main>
    <header>
        <h1>Translations</h1>
        @if ($canLogout)
            <form method="post" action="{{ route('dom-translate.admin.logout') }}">
                @csrf
                <button>Log out</button>
            </form>
        @endif
    </header>

    <form method="get" action="{{ route('dom-translate.admin.index') }}" class="card filters">
        <div>
            <label for="q">Phrase or translation</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="200">
        </div>
        <div>
            <label for="language">Language</label>
            <select id="language" name="language">
                <option value="">All languages</option>
                @foreach ($languages as $language)
                    <option value="{{ $language->code }}" @selected(($filters['language'] ?? null) === $language->code)>{{ $language->name }}</option>
                @endforeach
            </select>
        </div>
        <label class="check"><input type="checkbox" name="edited" value="1" @checked(isset($filters['edited']))> Corrected only</label>
        <button class="primary">Search</button>
    </form>

    @if (session('dom_translate_status'))
        <p class="status" role="status">{{ session('dom_translate_status') }}</p>
    @endif

    @if (!filter_var(config('dom_translate.use_database', true), FILTER_VALIDATE_BOOLEAN))
        <p class="error" role="alert">The site does not use stored translations (DOM_TRANSLATE_USE_DATABASE is off), so corrections have no effect.</p>
    @endif

    @forelse ($translations as $translation)
        @php($bag = $errors->getBag('translation' . $translation->id))
        <article class="card">
            <p class="muted">{{ $translation->phrase->language?->name }} to {{ $translation->language?->name }}</p>
            <p class="phrase">{{ $translation->phrase->value }}</p>
            <form method="post" action="{{ route('dom-translate.admin.update', ['id' => $translation->id] + $query) }}">
                @csrf
                <label for="value{{ $translation->id }}">Translation</label>
                <textarea id="value{{ $translation->id }}" name="value" rows="3" maxlength="20000" lang="{{ $translation->language?->code }}" dir="auto" required>{{ $bag->any() ? old('value') : TranslationText::toEditor($translation->value) }}</textarea>
                @foreach ($bag->all() as $error)
                    <p class="error" role="alert">{{ $error }}</p>
                @endforeach
                <div class="actions">
                    <button class="primary">Save</button>
                    @if ($translation->edited_at)
                        <button form="restore{{ $translation->id }}">Restore automatic translation</button>
                        <span class="muted">Corrected by {{ $translation->edited_by }} on {{ $translation->edited_at->format('Y-m-d H:i') }}</span>
                    @endif
                </div>
            </form>
            @if ($translation->edited_at)
                <p class="muted">Automatic translation: {{ TranslationText::toEditor($translation->original_value) }}</p>
                <form id="restore{{ $translation->id }}" method="post" action="{{ route('dom-translate.admin.restore', ['id' => $translation->id] + $query) }}">@csrf</form>
            @endif
        </article>
    @empty
        <p>No translations found.</p>
    @endforelse

    @if ($translations->hasPages())
        <nav aria-label="Pages">
            <span>@if ($translations->previousPageUrl())<a href="{{ $translations->previousPageUrl() }}">Previous</a>@endif</span>
            <span class="muted">Page {{ $translations->currentPage() }} of {{ $translations->lastPage() }}</span>
            <span>@if ($translations->nextPageUrl())<a href="{{ $translations->nextPageUrl() }}">Next</a>@endif</span>
        </nav>
    @endif
</main>
@endsection
