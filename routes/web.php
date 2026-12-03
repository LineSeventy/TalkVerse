<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect('/chat')
        : redirect('/login');
});

Route::view('/chat', 'chat')
    ->middleware('auth')
    ->name('chat');
