#!/usr/bin/env php
<?php

/**
 * CodeSeer PHP API demo – searchable menu to run any function and inspect output in the app.
 *
 * Usage:
 *   php demo.php                    # Interactive menu (search, then pick by number)
 *   php demo.php --list             # Output JSON list of demos (for desktop app)
 *   php demo.php --demo=<id>        # Run a single demo by id
 *
 * Ensure CodeSeer desktop app is running. Load the global file so cs(), etc. exist.
 */

declare(strict_types=1);

$globalFile = __DIR__ . DIRECTORY_SEPARATOR . 'codeseer-global.php';
if (!is_file($globalFile)) {
    fwrite(STDERR, "codeseer-global.php not found.\n");
    exit(1);
}
require $globalFile;

$demos = [
    // Basic
    'cs_basic' => [
        'name' => 'cs() – basic dump',
        'description' => 'Dump a string and an array',
        'run' => function () {
            cs('Hello from demo', ['key' => 'value', 'nested' => [1, 2, 3]]);
        },
    ],
    'cs_empty' => [
        'name' => 'cs() – empty (null dump)',
        'description' => 'Send empty dump',
        'run' => function () {
            cs();
        },
    ],
    'ds_alias' => [
        'name' => 'ds() – alias for cs()',
        'description' => 'Same as cs()',
        'run' => function () {
            ds('ds() is an alias for cs()');
        },
    ],
    'dd_demo' => [
        'name' => 'dd() – dump and die',
        'description' => 'Sends then exits (skip in menu or run last)',
        'run' => function () {
            dd('Stopping here');
        },
    ],
    // Colors
    'color_red' => ['name' => 'cs()->red()', 'description' => 'Red text', 'run' => fn () => cs('Red message')->red()],
    'color_green' => ['name' => 'cs()->green()', 'description' => 'Green text', 'run' => fn () => cs('Green message')->green()],
    'color_blue' => ['name' => 'cs()->blue()', 'description' => 'Blue text', 'run' => fn () => cs('Blue message')->blue()],
    'color_yellow' => ['name' => 'cs()->yellow()', 'description' => 'Yellow text', 'run' => fn () => cs('Yellow message')->yellow()],
    'color_purple' => ['name' => 'cs()->purple()', 'description' => 'Purple text', 'run' => fn () => cs('Purple message')->purple()],
    'color_gray' => ['name' => 'cs()->gray()', 'description' => 'Gray text', 'run' => fn () => cs('Gray message')->gray()],
    'color_orange' => ['name' => 'cs()->orange()', 'description' => 'Orange text', 'run' => fn () => cs('Orange message')->orange()],
    // Sizes
    'size_small' => ['name' => 'cs()->small()', 'description' => 'Small size', 'run' => fn () => cs('Small text')->small()],
    'size_large' => ['name' => 'cs()->large()', 'description' => 'Large size', 'run' => fn () => cs('Large text')->large()],
    // Label
    'label' => [
        'name' => 'cs()->label()',
        'description' => 'Custom label',
        'run' => fn () => cs(['a' => 1, 'b' => 2])->label('My payload'),
    ],
    // Output formats
    'json' => ['name' => 'cs()->json()', 'description' => 'Pretty JSON string', 'run' => fn () => cs()->json('{"name":"CodeSeer","port":23523}')],
    'toJson' => ['name' => 'cs()->toJson()', 'description' => 'Array/object to JSON', 'run' => fn () => cs()->toJson(['x' => 1, 'y' => 2])],
    'xml' => ['name' => 'cs()->xml()', 'description' => 'XML content', 'run' => fn () => cs()->xml('<root><item id="1">One</item></root>')],
    'html' => ['name' => 'cs()->html()', 'description' => 'Rendered HTML', 'run' => fn () => cs()->html('<p>Hello <strong>world</strong></p>')],
    'text' => ['name' => 'cs()->text()', 'description' => 'Raw/markdown text', 'run' => fn () => cs()->text("Line 1\nLine 2\n  Indented")],
    'file' => [
        'name' => 'cs()->file()',
        'description' => 'File contents (sends this script)',
        'run' => function () {
            cs()->file(__FILE__);
        },
    ],
    'image' => [
        'name' => 'cs()->image()',
        'description' => 'Image (URL or path)',
        'run' => fn () => cs()->image('https://via.placeholder.com/100x50?text=Demo'),
    ],
    'link' => ['name' => 'cs()->link()', 'description' => 'Clickable link', 'run' => fn () => cs()->link('https://github.com/codeseer', 'CodeSeer repo')],
    'url' => ['name' => 'cs()->url()', 'description' => 'URL (alias for link)', 'run' => fn () => cs()->url('example.com', 'Example')],
    // Trace & caller
    'trace_standalone' => ['name' => 'trace()', 'description' => 'Standalone stack trace', 'run' => fn () => trace()],
    'trace_label' => ['name' => 'trace("label")', 'description' => 'Trace with label', 'run' => fn () => trace('Demo trace')],
    'caller' => ['name' => 'cs()->caller()', 'description' => 'Caller file:line', 'run' => fn () => cs()->caller()],
    'trace_chained' => ['name' => 'cs()->trace()', 'description' => 'Chained trace', 'run' => fn () => cs()->trace()],
    'backtrace' => ['name' => 'cs()->backtrace()', 'description' => 'Same as trace', 'run' => fn () => cs()->backtrace()],
    // Table
    'table' => [
        'name' => 'codeseer_table() / cs()->table()',
        'description' => 'Tabular data',
        'run' => function () {
            codeseer_table([
                ['id' => 1, 'name' => 'Alice'],
                ['id' => 2, 'name' => 'Bob'],
            ], 'Users');
        },
    ],
    // Measuring & counting
    'measure' => ['name' => 'cs()->measure()', 'description' => 'Time/memory since last measure', 'run' => function () {
        cs()->measure();
        usleep(50_000);
        cs()->measure();
    }],
    'measure_callable' => [
        'name' => 'cs()->measure(callable)',
        'description' => 'Measure duration of callable',
        'run' => fn () => cs()->measure(fn () => usleep(100_000)),
    ],
    'count' => ['name' => 'cs()->count()', 'description' => 'Increment and show counter', 'run' => function () {
        cs()->count();
        cs()->count();
        cs()->count('demo');
        cs()->count('demo');
    }],
    'counterValue' => [
        'name' => 'cs()->counterValue()',
        'description' => 'Get counter value (no send)',
        'run' => function () {
            cs()->count('foo');
            cs()->count('foo');
            cs('counterValue(foo) = ' . cs()->counterValue('foo'));
        },
    ],
    // Limiting
    'limit' => [
        'name' => 'cs()->limit(n)',
        'description' => 'Only first n sends',
        'run' => function () {
            foreach (['a', 'b', 'c', 'd', 'e'] as $i) {
                cs($i)->limit(2);
            }
        },
    ],
    'once' => [
        'name' => 'cs()->once()',
        'description' => 'Send only once for same content',
        'run' => function () {
            cs('Once')->once();
            cs('Once')->once();
            cs('Once')->once();
        },
    ],
    // Conditional
    'showIf' => [
        'name' => 'cs()->showIf(condition)',
        'description' => 'Send only if condition true',
        'run' => function () {
            cs('Visible')->showIf(true);
            cs('Hidden')->showIf(false);
        },
    ],
    'if' => [
        'name' => 'cs()->if(condition)',
        'description' => 'Chain only if condition true',
        'run' => fn () => cs('Yes')->if(true)->green(),
    ],
    // Exception
    'exception' => [
        'name' => 'cs()->exception()',
        'description' => 'Send exception to CodeSeer',
        'run' => function () {
            try {
                throw new \RuntimeException('Demo exception message');
            } catch (\Throwable $e) {
                cs()->exception($e);
            }
        },
    ],
    // Other
    'className' => ['name' => 'cs()->className()', 'description' => 'Show object class name', 'run' => fn () => cs()->className(new \stdClass())],
    'phpinfo' => ['name' => 'cs()->phpinfo()', 'description' => 'PHP info (HTML)', 'run' => fn () => cs()->phpinfo()],
    'phpinfo_keys' => ['name' => 'cs()->phpinfo(keys)', 'description' => 'Selected ini values', 'run' => fn () => cs()->phpinfo('memory_limit', 'max_execution_time')],
    'pause' => ['name' => 'cs()->pause()', 'description' => 'Pause marker', 'run' => fn () => cs()->pause()],
    'pass' => [
        'name' => 'cs()->pass(value)',
        'description' => 'Send and return value',
        'run' => function () {
            $x = cs('Passed')->pass(42);
            cs("Returned: $x");
        },
    ],
    // Raw, separator, hide
    'raw' => ['name' => 'cs()->raw()', 'description' => 'Raw dump (no formatting)', 'run' => fn () => cs()->raw(['raw' => 'value'])],
    'separator' => ['name' => 'cs()->separator()', 'description' => 'Visual separator', 'run' => fn () => cs()->separator()],
    'hide' => ['name' => 'cs()->hide()', 'description' => 'Send collapsed', 'run' => fn () => cs('Collapsed by default')->hide()],
    // Notify / confetti
    'notify' => ['name' => 'cs()->notify()', 'description' => 'Notification message', 'run' => fn () => cs()->notify('Demo notification')],
    'confetti' => ['name' => 'cs()->confetti()', 'description' => 'Confetti (app may render)', 'run' => fn () => cs()->confetti()],
    // Screen / app control
    'clearScreen' => ['name' => 'cs()->clearScreen()', 'description' => 'Clear current screen', 'run' => fn () => cs()->clearScreen()],
    'clearAll' => ['name' => 'cs()->clearAll()', 'description' => 'Clear all', 'run' => fn () => cs()->clearAll()],
    'newScreen' => ['name' => 'cs()->newScreen()', 'description' => 'New screen/tab', 'run' => fn () => cs()->newScreen('Demo screen')],
    'showApp' => ['name' => 'cs()->showApp()', 'description' => 'Show app window', 'run' => fn () => cs()->showApp()],
    'hideApp' => ['name' => 'cs()->hideApp()', 'description' => 'Hide app window', 'run' => fn () => cs()->hideApp()],
    // Enable/disable
    'enable_disable' => [
        'name' => 'cs()->enable() / disable()',
        'description' => 'Toggle sending',
        'run' => function () {
            cs('Before disable')->disable();
            cs('This should not appear');
            cs()->enable();
            cs('After enable');
        },
    ],
    // Log
    'codeseer_log' => [
        'name' => 'codeseer_log()',
        'description' => 'Log message with level',
        'run' => function () {
            codeseer_log('Info message', 'info');
            codeseer_log('Warning message', 'warn');
            codeseer_log('Error message', 'error');
        },
    ],
    // Carbon (optional)
    'carbon' => [
        'name' => 'cs()->carbon()',
        'description' => 'Format Carbon/DateTime',
        'run' => function () {
            if (class_exists(\Carbon\Carbon::class)) {
                cs()->carbon(\Carbon\Carbon::now());
            } else {
                cs()->carbon(new \DateTimeImmutable());
            }
        },
    ],
    // Catch
    'catch' => [
        'name' => 'cs()->catch(callable)',
        'description' => 'Run callable, send result or exception',
        'run' => function () {
            cs()->catch(fn () => 'Success value');
            cs()->catch(fn () => throw new \RuntimeException('Caught'));
        },
    ],
    // Invade (private/protected)
    'invade' => [
        'name' => 'cs()->invade(object)',
        'description' => 'Read private property via reflection',
        'run' => function () {
            $obj = new class {
                private string $secret = 'private value';
            };
            cs()->invade($obj)->secret;
        },
    ],
    // Remove (requires uuid support)
    'remove' => [
        'name' => 'cs()->remove()',
        'description' => 'Ask app to remove last message',
        'run' => function () {
            $r = cs('Will be removed')->remove();
        },
    ],
];

