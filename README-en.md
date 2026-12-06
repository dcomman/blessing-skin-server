[简体中文](./README.md) | **English**

<h1 align="center">MCSS NEXT</h1>
<p align="center"><strong>向死而生 · 满血回归</strong></p>
<p align="center"><sub>Reborn from the brink, back at full strength · Blessing Skin Server 6.0.3 fork · Laravel 13 / PHP 8.3–8.5</sub></p>

<p align="center">
<a href="https://github.com/dcomman/blessing-skin-server/actions/workflows/CI.yml"><img alt="CI" src="https://img.shields.io/github/actions/workflow/status/dcomman/blessing-skin-server/CI.yml?branch=dev&style=flat-square"></a>
<a href="https://github.com/dcomman/blessing-skin-server/releases/latest"><img alt="Release" src="https://img.shields.io/github/v/release/dcomman/blessing-skin-server?style=flat-square"></a>
<a href="./LICENSE"><img alt="License" src="https://img.shields.io/badge/license-MIT-blue?style=flat-square"></a>
</p>

> **MCSS NEXT** is a fork of [Blessing Skin Server](https://github.com/bs-community/blessing-skin-server) **6.0.3**: it keeps the upstream MIT license and copyright, and adds two security fixes ([#685](https://github.com/bs-community/blessing-skin-server/pull/685) / [#676](https://github.com/bs-community/blessing-skin-server/pull/676)) plus an upgrade to **Laravel 13 / PHP 8.3–8.5**.
>
> **Read [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md) before upgrading from 6.0.x** — breaking changes, migration steps and rollback are documented there. Sites already on 7.x only need to replace the code, clear caches and run `php artisan update` once to reach **7.2.6**; see [UPGRADE-7.2.6.md](./UPGRADE-7.2.6.md).

Puzzled by losing your custom skins in Minecraft servers running in offline mode? Now you can easily get them back with the help of Blessing Skin.

Blessing Skin is a web application where you can upload, manage and share your custom skins & capes. Unlike modifying a resource pack, everyone in the game will see the different skins of each other (of course they should register at the same website too).

It is an open-source project written in PHP, which means you can deploy it freely on your own web server.

## Version lines

| Version | Framework | PHP | Database | Notes |
|---|---|---|---|---|
| `6.0.3` | Laravel 10 | `^8.1` | MySQL / SQLite | Security-fix-only release |
| `7.0.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | First Laravel 13 release; the OAuth client page is broken (fixed in 7.0.1) |
| **`7.0.1`** | **Laravel 13.44.1** | **`^8.3`** | MySQL 8.4 / SQLite | Restores OAuth client management, fixes fresh-install schema conflict and legacy client secret validation |
| `7.0.2` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Clamps the like counter to 0 (no more 500 on MySQL unsigned columns), `POST /oauth/clients` back to 201, ships `server.php` |
| `7.1.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Reports its real version (7.1.0) instead of 6.0.2, restores i18n on the OAuth consent page, guards language-key parity |
| `7.2.0` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Five domestic CAPTCHA providers, plugin vendor guard, market hash map, skinlib thumbnail 500 fix |
| `7.2.1` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Bundled plugin market: 39 local zips, zero external downloads |
| `7.2.2` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Batch upgrade and smoke-test of bundled plugins (41 accepted) |
| `7.2.3` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Captcha provider dropdown, 39 plugins, 12 languages, bundled homepage background |
| `7.2.4` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | Fixes OAuth plugin startup errors on Laravel 13 and removes the broken usm-api route |
| `7.2.5` | Laravel 13.44.1 | `^8.3` | MySQL 8.4 / SQLite | 1-5 star texture ratings (one vote per user, changeable, new `texture_ratings` table) |
| **`7.2.6`** | **Laravel 13.44.1** | **`^8.3`** | MySQL 8.4 / SQLite | **Current mainline**: symmetric plugin conflicts + relationship fields in admin data, HD texture downscaling (configurable) and 504 fix, update-check links point at this fork |

> **Update checks**: this fork ships a repository-local [`update.json`](./update.json) (`latest` = 7.2.6) instead of relying on the upstream Azure DevOps manifest. Place it under the site `public/` directory and set `UPDATE_SOURCE=http://your-site/update.json` in `.env`; after clearing caches, the admin update check will pick up the latest version.

## Features

- A fully functional skin hosting service
- Multiple player names can be owned by one user on the website
- Share your skins and capes online with the skin library
- Easy to use
  - Visual page for user / player / texture management
  - Detailed option pages
  - Many tweaks for a better UI/UX
- Security
  - Support many secure password hash algorithms
  - Email verification for registration
  - Score system for preventing evil requests
- Incredibly extensible
  - Plenty of plugins available
  - Integration with Authme / Discuz (available as plugin)
  - Support custom Yggdrasil API authentication (available as plugin)

## Requirements

- Web server with URL rewriting enabled (Nginx or Apache), document root pointing at `public/`
- **PHP >= 8.3** (`composer.json` requires `^8.3`; CI tests 8.4 and 8.5)
- Required extensions: `openssl` (>= 1.1.1), `pdo`, `mbstring`, `tokenizer`, `gd`, `xml`, `ctype`, `json`, `fileinfo`, `zip`, `imagick`
- `pdo_mysql` when using MySQL 8.x
- Access to `github.com` when installing dependencies (four packages are pulled as VCS repositories, see below)

### PHP / php-fpm configuration for high-resolution skins

Skin previews and avatars are rendered pixel-by-pixel in PHP by `blessing/texture-renderer`. The current `dev` branch includes a fix that downsamples the source to 64px before rendering (**not released yet**), but **upgraded sites may still hold high-resolution textures**. On hosts with a small php-fpm pool, a skin-library page firing several preview requests at once can exhaust all workers and return 504 Gateway Timeout. Recommended settings:

| Setting | Suggested | Why |
|---|---|---|
| `max_execution_time` (or `php_admin_value[max_execution_time]` in the pool) | **>= 60** | A native-size skin takes ~2.5 s; leave headroom for cold caches and slow disks instead of cutting off at 30 s |
| `memory_limit` | **>= 128M** | Rendering a high-resolution source peaked at ~66 MB in testing |
| `pm.max_children` | **>= 20** (scale with RAM, ~30–50 MB/worker) | One skin-library screen can fire 6+ concurrent previews; the default of 10 is easily exhausted and takes down unrelated pages |
| `pm.start_servers` | **>= 4** | Avoid cold-start queuing |
| `request_terminate_timeout` | **>= 60** or `0` | Align with the PHP limit; the commented-out default cuts the FastCGI connection before a slow render finishes |
| `opcache.enable=1` | enabled | Built into PHP 8.5; avoids repeated compilation |
| Admin "Enable preview/avatar cache" | enabled (on by default) | Cached renders respond in ~0.1 s, greatly reducing concurrent load |
| Admin "Cache Configuration → Downscale high-resolution textures" | enabled (on by default) | The admin decides: enabled means fast renders at lower detail; disabled keeps full detail but requires the settings below |

**Quality vs. performance**: "Cache Configuration → Downscale high-resolution textures" (option `downscale_large_textures`) is on by default. Turning it off makes the renderer use the original image — a 1024x512 skin takes ~40 s to render, so disable it only when the php-fpm pool is large enough and concurrent timeouts are not a concern.

> These are **suggested floors**, not hard requirements — small sites run fine with 10 workers, but are more prone to 504s with 1024x512 textures when downscaling is off. On timeouts, check `storage/logs/laravel-*.log` for `Maximum execution time ... exceeded` first, then the web server error log for `proxy_fcgi` / `AH01075` entries.

## Installation

### Option 1: Download the release (easiest)

1. Grab `mcss-next-7.0.1.zip` from [Releases](https://github.com/dcomman/blessing-skin-server/releases) — **`vendor/` is bundled**, no composer run needed
2. Extract it, point the document root at `public/`
3. Make sure `storage/` and `bootstrap/cache/` are writable by the web user
4. Visit `/setup`

### Option 2: Docker

```bash
docker build -t mcss-next:7.0.1 .
docker run -d --name mcss-next -p 8080:80 -v mcss-storage:/app/storage mcss-next:7.0.1
```

- Based on `php:8.5-apache` with `gd` / `zip` / `imagick` / `pdo_mysql`; errors go to the container log (`/proc/self/fd/2`) instead of HTTP responses
- SQLite by default (`/app/storage/database.db`). For MySQL, edit `DB_CONNECTION` and friends in `/app/storage/.env`, then restart
- With a named volume (as above) Docker copies the image's `storage/` into it on first run; **do not bind-mount an empty directory**, or `.env`, the plugins directory and the initial database are lost
- On restricted networks add `--build-arg APT_MIRROR=mirrors.ustc.edu.cn`
- Then open `http://localhost:8080/setup`

### Option 3: Build from source

```bash
composer install --no-dev --optimize-autoloader
yarn install --frozen-lockfile
yarn build
cp resources/assets/src/images/bg.webp resources/assets/src/images/favicon.ico public/app/
```

(The steps above are exactly what CI does. For the full manual-deployment flow see the upstream "Manual Build" guide — note it targets 6.x.)

## Upgrading from 6.0.x to 7.0.0

```bash
# 0) Back up the database and the whole site directory (including storage/)
# 1) Replace the code (git pull, or overwrite with the release archive, keeping storage/)
# 2) Install dependencies
composer install --no-dev --optimize-autoloader
# 3) Migrate
php artisan migrate --force
# 4) Clear caches
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

Existing databases are safe: Passport's oauth migrations use the same file names that 6.0.x already recorded, so Laravel treats them as applied and reports `Nothing to migrate`. Since 7.0.1 those migrations carry the Passport 13 schema (UUID primary key, `owner_type/owner_id`, `redirect_uris`, `grant_types`) while keeping their names — legacy databases never re-run them, and fresh installs are created by them.

**Breaking changes** (full list in [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md)):

| Item | Change |
|---|---|
| PHP | `^8.1` → **`^8.3`** |
| Laravel | 10 → **13** |
| `/oauth/clients` | Removed with Passport 13 in 7.0.0; **restored by the app in 7.0.1**, so in-app OAuth client management works again |
| OAuth consent page | Now a project-owned view, fully i18n'd (12 locales) |
| Cache prefix | New installs default to `mcss_next_cache_`; an existing `.env` keeps the old prefix, so caches survive |
| Image handling | `intervention/image` v2 → v4 with a bundled `app/Services/ImageCompat.php` adapter |
| Dependency sources | Four packages come from `dcomman` forks, so `composer install` needs github.com access |

### Upgrading from 7.0.0 to 7.0.1

```bash
# 1) Back up the database and the site directory
# 2) Replace the code (keep storage/ and .env)
# 3) Apply the new migration (hashes legacy plain-text client secrets in place)
php artisan migrate --force
php artisan config:clear && php artisan view:clear && php artisan route:clear
```

What 7.0.1 fixes (details in [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md)):

| Symptom | Fix |
|---|---|
| `/user/oauth/manage` renders but list/create/rename/delete all 404 (7.0.0 regression) | The app serves `GET/POST/PUT/DELETE /oauth/clients` again on top of Passport's `ClientRepository`, scoped to the current user's own apps |
| Fresh install fails at `php artisan passport:client` with `NOT NULL constraint failed: oauth_clients.id` | The bundled oauth migrations now carry the Passport 13 schema (UUID primary key), and the client ID type is detected at runtime (UUID for new installs, integer for legacy) |
| OAuth clients created on 6.0.x can no longer exchange tokens | Passport 13 validates secrets with `Hash::check`; a new migration hashes the legacy plain-text secrets in place |

## Known differences from upstream

1. The OAuth consent page is our own view (`resources/views/oauth/authorize.twig`); all text goes through `trans()` across 12 locales, though some scope descriptions in el_GR / it_IT / ko_KR / nl_NL / pt_PT remain upstream's untranslated English
2. The footer credit "Powered by Blessing Skin Server" is kept (upstream attribution; change it via the `copyright_text` option)
3. `/oauth/clients` is served by the app (since 7.0.1); Passport 13 itself no longer registers it
4. Four dependencies are VCS repositories under `dcomman`: `laravel-search-string` / `filter` / `rejection` / `texture-renderer`; `texture-renderer` has been rewritten on native GD and no longer depends on intervention
5. SQLite is the default; MySQL 8.4 is the other tested option (both pass in CI)

## Documentation

- [UPGRADE-7.0.0.md](./UPGRADE-7.0.0.md): upgrading from 6.0.x, breaking changes, rollback
- [UPGRADE-7.0.1.md](./UPGRADE-7.0.1.md): what 7.0.1 fixes and how to upgrade
- [简体中文 README](./README.md)
- Upstream docs ([user manual](https://blessing.netlify.app/en/), [plugin development](https://bs-plugin.netlify.app/)): written for 6.x, mostly still valid for 7.x

## Reporting issues

- Fork-specific problems (upgrade, Docker, the differences above) → [this repository's issues](https://github.com/dcomman/blessing-skin-server/issues)
- General upstream problems → [upstream issues](https://github.com/bs-community/blessing-skin-server/issues)

Please include the relevant part of `storage/logs/laravel.log` and your server environment (PHP / database versions).

## Copyright & License

MIT License, Copyright (c) 2016-present The Blessing Skin Team.

Changes in this fork are released under the same MIT license, keeping the copyright and license notices above.
