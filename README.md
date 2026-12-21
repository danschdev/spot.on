# spot.on

Minimal PHP 8.4 starter app configured to run locally with Nginx + PHP-FPM in Docker Desktop for Windows.

## Structure

- `src/bootstrap.php` — Shared autoloader, `.env` loader, and `envValue()` helper
- `src/Spotify/SpotifyTokenClient.php` — Reusable class for requesting Spotify access tokens (Client Credentials flow)
- `public/index.php` — Web entrypoint (renders `Hello, World!` and links to the Spotify test pages)
- `public/spotify-test.php` — Browser page that requests a Spotify access token and shows success or failure
- `public/spotify-playlist.php` — Browser page that fetches and displays a playlist's title, song titles, and artists
- `composer.json` / `composer.lock` — Composer package configuration (targets PHP 8.4 via `config.platform.php`)
- `.env.example` — Tracked template for environment variables (`.env` and `.env.production` are gitignored)
- `docker/nginx/default.conf` — Nginx site configuration
- `docker/php/Dockerfile` — PHP 8.4 FPM Alpine image definition
- `docker/php/php.ini` — Local PHP development settings
- `compose.yaml` — Docker Compose services (`nginx` and `php`)
- `.env.example` — Optional environment overrides (e.g., `APP_PORT`)

## Run locally

Make sure Docker Desktop is running, then from this folder run:

```powershell
docker compose up --build -d
```

Open http://localhost:8080 in your browser.

Edits to files inside `public/` (and anywhere in the project) are mounted live into the containers, so refreshing the browser shows changes immediately.

## Stop

```powershell
docker compose down
```

## Environment variables & Spotify API

Environment files are loaded via `vlucas/phpdotenv` in `public/index.php` (using `createImmutable()->safeLoad()`), so real environment variables always take precedence and editing `.env` locally takes effect on the next request without restarting Docker:

- `.env` — Local development (loaded by default when `APP_ENV` is unset or `local`; also read by Docker Compose for `APP_PORT`)
- `.env.production` — Production (loaded when `APP_ENV=production` is set in the environment)
- `.env.example` — Safe template committed to Git (`.env` and `.env.production` are gitignored)

Replace the placeholders in `.env` (and later `.env.production`) with the values from your [Spotify Developer Dashboard](https://developer.spotify.com/dashboard):

- `SPOTIFY_CLIENT_ID`
- `SPOTIFY_CLIENT_SECRET`
- `SPOTIFY_REDIRECT_URI` (Spotify requires an explicit loopback IP with port like `http://127.0.0.1:8080/callback` for local HTTP — `localhost` is rejected — and `https://...` in production)
- `SPOTIFY_PLAYLIST_ID` (Spotify playlist ID for `/spotify-playlist.php`)

In PHP code, read them from `$_ENV` (or via `envValue('KEY')`), e.g. `$_ENV['SPOTIFY_CLIENT_ID']`.

Once your credentials are saved in `.env`, open:

- http://127.0.0.1:8080/spotify-test.php — tests requesting an access token via the Client Credentials flow
- http://127.0.0.1:8080/spotify-playlist.php — fetches playlist title, song titles, and artists using `SPOTIFY_PLAYLIST_ID`

> **Note:** Under Spotify's February 2026 Web API rules, Client Credentials tokens cannot read playlist items on restricted/Development Mode apps (user OAuth is required for playlists owned or collaborated on by the user, and Spotify-owned editorial playlists omit items).

## Composer

Composer is configured in `composer.json` to target PHP `8.4.0` (`config.platform.php`), so running Composer from your Windows host (currently PHP 8.2.12) still resolves packages compatible with the PHP 8.4 container.

```powershell
# Install dependencies and generate vendor/autoload.php
composer install

# Add a PHP package
composer require vendor/package
```

> **Note:** Composer manages PHP libraries/packages (and can check required extensions via `ext-*` entries in `composer.json`). Compiled PHP extensions (e.g., `pdo_mysql`, `intl`, `gd`) are installed in `docker/php/Dockerfile`.

## Useful commands

```powershell
# View logs
docker compose logs -f

# Check PHP version inside the container
docker compose exec php php -v

# Change the host port (default is 8080)
Copy-Item .env.example .env
# Edit APP_PORT in .env, then run:
docker compose up -d
```
