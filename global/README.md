# CodeSeer PHP standalone include

Single-file loader so you can enable CodeSeer for **every** PHP request via php.ini (or .user.ini), without adding `require` to each script. Install from a **project directory** that has `codeseer/php` installed.

---

## Installation

### Option 1: Install / update / uninstall (recommended)

From your **project directory** (where you have run `composer require codeseer/php`), run:

```bash
# User install: copies to ~/.codeseer/ (or %LOCALAPPDATA%\CodeSeer on Windows) and adds auto_prepend_file to php.ini if writable
vendor/bin/codeseer-install.php install

# System install (e.g. /usr/local/share/codeseer); may need sudo
vendor/bin/codeseer-install.php install --system

# Install without modifying php.ini (prints the line to add manually)
vendor/bin/codeseer-install.php install --no-php-ini

# Update the installed file
vendor/bin/codeseer-install.php update

# Uninstall (removes files and the auto_prepend_file line from php.ini)
vendor/bin/codeseer-install.php uninstall
```

From **inside the codeseer/php repo** you can also use Composer scripts:

```bash
composer codeseer:install
composer codeseer:update
composer codeseer:uninstall
```

Or run the script directly with `php`:

```bash
php path/to/php-library/global/codeseer-install.php install
php path/to/php-library/global/codeseer-install.php update
php path/to/php-library/global/codeseer-install.php uninstall
```

After install, restart PHP or your web server so the new `auto_prepend_file` is used.

### Option 2: php.ini (system-wide, manual)

1. Copy `codeseer-global.php` to a permanent path (e.g. `/usr/local/share/codeseer/codeseer-global.php`).
2. Add to **php.ini**:

```ini
auto_prepend_file = /usr/local/share/codeseer/codeseer-global.php
```

3. Find php.ini: `php --ini` or `php -i | grep "Loaded Configuration"`.
4. Restart PHP (or PHP-FPM / web server).

### Option 3: .user.ini (per-directory)

Create a `.user.ini` in your document root or project directory:

```ini
auto_prepend_file = /absolute/path/to/codeseer-global.php
```

Use an **absolute path**. PHP-FPM may cache `.user.ini` (see `user_ini.cache_ttl`).

### Option 4: Run without changing config

Use the helper script or `php -d` so the prepend is applied only for that run:

```bash
# From repo: run any script with CodeSeer
./php-library/global/run-with-codeseer.sh your-script.php
./php-library/global/run-with-codeseer.sh -r "cs('hello');"

# Or with php -d (absolute path to codeseer-global.php)
php -d auto_prepend_file="/path/to/codeseer-global.php" your-script.php
```

Start the CodeSeer desktop app first so you see the dumps.

### Optional: enable only in dev

To avoid loading CodeSeer in production, use a conditional prepend:

**Stub file** (e.g. `codeseer-prepend.php`):

```php
<?php
if (getenv('CODESEER_ENABLED') === '1' || getenv('APP_ENV') === 'local') {
    require __DIR__ . '/codeseer-global.php';
}
```

Then set `auto_prepend_file` to this stub. Or keep the global file as prepend and set `CODESEER_ENABLED=0` in production so nothing is sent.

---

## Usage

With the global include active, these functions are available in the global namespace. **`cs()` returns a fluent instance** so you can chain methods (like Ray).

### Basic output

Dump variables (execution continues). Multiple arguments = multiple values in one dump:

```php
cs('Hello world');
cs(['a' => 1, 'b' => 2]);
cs($object);
cs($var1, $var2, $var3);
```

Dump and stop execution:

```php
dd('Stop here');
rd($value);  // alias for dd()
```

### Chaining: colors, sizes, label

Chain methods to customize how output appears:

```php
cs('this is red')->red();
cs('big and green')->large()->green();
cs($data)->label('Request payload');
cs(['a' => 1])->blue()->label('Config');
```

**Colors:** `red()`, `green()`, `blue()`, `yellow()`, `purple()`, `gray()`, `orange()`  
**Sizes:** `small()`, `large()`  
**Label:** `label(string $name)`

### Output formats

Send JSON, XML, HTML, raw text, files, images, or links:

```php
cs()->json($jsonString);                    // Pretty-print JSON string
cs()->toJson($array, $object);               // Convert to JSON and display
cs()->xml('<root><a>1</a></root>');         // Formatted XML
cs()->html('<b>Bold</b>');                  // Rendered HTML
cs()->text('Raw text, whitespace preserved');
cs()->file('/path/to/file.txt');            // File contents
cs()->image('/path/to/image.png');          // Image (path, URL, or base64)
cs()->image('https://example.com/photo.jpg');
cs()->link('https://example.com', 'Example');  // Clickable link
cs()->url('example.com');                   // Alias for link()
```

### Stack trace and caller

```php
trace();                    // Full stack trace
trace('Checkpoint');
cs()->caller();             // Just the calling location
cs()->trace();              // Full backtrace (chainable)
cs()->backtrace();          // Alias for trace()
```

### Log messages

```php
codeseer_log('Something happened', 'info');
codeseer_log('Warning!', 'warn');
codeseer_log('Error', 'error');
```

### Tables

```php
codeseer_table([
    ['id' => 1, 'name' => 'Alice'],
    ['id' => 2, 'name' => 'Bob'],
], 'Users');

cs()->table([['a' => 1], ['a' => 2]], 'Rows');  // Chainable
```

### Measuring and counting

```php
cs()->measure();            // Time + memory (call again to see delta)
sleep(1);
cs()->measure();

cs()->measure(function () {  // Measure a callable
    sleep(2);
});

cs()->count();              // Count executions (unnamed)
cs()->count('loop');        // Named counter
$n = cs()->counterValue('loop');  // Get counter value
```

