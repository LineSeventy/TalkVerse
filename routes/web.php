<?php

use App\Livewire\ChatWorkspace;
use App\Livewire\ProfileSettings;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect('/chat')
        : redirect('/login');
});

Route::livewire('/chat', ChatWorkspace::class)
    ->middleware('auth')
    ->name('chat');

Route::livewire('/settings/profile', ProfileSettings::class)
    ->middleware('auth')
    ->name('settings.profile');
