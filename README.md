# spot.on

Minimal PHP 8.4 starter app configured to run locally with Nginx + PHP-FPM in Docker Desktop for Windows.

## Structure

- `public/index.php` — Web entrypoint (renders `Hello, World!`)
- `composer.json` / `composer.lock` — Composer package configuration (targets PHP 8.4 via `config.platform.php`)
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
