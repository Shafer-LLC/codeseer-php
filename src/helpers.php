<?php

declare(strict_types=1);

use CodeSeer\Debug\Client;
use CodeSeer\Debug\PayloadSerializer;

/**
 * Get or create a singleton Client instance.
 */
function codeseer_client(): Client
{
    $instance = Client::getInstance();
    if ($instance !== null) {
        return $instance;
    }
    static $client = null;
    if ($client === null) {
        $client = new Client();
    }
    return $client;
}

/**
 * Get or create a singleton PayloadSerializer instance.
 */
function codeseer_serializer(): PayloadSerializer
{
    static $serializer = null;
    if ($serializer === null) {
        $serializer = new PayloadSerializer();
    }
    return $serializer;
}

/**
 * Dump and continue – send variable(s) to CodeSeer desktop app.
 */
function cs(...$vars): void
{
    if (empty($vars)) {
        codeseer_client()->send('dump', ['values' => [codeseer_serializer()->serialize(null)]]);
        return;
    }

    $values = [];
    foreach ($vars as $v) {
        $values[] = codeseer_serializer()->serialize($v);
    }
    codeseer_client()->send('dump', ['values' => $values]);
}

/**
 * Alias for cs().
 */
function ds(...$vars): void
{
    cs(...$vars);
}

/**
 * Alias for cs().
 */
function codeseer_dump(...$vars): void
{
    cs(...$vars);
}

/**
 * Dump and die – send variable(s) then halt execution.
 */
function dd(...$vars): void
{
    cs(...$vars);
    exit(1);
}

/**
 * Send a stack trace to CodeSeer.
 */
function trace(?string $label = null): void
{
    $trace = array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 1);
    $frames = array_map(function (array $frame): array {
        return [
            'file' => $frame['file'] ?? null,
            'line' => $frame['line'] ?? null,
            'function' => $frame['function'] ?? null,
            'class' => $frame['class'] ?? null,
        ];
    }, $trace);
    codeseer_client()->send('trace', ['frames' => $frames], $label ? ['label' => $label] : []);
}

/**
 * Send a simple log message.
 */
function codeseer_log(string $message, string $level = 'info'): void
{
    codeseer_client()->send('log', ['message' => $message, 'level' => $level]);
}

/**
 * Send tabular data to CodeSeer.
 */
function codeseer_table(array $data, ?string $label = null): void
{
    $serialized = [];
    foreach ($data as $row) {
        if (is_array($row) || is_object($row)) {
            $rowData = [];
            foreach ($row as $k => $v) {
                $rowData[(string) $k] = codeseer_serializer()->serialize($v);
            }
            $serialized[] = $rowData;
        } else {
            $serialized[] = codeseer_serializer()->serialize($row);
        }
    }
    codeseer_client()->send('table', ['data' => $serialized], $label ? ['label' => $label] : []);
}

/**
 * Send a payload envelope (structured payloads with type, content, and origin).
 *
 * Each payload in the array must have:
 *   - type: string (e.g. 'custom', 'log', 'table', 'html', 'markdown', 'json')
 *   - content: array (payload-specific; e.g. ['content' => '<em>hi</em>', 'label' => 'HTML'])
 *   - origin: optional array (file, line_number, function_name, hostname) – defaults to caller
 *
 * @param array<int, array{type: string, content: array<mixed>, origin?: array<string, mixed>}> $payloads
 * @param array<string, mixed> $meta Top-level meta (e.g. php_version, package version)
 */
function codeseer_payload(array $payloads, array $meta = []): void
{
    codeseer_client()->sendPayloads($payloads, $meta);
}

/**
 * Toggle whether send() uses payload envelope (uuid + payloads[] + origin).
 * When true, cs(), trace(), codeseer_log(), etc. send as payloads (filterable as "Payload" in the app).
 *
 * @param bool $use True to use payload format, false for flat messages (default)
 */
function codeseer_use_payload_format(bool $use = true): void
{
    codeseer_client()->setUsePayloadFormat($use);
}