// CLI
$listOnly = false;
$demoId = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--list') {
        $listOnly = true;
        break;
    }
    if (strpos($arg, '--demo=') === 0) {
        $demoId = substr($arg, 7);
        break;
    }
}

if ($listOnly) {
    $out = [];
    foreach ($demos as $id => $d) {
        $out[] = ['id' => $id, 'name' => $d['name'], 'description' => $d['description']];
    }
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit(0);
}

if ($demoId !== null) {
    if (!isset($demos[$demoId])) {
        fwrite(STDERR, "Unknown demo: {$demoId}\n");
        exit(1);
    }
    $demos[$demoId]['run']();
    echo "Sent.\n";
    exit(0);
}

// Interactive menu
$filter = '';
while (true) {
    $filtered = $filter === ''
        ? $demos
        : array_filter($demos, function ($d, $id) use ($filter) {
            $q = strtolower($filter);
            return strpos(strtolower($id), $q) !== false
                || strpos(strtolower($d['name']), $q) !== false
                || strpos(strtolower($d['description']), $q) !== false;
        }, ARRAY_FILTER_USE_BOTH);
    $filtered = array_values($filtered);
    $indexed = [];
    foreach ($filtered as $id => $d) {
        $indexed[$id] = $d;
    }
    $list = $indexed;

    echo "\n";
    echo "CodeSeer PHP demo – run a function and inspect in the app.\n";
    echo str_repeat('─', 60) . "\n";
    if ($filter !== '') {
        echo "Filter: \"{$filter}\" (" . count($list) . " matches)\n";
    } else {
        echo "Search: type to filter, then enter number to run.\n";
    }
    echo str_repeat('─', 60) . "\n";

    $i = 0;
    foreach ($list as $id => $d) {
        $i++;
        echo sprintf("  %2d. [%s] %s\n", $i, $id, $d['name']);
        echo "      " . $d['description'] . "\n";
    }
    echo "\n";
    echo "Commands: number 1-" . count($list) . " = run, s <text> = search, q = quit.\n";
    $line = trim(fgets(STDIN) ?: 'q');
    if ($line === 'q' || $line === '') {
        break;
    }
    if (strpos($line, 's ') === 0) {
        $filter = trim(substr($line, 2));
        continue;
    }
    if (preg_match('/^\d+$/', $line)) {
        $num = (int) $line;
        if ($num >= 1 && $num <= count($list)) {
            $ids = array_keys($list);
            $id = $ids[$num - 1];
            $list[$id]['run']();
            echo "Ran: {$list[$id]['name']}\n";
        }
    }
}
