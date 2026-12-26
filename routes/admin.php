<?php

use Illuminate\Support\Facades\Route;
use Wazza\DomTranslate\Http\Controllers\AdminLoginController;
use Wazza\DomTranslate\Http\Controllers\AdminTranslationController;
use Wazza\DomTranslate\Http\Middleware\AuthorizeAdmin;

/*
|--------------------------------------------------------------------------
| Dom Translate Admin Routes
|--------------------------------------------------------------------------
|
| The translation editor. Only loaded when `dom_translate.admin.enabled` is set.
| The `web` group is required, as it provides the session and CSRF protection.
|
*/

Route::group([
    'prefix' => trim((string) config('dom_translate.admin.path'), '/ ') ?: 'translations-admin',
    'as' => 'dom-translate.admin.',
    'middleware' => 'web',
], function () {
    Route::middleware(AuthorizeAdmin::class . ':login')->group(function () {
        Route::get('/login', [AdminLoginController::class, 'show'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'login'])->name('login.attempt');
        Route::post('/logout', [AdminLoginController::class, 'logout'])->name('logout');
    });

    Route::middleware(AuthorizeAdmin::class)->group(function () {
        Route::get('/', [AdminTranslationController::class, 'index'])->name('index');
        // at most 18 digits, as a longer number does not fit in an integer
        Route::post('/{id}', [AdminTranslationController::class, 'update'])->where('id', '[0-9]{1,18}')->name('update');
        Route::post('/{id}/restore', [AdminTranslationController::class, 'restore'])->where('id', '[0-9]{1,18}')->name('restore');
    });
});
