# CodeSeer PHP Library

Send dumps and traces from PHP to the [CodeSeer desktop app](../desktop-app).

## Requirements

- PHP 8.0+
- CodeSeer desktop app running and listening (default: `127.0.0.1:23523`)

## Install

```bash
composer require codeseer/php
```

## Usage

```php
<?php

require __DIR__ . '/vendor/autoload.php';

cs('Hello from PHP!');
cs(['a' => 1, 'b' => 2]);
trace();
codeseer_log('Something happened', 'info');
```

### Functions

- **`cs(...$vars)`** – Dump one or more values to CodeSeer (execution continues).
- **`ds(...$vars)`** – Alias for `cs()`.
- **`codeseer_dump(...$vars)`** – Alias for `cs()`.
- **`dd(...$vars)`** – Dump then exit (like Laravel’s `dd()`).
- **`trace(?string $label = null)`** – Send current stack trace.
- **`codeseer_log(string $message, string $level = 'info')`** – Send a log line.

### Configuration (environment)

- `CODESEER_ENABLED=0` – Disable sending (default: enabled).
- `CODESEER_HOST` – Host of desktop app (default: `127.0.0.1`).
- `CODESEER_PORT` – Port (default: `23523`).

## Global php.ini include

To have `cs()`, `dd()`, `trace()`, etc. in **every** PHP script without Composer or `require`, use the single-file global include:

1. Copy `global/codeseer-global.php` to a fixed path (e.g. `/usr/local/share/codeseer/`).
2. In **php.ini**, add:
   ```ini
   auto_prepend_file = /usr/local/share/codeseer/codeseer-global.php
   ```
3. Restart PHP (or PHP-FPM).

See [global/README.md](global/README.md) for details and optional conditional loading (e.g. only when `CODESEER_ENABLED=1`).

## Framework plugins

- **Laravel:** `codeseer/laravel` (planned)
- **WordPress:** `codeseer/wordpress` (planned)

See [PLAN.md](../PLAN.md) for the full roadmap.
