# Talkverse

**A production-style, real-time chat application for one-to-one conversations.**

[![Live Demo](https://img.shields.io/badge/demo-talkverse.me-2563eb?style=for-the-badge)](https://talkverse.me)
[![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![Livewire](https://img.shields.io/badge/Livewire-4-fb70a9?style=for-the-badge)](https://livewire.laravel.com)
[![Reverb](https://img.shields.io/badge/Reverb-WebSockets-8b5cf6?style=for-the-badge)](https://laravel.com/docs/reverb)

**Live:** [talkverse.me](https://talkverse.me)

Talkverse combines Laravel, Livewire, and Laravel Reverb to deliver a responsive private-messaging experience with persisted conversations, instant updates, presence indicators, and deliberate chat-request privacy controls.

## Highlights

- Search for users by username and send private chat requests
- Accept or decline requests before opening a conversation
- Send, receive, and delete messages in real time
- Show typing activity, online presence, read receipts, and unread counts
- Paginate older messages without leaving the chat
- Block and unblock users from profile settings
- Authenticate with email/password or Google OAuth
- Use Fortify features including password reset, 2FA, and passkeys
- Protect private channels and Livewire actions on both sides

## Tech Stack

| Area | Technology |
| --- | --- |
| Backend | Laravel 13, PHP 8.3+ |
| Reactive UI | Livewire 4, Alpine.js |
| Frontend | Bootstrap 5, Sass, Bootstrap Icons, Vite |
| Authentication | Laravel Fortify, Google OAuth via Socialite |
| Realtime | Laravel Reverb, Laravel Echo, Pusher protocol |
| Data | MySQL |
| Cache, queues, and rate limiting | Redis with Predis |
| Testing | Pest |
| Code quality | Laravel Pint, Larastan |
| CI | GitHub Actions |
| Production | Nginx, PHP-FPM, Redis, Supervisor |

## How It Works

### Conversation lifecycle

Conversations use a deterministic `pair_key` of `min_user_id:max_user_id`. A unique database constraint ensures that every pair of users has at most one conversation, while a request state (`pending`, `accepted`, or `rejected`) controls whether messaging is allowed.

After a request is accepted:

1. Livewire persists the message to MySQL.
2. A queued Laravel broadcast event sends the update to Reverb.
3. Laravel Echo updates the recipient's inbox or active conversation.
4. Read receipts, typing whispers, and deletion events update the open UI immediately.

This persist-first approach keeps messages durable without making the HTTP response wait for broadcast delivery.

### Realtime channels

- `users.{id}` delivers chat-request and inbox updates to a specific user.
- `conversations.{conversation}` delivers messages, deletions, and read receipts to accepted participants.
- `presence.online` provides user presence for online-status indicators.
- Private conversation whispers carry zero-database typing activity.

Every private channel is authorized in `routes/channels.php`, and Livewire actions independently verify participant, conversation status, and block relationships.

### Moderation and abuse controls

- Chat requests and message sends are rate limited.
- A pending conversation cannot be accepted or rejected by the requester.
- Rejected conversations can be re-requested with a fresh pending state.
- Blocking prevents chat requests and all new messages between users.
- Deleted messages are removed from MySQL and announced to connected participants.

## Quality and CI

The automated workflow in [`.github/workflows/ci.yml`](.github/workflows/ci.yml) prepares PHP and Node.js dependencies, builds frontend assets, checks formatting, runs static analysis, and executes the Pest suite.

The test suite covers authentication, Google login, chat requests, participant authorization, messaging, message deletion, read state, blocking, and private channel authorization.

Run checks locally:

```powershell
php artisan test
php vendor/bin/pint --dirty --format agent
php vendor/bin/phpstan analyse --no-progress --memory-limit=512M
npm run build
```

## Local Setup

### Requirements

- Windows 11, PHP 8.3+, and Composer
- Node.js 22+
- MySQL
- Redis
- Mailpit for local mail, optional
- EnvKit or an equivalent local MySQL/Redis setup

### Installation

```powershell
git clone https://github.com/LineSeventy/LiveChat.git
cd LiveChat

composer install
npm install

Copy-Item .env.example .env
php artisan key:generate
```

Configure MySQL and Redis in `.env`:

```dotenv
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=talkverse
DB_USERNAME=root
DB_PASSWORD=

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
QUEUE_CONNECTION=redis
```

Create Reverb credentials and add them to `.env`:

```dotenv
REVERB_APP_ID=talkverse-local
REVERB_APP_KEY=talkverse-key
REVERB_APP_SECRET=talkverse-secret

REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

To enable Google login, provide a Google OAuth client in `.env`:

```dotenv
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

Prepare and start the application:

```powershell
php artisan migrate
npm run build

php artisan serve
php artisan reverb:start
php artisan queue:work redis
npm run dev
```

Run each process in a separate terminal, or use the project development command:

```powershell
composer run dev
```

## Production Deployment

The [`deploy/`](deploy/) directory contains starting templates for an Ubuntu 24.04 Nginx deployment:

- [`nginx.conf`](deploy/nginx.conf) for TLS and Reverb WebSocket proxying
- [`supervisor-reverb.conf`](deploy/supervisor-reverb.conf) for the Reverb process
- [`supervisor-worker.conf`](deploy/supervisor-worker.conf) for Redis queue workers
- [`deploy.sh`](deploy/deploy.sh) for dependency installation, asset builds, migrations, optimization, and process restarts

Production requires separate backend and browser Reverb settings. PHP connects to Reverb locally over HTTP, while the browser connects through the public HTTPS Nginx endpoint:

```dotenv
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST=talkverse.me
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

`VITE_REVERB_*` values are compiled into the browser bundle, so rebuild frontend assets after changing them.

## Project Structure

```text
app/
  Events/               Queued broadcast events
  Livewire/             Chat and profile workflows
  Models/               Conversation, message, user, and block models
database/
  migrations/           MySQL schema and constraints
  seeders/              Local seed data
deploy/                 Nginx, Supervisor, and deployment templates
resources/views/        Blade and Livewire UI
routes/channels.php     Reverb private-channel authorization
tests/                  Pest feature and unit tests
```
