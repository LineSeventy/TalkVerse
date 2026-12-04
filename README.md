# Reverb Chat

[![CI](https://github.com/USERNAME/REPO/actions/workflows/ci.yml/badge.svg)](https://github.com/USERNAME/REPO/actions/workflows/ci.yml)

A real-time 1-on-1 messaging application built with **Laravel 13**, **Livewire 4**, **Laravel Reverb**, **Redis**, **MySQL**, and **Bootstrap 5**.

---

## Architecture Highlights

- **Real-Time WebSockets (Laravel Reverb)**:
  - **Private User Channels** (`private-user.{id}`): Instant delivery of new messages, chat request updates, and read receipts.
  - **Presence Channels** (`presence-online`): Real-time online/offline status indicators across active sessions.
  - **Client Whispers**: Zero-latency typing indicators on private conversation channels without hitting the database.
- **Canonical `pair_key` Request State Machine**:
  - Conversations use a deterministic `pair_key` (`min_id:max_id`) enforced at the MySQL level to prevent duplicate 1-on-1 threads.
  - Supports `pending`, `accepted`, and `declined` request states with authorization checks in `routes/channels.php` and Livewire actions.
- **Persist-First, Queued Broadcasts**:
  - Messages are persisted to MySQL first, then broadcast asynchronously via Redis queues (`ShouldBroadcast`) so HTTP/Livewire responses remain fast and reliable.
- **Rate Limiting & Security**:
  - Built-in rate limiting on message sending and chat requests, strict channel authorization in `routes/channels.php`, and authentication powered by Laravel Fortify.
- **Quality & Tooling**:
  - Automated **Pest** test suite, **Laravel Pint** code style checks, **Larastan** (PHPStan level 5) static analysis, and **GitHub Actions** CI.

---

## Local Setup (Windows / EnvKit)

Prerequisites: PHP 8.3+, Composer, Node.js 22+, MySQL, and Redis running locally on `127.0.0.1`.

1. **Clone & install dependencies**
   ```bash
   git clone https://github.com/USERNAME/REPO.git
   cd reverb-chat
   composer install
   npm install
   ```

2. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Ensure MySQL (`DB_DATABASE=reverb_chat`) and Redis (`REDIS_HOST=127.0.0.1`) are running, and set `REVERB_APP_ID`, `REVERB_APP_KEY`, and `REVERB_APP_SECRET` in `.env`.

3. **Migrate & build assets**
   ```bash
   php artisan migrate
   npm run build
   ```

4. **Run the application** (in separate terminals, or via `composer dev`):
   ```bash
   php artisan serve
   php artisan reverb:start
   php artisan queue:work redis
   ```

5. **Run verification checks**
   ```bash
   php vendor/bin/pint --test
   php vendor/bin/phpstan analyse --no-progress --memory-limit=512M
   php artisan test
   ```

---

## Production Deployment (Ubuntu 24.04 + Nginx + Supervisor)

Ready-to-use templates are provided in [`deploy/`](deploy/):

- [`deploy/nginx.conf`](deploy/nginx.conf) — HTTP-to-HTTPS redirect (port 80) + HTTPS server block (port 443) with PHP-FPM routing and WebSocket proxy (`/app` & `/apps`) to `127.0.0.1:8080`.
- [`deploy/supervisor-reverb.conf`](deploy/supervisor-reverb.conf) — Keeps `artisan reverb:start` running with `minfds=10000` and `user=www-data`.
- [`deploy/supervisor-worker.conf`](deploy/supervisor-worker.conf) — Keeps `artisan queue:work redis` running with `user=www-data` and `stopwaitsecs=3600`.
- [`deploy/deploy.sh`](deploy/deploy.sh) — Safe deployment script (`git pull`, `composer install --no-dev`, `npm ci && npm run build`, `migrate --force`, `optimize`, `queue:restart`, `reverb:restart`).

### Important Production `.env` Distinction

In production behind Nginx TLS termination, **PHP** and **Vite (browser)** talk to Reverb differently:

```dotenv
# Backend (PHP -> local Reverb process over HTTP)
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

# Frontend (compiled into JS bundle by `npm run build` -> Nginx HTTPS proxy)
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST=your-domain.me
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

> **Note:** `VITE_*` variables are baked into the frontend bundle at build time. Always run `npm run build` after updating `VITE_REVERB_*` in `.env`.