### Limiting output

Useful in loops so you don’t flood the app:

```php
foreach (range(1, 100) as $i) {
    cs()->limit(3)->text("Message #{$i}");  // Only first 3
}

foreach (range(1, 10) as $i) {
    cs()->once()->html("<strong>{$i}</strong>");  // Only once
}
```

### Conditional output

```php
cs('shown')->showIf(true);
cs('hidden')->showIf(false);

cs()->if($condition)->text('Only when true');
cs()->if($value > 10, function ($cs) use ($value) {
    $cs->text("Value is {$value}")->red();
});
```

### Exceptions

```php
try {
    throw new \Exception('test');
} catch (\Throwable $e) {
    cs()->exception($e);  // Message, file, line, trace
}
```

### Inspecting and PHP info

```php
cs()->className($object);   // Class name of object
cs()->phpinfo();            // Full phpinfo() output
cs()->phpinfo('memory_limit', 'display_errors');  // Specific ini values
```

### Execution control and flow

```php
cs($value)->die();          // Dump and exit (same as dd($value))
cs()->pause();              // Log "Execution paused"

$result = cs()->pass($value);  // Send to CodeSeer and return $value (for debugging returns)
```

---

## Configuration

Configuration is read in this order: **config file** (if present) → **environment variables** → **defaults**.

### Config file (optional)

Place a `codeseer.php` in your **project root** (directory where PHP runs, usually `getcwd()`), or set `CODESEER_CONFIG_PATH` to the path of a config file. The file must return an array:

```php
<?php
// codeseer.php
return [
    'enable'  => true,
    'host'    => '127.0.0.1',
    'port'    => 23523,
];
```

- **enable** (bool): Whether to send data to CodeSeer. Default `true`.
- **host** (string): Desktop app host. Default `127.0.0.1`.
- **port** (int): Desktop app port. Default `23523`.

### Environment variables

| Variable             | Description              | Default      |
|----------------------|--------------------------|--------------|
| `CODESEER_ENABLED`   | Set to `0` to disable    | enabled      |
| `CODESEER_HOST`      | Desktop app host         | `127.0.0.1`  |
| `CODESEER_PORT`      | Desktop app port         | `23523`      |
| `CODESEER_CONFIG_PATH` | Absolute path to config file | (none)   |

---

## Reference

### Functions (global)

| Call | Description |
|------|-------------|
| `cs(...$vars)` | Dump one or more values; returns fluent instance for chaining |
| `ds(...$vars)` | Alias for `cs()` |
| `codeseer_dump(...$vars)` | Alias for `cs()` |
| `dd(...$vars)` | Dump and exit (exit code 1) |
| `rd(...$vars)` | Alias for `dd()` |
| `trace(?string $label = null)` | Send stack trace |
| `codeseer_log(string $message, string $level = 'info')` | Log message (level: info, warn, error) |
| `codeseer_table(array $data, ?string $label = null)` | Tabular data with optional label |

### Chained methods (on `cs()` return value)

**Customizing:** `red()`, `green()`, `blue()`, `yellow()`, `purple()`, `gray()`, `orange()`, `small()`, `large()`, `label(string)`

**Formats:** `json(...)`, `toJson(...)`, `xml(string)`, `html(string)`, `text(string)`, `file(string)`, `image(string)`, `link(string, ?string)`, `url(string, ?string)`

**Trace/caller:** `caller()`, `trace(?string)`, `backtrace()`

**Tables:** `table(array, ?string)`

**Measuring:** `measure()`, `measure(callable)`, `count(?string)`, `counterValue(?string)`

**Limiting:** `limit(int)`, `once()`, `showIf(mixed|callable)`, `if(mixed|callable, ?callable)`

**Other:** `className(object)`, `phpinfo(...string)`, `exception(Throwable)`, `pause()`, `die()`, `pass(mixed)` (returns the value)

---

## Detecting and removing CodeSeer calls

To avoid shipping debug calls to production, you can detect and optionally remove them.

### Detecting calls

Use the provided script to find `cs`, `ds`, `codeseer_dump`, `dd`, `trace`, `codeseer_log`, and `codeseer_table` in PHP files:

```bash
php php-library/global/find-codeseer-calls.php ./src ./app
```

**Options:**

- `--summary` or `-s`: Print a summary (files and call counts) instead of line-by-line.
- `--ignore=path` or `-i path`: Ignore a file or path (can be repeated). Accepts glob patterns.
- `--snippets` or `-S`: Show the line of code for each call.

**Examples:**

```bash
php find-codeseer-calls.php --summary ./src ./tests
php find-codeseer-calls.php --ignore=vendor --ignore='tests/fixtures/*' ./app
php find-codeseer-calls.php --snippets ./src
```

**Exit code:** `0` if no calls found, `1` if any calls found (suitable for CI).

### Removing calls

- **Manually:** Use the output of `find-codeseer-calls.php` to locate and remove or comment out calls.
- **Rector:** If you use [Rector](https://getrector.com/), you can add a custom rule to remove these function calls (implement a Rector rule that removes invocations of `cs`, `dd`, `trace`, etc.).
- **PHPStan:** You can add a custom PHPStan rule that reports remaining CodeSeer calls so they are fixed before merge.

---

## Requirements

- PHP 7.4+
- CodeSeer desktop app running (default port 23523) if you want to see output

## Coexistence with Composer package

If a project has `codeseer/php` installed via Composer and loads it (e.g. via `vendor/autoload.php`), the Composer-loaded helpers are defined first. This global file checks `function_exists('cs')` and returns without redefining, so there is no conflict.
