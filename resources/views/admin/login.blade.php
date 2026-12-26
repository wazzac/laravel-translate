@extends('dom-translate::admin.layout')

@section('content')
<main class="narrow">
    <h1>Translations</h1>
    <form method="post" action="{{ route('dom-translate.admin.login.attempt') }}" class="card">
        @csrf
        <div class="field">
            <label for="username">Username</label>
            <input id="username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="primary">Log in</button>
        @foreach ($errors->all() as $error)
            <p class="error" role="alert">{{ $error }}</p>
        @endforeach
    </form>
</main>
@endsection
