# AGENTS.md

- Environment: Windows 11 native PHP, Composer, Node/npm, and EnvKit services (MySQL, Redis, Mailpit) on `127.0.0.1` (NO Docker/Sail).
- Stack: Laravel 13, MySQL, Redis (`predis/predis`), Livewire 4, Bootstrap 5 (Sass + Bootstrap Icons via Vite), Laravel Fortify, Laravel Reverb, Pest, Pint.
- UI rules: Strictly Bootstrap 5. Do NOT install Tailwind CSS, Flux UI, or a duplicate Alpine.js (Livewire 4 bundles Alpine).
- Commands: Run commands directly (`php artisan test`, `php vendor/bin/pint`, `npm run build`). Do not use `./vendor/bin/sail`.
- Architecture: Persist to MySQL first, then broadcast queued events over Reverb private channels. Authorize every channel in `routes/channels.php`.
- Output: Keep responses brief. Verify with `php artisan test` and `php vendor/bin/pint` before finishing.
