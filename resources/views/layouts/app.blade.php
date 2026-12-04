<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name', 'Talkverse') }}</title>

        <script>
            (() => {
                const stored = localStorage.getItem('theme');
                const preferred = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                document.documentElement.setAttribute('data-bs-theme', stored || preferred);
            })();
        </script>

        @vite(['resources/sass/app.scss', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="bg-body-tertiary min-vh-100 d-flex flex-column">
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark border-bottom">
            <div class="container">
                <a class="navbar-brand fw-semibold" href="{{ auth()->check() ? url('/chat') : url('/login') }}">
                    <i class="bi bi-chat-dots-fill me-2"></i>{{ config('app.name', 'Talkverse') }}
                </a>

                <div class="ms-auto d-flex align-items-center gap-3">
                    <button
                        type="button"
                        id="theme-toggle"
                        class="btn btn-outline-light btn-sm"
                        title="Toggle theme"
                        aria-label="Toggle theme"
                        onclick="
                            const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
                            document.documentElement.setAttribute('data-bs-theme', next);
                            localStorage.setItem('theme', next);
                            const icon = this.querySelector('i');
                            if (icon) { icon.className = next === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill'; }
                        "
                    >
                        <i class="bi bi-moon-stars-fill"></i>
                    </button>
                    <script>
                        (() => {
                            const btn = document.getElementById('theme-toggle');
                            const icon = btn?.querySelector('i');
                            const current = document.documentElement.getAttribute('data-bs-theme');
                            if (icon) {
                                icon.className = current === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
                            }
                        })();
                    </script>
                    @auth
                        <span class="navbar-text text-light">
                            {{ '@' . auth()->user()->username }}
                        </span>
                        <a href="{{ route('settings.profile') }}" class="btn btn-outline-light btn-sm">
                            <i class="bi bi-gear me-1"></i>Settings
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-outline-light btn-sm">
                                <i class="bi bi-box-arrow-right me-1"></i>Logout
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-outline-light btn-sm">Login</a>
                        <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Register</a>
                    @endauth
                </div>
            </div>
        </nav>

        <main class="container py-4 flex-grow-1">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
