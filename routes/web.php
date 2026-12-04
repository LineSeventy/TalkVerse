<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Livewire\ChatWorkspace;
use App\Livewire\ProfileSettings;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect('/chat')
        : redirect('/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('auth.google.callback');
});

Route::livewire('/chat', ChatWorkspace::class)
    ->middleware('auth')
    ->name('chat');

Route::livewire('/settings/profile', ProfileSettings::class)
    ->middleware('auth')
    ->name('settings.profile');
