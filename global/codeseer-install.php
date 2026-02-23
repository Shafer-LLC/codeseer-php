#!/usr/bin/env php
<?php

/**
 * CodeSeer PHP – install, update, uninstall (so cs(), dd(), etc. are available in all PHP scripts).
 *
 * Run from a project directory that has the CodeSeer PHP package installed (e.g. shaferllc/codeseer-php):
 *   cd /path/to/your/project
 *   php vendor/bin/codeseer-install.php install
 *
 * Package: https://github.com/shaferllc/codeseer-php
 *
 * Usage:
 *   php codeseer-install.php install   [--system] [--no-php-ini]
 *   php codeseer-install.php update    [--system]
 *   php codeseer-install.php uninstall [--system]
 *
 * Default: user install to ~/.codeseer/ (or %LOCALAPPDATA%\CodeSeer on Windows).
 * --system: install to /usr/local/share/codeseer/ (requires write access).
 * --no-php-ini: skip modifying php.ini (you can add auto_prepend_file yourself).
 *
 * From project root: composer codeseer:install | codeseer:update | codeseer:uninstall
 */

declare(strict_types=1);

const CODESEER_INI_MARKER = '; CodeSeer (added by codeseer:install)';

function getInstallDir(bool $system): string
{
    if ($system) {
        return '/usr/local/share/codeseer';
    }
    $home = getenv('HOME');
    if ($home !== false && $home !== '') {
        return rtrim($home, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.codeseer';
    }
    $local = getenv('LOCALAPPDATA');
    if ($local !== false && $local !== '') {
        return rtrim($local, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'CodeSeer';
    }
    return getcwd() . DIRECTORY_SEPARATOR . '.codeseer';
}

function getSourceDir(): string
{
    $base = __DIR__;
    if (isset($_SERVER['SCRIPT_FILENAME'])) {
        $resolved = realpath($_SERVER['SCRIPT_FILENAME']);
        if ($resolved !== false) {
            $base = dirname($resolved);
        }
    }
    return $base;
}

function ensureDir(string $dir): bool
{
    if (is_dir($dir)) {
        return true;
    }
    return @mkdir($dir, 0755, true);
}

function copyFile(string $src, string $dest): bool
{
    if (!is_file($src)) {
        return false;
    }
    $content = @file_get_contents($src);
    if ($content === false) {
        return false;
    }
    return @file_put_contents($dest, $content) !== false;
}

function getPhpIniPath(): ?string
{
    $loaded = php_ini_loaded_file();
    if ($loaded !== false && $loaded !== '' && is_file($loaded)) {
        return $loaded;
    }
    return null;
}

function readIniLines(string $path): array
{
    $content = @file_get_contents($path);
    if ($content === false) {
        return [];
    }
    return explode("\n", $content);
}

function writeIniLines(string $path, array $lines): bool
{
    return @file_put_contents($path, implode("\n", $lines)) !== false;
}

function hasPrependInIni(string $iniPath, string $prependPath): bool
{
    $lines = readIniLines($iniPath);
    $prependPath = str_replace('\\', '/', $prependPath);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (strpos($trimmed, 'auto_prepend_file') === 0) {
            if (preg_match('/=\s*["\']?([^"\'\s]+)["\']?/', $trimmed, $m) && str_replace('\\', '/', $m[1]) === $prependPath) {
                return true;
            }
        }
    }
    return false;
}

function addPrependToIni(string $iniPath, string $prependPath): bool
{
    $lines = readIniLines($iniPath);
    if (hasPrependInIni($iniPath, $prependPath)) {
        return true;
    }
    $prependPath = str_replace('\\', '\\\\', $prependPath);
    $addition = "\n" . CODESEER_INI_MARKER . "\nauto_prepend_file = " . $prependPath . "\n";
    $content = @file_get_contents($iniPath);
    if ($content === false) {
        return false;
    }
    return @file_put_contents($iniPath, rtrim($content) . $addition) !== false;
}

function removePrependFromIni(string $iniPath, string $prependPath): bool
{
    $lines = readIniLines($iniPath);
    $prependPathNorm = str_replace('\\', '/', $prependPath);
    $newLines = [];
    $skipNext = false;
    $removed = false;
    foreach ($lines as $i => $line) {
        $trimmed = trim($line);
        if ($skipNext) {
            $skipNext = false;
            $removed = true;
            continue;
        }
        if ($trimmed === CODESEER_INI_MARKER) {
            $next = $lines[$i + 1] ?? '';
            if (preg_match('/auto_prepend_file\s*=\s*["\']?([^"\'\s]+)["\']?/', trim($next), $m)) {
                $existing = str_replace('\\', '/', $m[1]);
                if ($existing === $prependPathNorm) {
                    $skipNext = true;
                    continue;
                }
            }
        }
        if (strpos($trimmed, 'auto_prepend_file') === 0) {
            if (preg_match('/=\s*["\']?([^"\'\s]+)["\']?/', $trimmed, $m) && str_replace('\\', '/', $m[1]) === $prependPathNorm) {
                $removed = true;
                continue;
            }
        }
        $newLines[] = $line;
    }
    if (!$removed) {
        return true;
    }
    return writeIniLines($iniPath, $newLines);
}

function isRunningFromProject(): bool
{
  $scriptPath = isset($_SERVER['SCRIPT_FILENAME']) ? realpath($_SERVER['SCRIPT_FILENAME']) : '';
  if ($scriptPath === false) {
    return false;
  }
  $scriptPath = str_replace('\\', '/', $scriptPath);
  return strpos($scriptPath, '/vendor/codeseer/php/') !== false || strpos($scriptPath, '\\vendor\\codeseer\\php\\') !== false
    || strpos($scriptPath, '/vendor/shaferllc/codeseer-php/') !== false || strpos($scriptPath, '\\vendor\\shaferllc\\codeseer-php\\') !== false;
}

function runInstall(bool $system, bool $noPhpIni): int
{
  $sourceDir = getSourceDir();
  $installDir = getInstallDir($system);
  $globalSrc = $sourceDir . DIRECTORY_SEPARATOR . 'codeseer-global.php';
  $prependSrc = $sourceDir . DIRECTORY_SEPARATOR . 'codeseer-prepend.php';

  if (!is_file($globalSrc)) {
    fwrite(STDERR, "Error: codeseer-global.php not found at {$globalSrc}\n");
    fwrite(STDERR, "Run this from a project directory that has the CodeSeer PHP package installed (e.g. composer require shaferllc/codeseer-php):\n");
    fwrite(STDERR, "  cd /path/to/your/project\n");
    fwrite(STDERR, "  php vendor/bin/codeseer-install.php install\n");
    return 1;
  }

  if (!isRunningFromProject()) {
    $cwd = getcwd();
    $hasComposer = $cwd && is_file($cwd . DIRECTORY_SEPARATOR . 'composer.json');
    if (!$hasComposer) {
      fwrite(STDERR, "Warning: Not run from a project with the CodeSeer PHP package. For best results run from your project root:\n");
      fwrite(STDERR, "  cd /path/to/your/project\n");
      fwrite(STDERR, "  php vendor/bin/codeseer-install.php install\n\n");
    }
  }

    if (!ensureDir($installDir)) {
        fwrite(STDERR, "Error: Cannot create directory {$installDir}\n");
        if ($system) {
            fwrite(STDERR, "Try running with sudo for system install, or omit --system for user install.\n");
        }
        return 1;
    }

    $globalDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-global.php';
    if (!copyFile($globalSrc, $globalDest)) {
        fwrite(STDERR, "Error: Cannot write {$globalDest}\n");
        return 1;
    }
    echo "Installed: {$globalDest}\n";

    if (is_file($prependSrc)) {
        $prependDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-prepend.php';
        if (copyFile($prependSrc, $prependDest)) {
            echo "Installed: {$prependDest}\n";
        }
    }

    $globalDestAbs = realpath($globalDest);
    if ($globalDestAbs === false) {
        $globalDestAbs = $globalDest;
    }
    $globalDestAbs = str_replace('\\', '/', $globalDestAbs);

    if (!$noPhpIni) {
        $iniPath = getPhpIniPath();
        if ($iniPath !== null && is_writable($iniPath)) {
            if (addPrependToIni($iniPath, $globalDestAbs)) {
                echo "Added auto_prepend_file to: {$iniPath}\n";
                echo "Restart PHP or your web server for changes to take effect.\n";
            } else {
                fwrite(STDERR, "Warning: Could not modify {$iniPath}\n");
                printIniInstruction($globalDestAbs);
            }
        } else {
            if ($iniPath === null) {
                echo "Could not detect php.ini (php_ini_loaded_file() is empty).\n";
            } else {
                echo "php.ini is not writable: {$iniPath}\n";
            }
            printIniInstruction($globalDestAbs);
        }
    } else {
        printIniInstruction($globalDestAbs);
    }

    echo "Done. cs(), dd(), trace(), etc. will be available after PHP loads the prepend file.\n";
    return 0;
}

function printIniInstruction(string $absolutePath): void
{
    echo "\nAdd this to your php.ini (or .user.ini in your project root):\n\n";
    echo "  auto_prepend_file = {$absolutePath}\n\n";
    echo "Find php.ini: php --ini\n\n";
}

function runUpdate(bool $system): int
{
    $sourceDir = getSourceDir();
    $installDir = getInstallDir($system);
    $globalSrc = $sourceDir . DIRECTORY_SEPARATOR . 'codeseer-global.php';
    $globalDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-global.php';

    if (!is_file($globalDest)) {
        fwrite(STDERR, "CodeSeer global is not installed at {$installDir}. Run install first.\n");
        return 1;
    }
    if (!is_file($globalSrc)) {
        fwrite(STDERR, "Error: codeseer-global.php not found at {$globalSrc}\n");
        return 1;
    }

    if (!copyFile($globalSrc, $globalDest)) {
        fwrite(STDERR, "Error: Cannot write {$globalDest}\n");
        return 1;
    }
    echo "Updated: {$globalDest}\n";

    $prependSrc = $sourceDir . DIRECTORY_SEPARATOR . 'codeseer-prepend.php';
    $prependDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-prepend.php';
    if (is_file($prependSrc) && is_file($prependDest)) {
        if (copyFile($prependSrc, $prependDest)) {
            echo "Updated: {$prependDest}\n";
        }
    }

    echo "Done.\n";
    return 0;
}

function runUninstall(bool $system): int
{
    $installDir = getInstallDir($system);
    $globalDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-global.php';
    $prependDest = $installDir . DIRECTORY_SEPARATOR . 'codeseer-prepend.php';

    if (!is_file($globalDest)) {
        echo "CodeSeer global is not installed at {$installDir}. Nothing to do.\n";
        return 0;
    }

    $globalDestAbs = realpath($globalDest);
    if ($globalDestAbs === false) {
        $globalDestAbs = $globalDest;
    }
    $globalDestAbs = str_replace('\\', '/', $globalDestAbs);

    $iniPath = getPhpIniPath();
    if ($iniPath !== null && is_writable($iniPath) && hasPrependInIni($iniPath, $globalDestAbs)) {
        if (removePrependFromIni($iniPath, $globalDestAbs)) {
            echo "Removed auto_prepend_file from: {$iniPath}\n";
        }
    }

    $removed = false;
    if (@unlink($globalDest)) {
        echo "Removed: {$globalDest}\n";
        $removed = true;
    }
    if (is_file($prependDest) && @unlink($prependDest)) {
        echo "Removed: {$prependDest}\n";
        $removed = true;
    }

    if ($removed && is_dir($installDir)) {
        $empty = @scandir($installDir);
        if ($empty !== false && count($empty) <= 2) {
            @rmdir($installDir);
        }
    }

    echo "Done. Restart PHP or your web server if you had auto_prepend_file in php.ini.\n";
    return 0;
}

// Parse argv
$args = $argv ?? [];
array_shift($args);
$system = false;
$noPhpIni = false;
$command = null;

foreach ($args as $arg) {
    if ($arg === '--system') {
        $system = true;
    } elseif ($arg === '--no-php-ini') {
        $noPhpIni = true;
    } elseif ($arg === 'install' || $arg === 'update' || $arg === 'uninstall') {
        $command = $arg;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo <<<HELP
CodeSeer PHP – install, update, uninstall (cs(), dd(), etc. in all PHP scripts).

Run from a project directory that has codeseer/php:
  cd /path/to/your/project
  php vendor/bin/codeseer-install.php install

Usage:
  php codeseer-install.php install   [--system] [--no-php-ini]
  php codeseer-install.php update   [--system]
  php codeseer-install.php uninstall [--system]

  --system      Use /usr/local/share/codeseer (may need sudo). Default: user dir (~/.codeseer or %%LOCALAPPDATA%%\\CodeSeer).
  --no-php-ini  (install only) Do not modify php.ini; print the line to add manually.

From project root: composer codeseer:install | codeseer:update | codeseer:uninstall

HELP;
        exit(0);
    }
}

if ($command === null) {
    fwrite(STDERR, "Usage: php codeseer-install.php install|update|uninstall [--system] [--no-php-ini]\n");
    fwrite(STDERR, "Run with --help for details.\n");
    exit(1);
}

if ($command === 'install') {
    exit(runInstall($system, $noPhpIni));
}
if ($command === 'update') {
    exit(runUpdate($system));
}
if ($command === 'uninstall') {
    exit(runUninstall($system));
}

exit(1);
