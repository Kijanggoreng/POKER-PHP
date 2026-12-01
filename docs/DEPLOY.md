# Deployment

Requirements: PHP 8.2+ (sessions on, the default). Serve over HTTPS in production; the session cookie becomes `Secure` automatically behind HTTPS (`X-Forwarded-Proto` is honoured).

## Docker
```bash
docker compose up -d --build        # http://localhost:8080/main.php
```
The image is `php:8.3-apache` with `mod_rewrite` and `mod_headers`; `.htaccess` blocks `src/`, `config/`, `tests/` and `deploy/`.

## Apache
Upload the folder, allow `.htaccess` (`AllowOverride All`), set `DirectoryIndex main.php`.

## nginx + php-fpm
See `deploy/nginx.conf`: only `main.php` is executable, source folders are denied, static assets are cached.

## PHP settings
`display_errors=0`, `expose_php=0`, `session.use_strict_mode=1`, `session.cookie_httponly=1`. Errors are written with `error_log`.

## Health and operations
`GET main.php?api=health` returns `{"ok":true}`. State is per-session on disk (PHP session files); there is nothing to back up. Old sessions are cleaned by PHP's normal garbage collection.

## Built-in protections
Nonce-based CSP, `X-Frame-Options: DENY`, `nosniff`, same-origin referrer policy, CSRF guard (custom `X-Poker` header on every POST), 20 KB body cap, 60 requests / 10 s per session, strict server-side validation (stakes, levels, opponents, names, avatars), names inserted as text only.

## Legal note
This project is for play money only. If you host a public instance, keep the play-money notice visible. Using it for real-money gambling is outside what the author supports (see LICENSE).
