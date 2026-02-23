#!/usr/bin/env php
<?php

/**
 * Find CodeSeer calls (cs, dd, trace, codeseer_log, codeseer_table) in PHP files.
 * Usage: php find-codeseer-calls.php [--summary] [--ignore=path] [--snippets] path [path ...]
 * Exit code: 0 if no calls found, 1 if any calls found (for CI).
 */

$options = [
    'summary' => false,
    'ignore' => [],
    'snippets' => false,
];
$paths = [];
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--summary') === 0 || $arg === '-s') {
        $options['summary'] = true;
    } elseif (strpos($arg, '--ignore=') === 0) {
        $options['ignore'][] = substr($arg, 9);
    } elseif (strpos($arg, '-i ') === 0) {
        $options['ignore'][] = trim(substr($arg, 3));
    } elseif (strpos($arg, '--snippets') === 0 || $arg === '-S') {
        $options['snippets'] = true;
    } elseif ($arg !== '' && $arg[0] !== '-') {
        $paths[] = $arg;
    }
}

function pathMatchesIgnore(string $path, array $ignores): bool
{
    $path = str_replace('\\', '/', $path);
    foreach ($ignores as $ig) {
        $ig = str_replace('\\', '/', $ig);
        if (strpos($path, $ig) !== false) {
            return true;
        }
        if (fnmatch($ig, $path)) {
            return true;
        }
    }
    return false;
}

function collectPhpFiles(string $base, array $ignore): array
{
    $files = [];
    if (is_file($base) && preg_match('/\.php$/', $base)) {
        if (!pathMatchesIgnore($base, $ignore)) {
            $files[] = $base;
        }
        return $files;
    }
    if (!is_dir($base)) {
        return $files;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $fi) {
        $path = $fi->getPathname();
        if ($fi->isFile() && preg_match('/\.php$/', $path) && !pathMatchesIgnore($path, $ignore)) {
            $files[] = $path;
        }
    }
    return $files;
}

$allCalls = [];
$totalFiles = 0;
$filesWithCalls = 0;

foreach ($paths as $path) {
    $files = collectPhpFiles($path, $options['ignore']);
    foreach ($files as $file) {
        $totalFiles++;
        $content = @file_get_contents($file);
        if ($content === false) {
            continue;
        }
        $lines = explode("\n", $content);
        $fileCalls = [];
        $regex = '/\b(cs|ds|codeseer_dump|dd|trace|codeseer_log|codeseer_table)\s*\(/';
        foreach ($lines as $num => $line) {
            $lineNum = $num + 1;
            if (preg_match_all($regex, $line, $m)) {
                foreach (array_unique($m[1]) as $name) {
                    $fileCalls[] = [
                        'line' => $lineNum,
                        'call' => $name . '(',
                        'text' => trim($line),
                    ];
                }
            }
        }
        if (!empty($fileCalls)) {
            $filesWithCalls++;
            $allCalls[$file] = $fileCalls;
        }
    }
}

if ($options['summary']) {
    echo "Scanned {$totalFiles} file(s). Found CodeSeer calls in {$filesWithCalls} file(s).\n";
    foreach ($allCalls as $file => $calls) {
        $count = count($calls);
        echo "  " . $file . ": " . $count . " call(s)\n";
    }
} else {
    foreach ($allCalls as $file => $calls) {
        foreach ($calls as $c) {
            echo $file . ':' . $c['line'] . ' ' . $c['call'] . "\n";
            if ($options['snippets']) {
                echo '  ' . $c['text'] . "\n";
            }
        }
    }
}

exit(empty($allCalls) ? 0 : 1);
