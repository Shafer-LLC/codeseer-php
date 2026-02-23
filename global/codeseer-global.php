<?php

/**
 * CodeSeer – global single-file include for php.ini
 *
 * Add to php.ini (path to this file):
 *   auto_prepend_file = /path/to/codeseer-global.php
 *
 * Or in .user.ini (PHP-FPM / per-dir):
 *   auto_prepend_file = /path/to/codeseer-global.php
 *
 * Env: CODESEER_ENABLED (1|0), CODESEER_HOST, CODESEER_PORT
 * Requires: PHP 7.4+
 */

declare(strict_types=1);

if (function_exists('cs')) {
    return; // Already loaded (e.g. via Composer)
}

/**
 * Load optional config file: codeseer.php in CWD or path from CODESEER_CONFIG_PATH.
 * Must return an array with optional keys: enable, host, port.
 * @return array<string, mixed>|null
 */
function codeseer_global_load_config(): ?array
{
    $path = getenv('CODESEER_CONFIG_PATH');
    if ($path !== false && $path !== '' && is_file($path)) {
        $config = @include $path;
        return is_array($config) ? $config : null;
    }
    $cwd = getcwd();
    if ($cwd !== false) {
        $local = $cwd . DIRECTORY_SEPARATOR . 'codeseer.php';
        if (is_file($local)) {
            $config = @include $local;
            return is_array($config) ? $config : null;
        }
    }
    return null;
}

/** @internal CodeSeer global – do not use in application code */
final class CodeSeerGlobal_Client
{
    private const DEFAULT_HOST = '127.0.0.1';
    private const DEFAULT_PORT = 23523;

    /** @var string */
    private $host;
    /** @var int */
    private $port;
    /** @var bool */
    private $enabled;
    /** @var CodeSeerGlobal_PayloadSerializer */
    private $serializer;

    public function __construct(?string $host = null, ?int $port = null, ?bool $enabled = null)
    {
        $config = codeseer_global_load_config();
        $this->host = $host ?? ($config['host'] ?? getenv('CODESEER_HOST') ?: self::DEFAULT_HOST);
        $portFromEnv = getenv('CODESEER_PORT');
        $portFromConfig = isset($config['port']) ? (int) $config['port'] : null;
        $this->port = $port ?? $portFromConfig ?? (($portFromEnv !== false && $portFromEnv !== '') ? (int) $portFromEnv : self::DEFAULT_PORT);
        $enabledFromConfig = isset($config['enable']) ? (bool) $config['enable'] : null;
        $this->enabled = $enabled ?? $enabledFromConfig ?? (getenv('CODESEER_ENABLED') !== '0');
        $this->serializer = new CodeSeerGlobal_PayloadSerializer();
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function send(string $type, $payload, array $meta = []): void
    {
        if (!$this->enabled) {
            return;
        }
        $message = [
            'type' => $type,
            'payload' => $payload,
            'meta' => array_merge([
                'file' => $this->getCallerFile(),
                'line' => $this->getCallerLine(),
                'time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c'),
                'label' => null,
            ], $meta),
        ];
        $this->sendRaw($message);
    }

    public function sendRaw(array $message): void
    {
        if (!$this->enabled) {
            return;
        }
        $json = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 0.1);
        if ($socket === false) {
            return;
        }
        @fwrite($socket, $json . "\n");
        @fclose($socket);
    }

    private function getCallerFile(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && stripos($file, 'codeseer') === false) {
                return $file;
            }
        }
        return '';
    }

    private function getCallerLine(): int
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && stripos($file, 'codeseer') === false) {
                return (int) ($frame['line'] ?? 0);
            }
        }
        return 0;
    }
}

/** @internal CodeSeer global – do not use in application code */
final class CodeSeerGlobal_PayloadSerializer
{
    /** @var int */
    private $maxDepth;
    /** @var int */
    private $maxStringLength;

    public function __construct(int $maxDepth = 10, int $maxStringLength = 10000)
    {
        $this->maxDepth = $maxDepth;
        $this->maxStringLength = $maxStringLength;
    }

    public function serialize($value, int $depth = 0): array
    {
        if ($depth >= $this->maxDepth) {
            return ['type' => 'max_depth', 'value' => '...'];
        }
        if ($value === null) {
            return ['type' => 'null', 'value' => null];
        }
        if (is_bool($value)) {
            return ['type' => 'bool', 'value' => $value];
        }
        if (is_int($value)) {
            return ['type' => 'int', 'value' => $value];
        }
        if (is_float($value)) {
            return ['type' => 'float', 'value' => $value];
        }
        if (is_string($value)) {
            $summary = strlen($value) > $this->maxStringLength
                ? substr($value, 0, $this->maxStringLength) . '...'
                : $value;
            return ['type' => 'string', 'value' => $summary, 'length' => strlen($value)];
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[(string) $k] = $this->serialize($v, $depth + 1);
            }
            return ['type' => 'array', 'value' => $out, 'count' => count($value)];
        }
        if (is_object($value)) {
            $class = get_class($value);
            try {
                $arr = (array) $value;
                $out = [];
                foreach ($arr as $k => $v) {
                    $key = preg_replace('/^\0[^\0]*\0/', '', (string) $k);
                    $out[$key] = $this->serialize($v, $depth + 1);
                }
                return ['type' => 'object', 'class' => $class, 'value' => $out];
            } catch (Throwable $e) {
                return ['type' => 'object', 'class' => $class, 'value' => null, 'error' => $e->getMessage()];
            }
        }
        if (is_resource($value)) {
            return ['type' => 'resource', 'value' => get_resource_type($value)];
        }
        return ['type' => 'unknown', 'value' => null];
    }
}

/**
 * Fluent API class for CodeSeer (like Ray's Ray class).
 * Returned by cs() to enable method chaining.
 */
final class CodeSeer
{
    private CodeSeerGlobal_Client $client;
    private CodeSeerGlobal_PayloadSerializer $serializer;
    /** @var string|null */
    public $type = null;
    /** @var array|null */
    public $payload = null;
    private array $meta = [];
    private bool $sent = false;
    private bool $skipSend = false;
    private ?string $lastUuid = null;

    public function __construct(CodeSeerGlobal_Client $client, CodeSeerGlobal_PayloadSerializer $serializer)
    {
        $this->client = $client;
        $this->serializer = $serializer;
    }

    public function __destruct()
    {
        // Auto-send if nothing was sent yet (e.g. cs()->text('msg') where text() sends)
        // But skip if skipSend is set (limit/once/showIf prevented it)
        if (!$this->sent && !$this->skipSend && $this->type !== null) {
            $this->send();
        }
    }

    public function send($payload = null, ?string $type = null): self
    {
        if ($this->skipSend) {
            return $this;
        }
        if ($payload !== null) {
            $this->payload = is_array($payload) && isset($payload['values']) ? $payload : ['values' => [$this->serializer->serialize($payload)]];
        }
        if ($type !== null) {
            $this->type = $type ?: 'dump';
        }
        if ($this->type === null) {
            $this->type = 'dump';
        }
        if ($this->payload === null) {
            if ($this->type === 'dump') {
                $this->payload = ['values' => [$this->serializer->serialize(null)]];
            } else {
                return $this; // Can't send without payload for non-dump types
            }
        }
        $this->lastUuid = self::generateUuid();
        $this->meta['uuid'] = $this->lastUuid;
        $this->client->send($this->type, $this->payload, $this->meta);
        $this->sent = true;
        return $this;
    }

    private static function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    // Colors
    public function red(): self { return $this->color('red'); }
    public function green(): self { return $this->color('green'); }
    public function blue(): self { return $this->color('blue'); }
    public function yellow(): self { return $this->color('yellow'); }
    public function purple(): self { return $this->color('purple'); }
    public function gray(): self { return $this->color('gray'); }
    public function orange(): self { return $this->color('orange'); }
    public function black(): self { return $this->color('black'); }
    // LaraDumps-style aliases
    public function info(): self { return $this->color('blue'); }
    public function success(): self { return $this->color('green'); }
    public function danger(): self { return $this->color('red'); }
    public function warning(): self { return $this->color('orange'); }
    public function dark(): self { return $this->color('black'); }
    private function color(string $color): self
    {
        $this->meta['color'] = $color;
        $this->send();
        return $this;
    }

    // Sizes
    public function small(): self { return $this->size('small'); }
    public function large(): self { return $this->size('large'); }
    private function size(string $size): self
    {
        $this->meta['size'] = $size;
        $this->send();
        return $this;
    }

    // Label
    public function label(string $label): self
    {
        $this->meta['label'] = $label;
        $this->send();
        return $this;
    }

    /** LaraDumps: send without invoking/focusing the app (set meta for next send) */
    public function quiet(): self
    {
        $this->meta['quiet'] = true;
        return $this;
    }

    // Output formats
    public function json(...$values): self
    {
        $jsonStrings = [];
        foreach ($values as $v) {
            if (is_string($v)) {
                $jsonStrings[] = $v;
            } else {
                $jsonStrings[] = json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        $this->type = 'json';
        $this->payload = ['content' => implode("\n", $jsonStrings)];
        return $this->send();
    }

    public function toJson(...$values): self
    {
        $jsonStrings = [];
        foreach ($values as $v) {
            $jsonStrings[] = json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $this->type = 'json';
        $this->payload = ['content' => implode("\n", $jsonStrings)];
        return $this->send();
    }

    public function xml(string $xmlString): self
    {
        $this->type = 'xml';
        $this->payload = ['content' => $xmlString];
        return $this->send();
    }

    public function html(string $html): self
    {
        $this->type = 'html';
        $this->payload = ['content' => $html];
        return $this->send();
    }

    public function text(string $text): self
    {
        $this->type = 'markdown';
        $this->payload = ['content' => $text];
        return $this->send();
    }

    public function file(string $path): self
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            $this->type = 'log';
            $this->payload = ['level' => 'error', 'message' => "File not found: {$path}"];
        } else {
            $this->type = 'markdown';
            $this->payload = ['content' => $content];
            $this->meta['file_path'] = $path;
        }
        return $this->send();
    }

    public function image(string $pathOrUrl): self
    {
        $this->type = 'html';
        if (strpos($pathOrUrl, 'data:') === 0 || strpos($pathOrUrl, 'http://') === 0 || strpos($pathOrUrl, 'https://') === 0) {
            $src = $pathOrUrl;
        } else {
            $content = @file_get_contents($pathOrUrl);
            if ($content !== false) {
                $mime = mime_content_type($pathOrUrl) ?: 'image/png';
                $base64 = base64_encode($content);
                $src = "data:{$mime};base64,{$base64}";
            } else {
                $src = $pathOrUrl;
            }
        }
        $this->payload = ['content' => "<img src=\"{$src}\" alt=\"Image\" />"];
        return $this->send();
    }

    public function link(string $url, ?string $label = null): self
    {
        $this->type = 'html';
        $href = (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) ? $url : "https://{$url}";
        $text = $label ?? $url;
        $this->payload = ['content' => "<a href=\"{$href}\" target=\"_blank\">{$text}</a>"];
        return $this->send();
    }

    public function url(string $url, ?string $label = null): self
    {
        return $this->link($url, $label);
    }

    // Inspecting
    public function className($object): self
    {
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => is_object($object) ? get_class($object) : gettype($object)];
        return $this->send();
    }

    public function phpinfo(...$keys): self
    {
        if (empty($keys)) {
            ob_start();
            phpinfo();
            $info = ob_get_clean();
            $this->type = 'html';
            $this->payload = ['content' => $info];
        } else {
            $values = [];
            foreach ($keys as $key) {
                $values[$key] = ini_get($key);
            }
            $this->type = 'dump';
            $this->payload = ['values' => [$this->serializer->serialize($values)]];
        }
        return $this->send();
    }

    // Caller & trace
    public function caller(): self
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
        $caller = $trace[1] ?? null;
        if ($caller) {
            $this->type = 'log';
            $file = $caller['file'] ?? 'unknown';
            $line = $caller['line'] ?? 0;
            $func = ($caller['class'] ?? '') . ($caller['type'] ?? '') . ($caller['function'] ?? 'unknown');
            $this->payload = ['level' => 'info', 'message' => "{$file}:{$line} in {$func}"];
        }
        return $this->send();
    }

    public function backtrace(): self
    {
        return $this->trace();
    }

    public function trace(?string $label = null): self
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
        $this->type = 'trace';
        $this->payload = ['frames' => $frames];
        if ($label) $this->meta['label'] = $label;
        return $this->send();
    }

    // LaraDumps: time/stopTime – measure execution time between two calls
    private static $timeRefs = [];
    public function time(string $reference): self
    {
        self::$timeRefs[$reference] = microtime(true);
        return $this;
    }

    public function stopTime(string $reference): self
    {
        $start = self::$timeRefs[$reference] ?? null;
        if ($start === null) {
            $this->type = 'log';
            $this->payload = ['level' => 'warning', 'message' => "No start time for reference: {$reference}"];
            return $this->send();
        }
        $duration = (microtime(true) - $start) * 1000;
        unset(self::$timeRefs[$reference]);
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => sprintf('%s: %.2f ms', $reference, $duration)];
        $this->meta['label'] = 'Time';
        return $this->send();
    }

    // Measuring & counting
    private static $counters = [];
    public function count(?string $name = null): self
    {
        $key = $name ?? '__default';
        self::$counters[$key] = (self::$counters[$key] ?? 0) + 1;
        $this->type = 'log';
        $label = $name ? "Count ({$name})" : 'Count';
        $this->payload = ['level' => 'info', 'message' => (string)self::$counters[$key]];
        $this->meta['label'] = $label;
        return $this->send();
    }

    public function counterValue(?string $name = null): int
    {
        $key = $name ?? '__default';
        return self::$counters[$key] ?? 0;
    }

    private static $lastMeasure = null;
    public function measure(?callable $callable = null): self
    {
        $now = microtime(true);
        $mem = memory_get_usage(true);
        if ($callable !== null) {
            $startTime = $now;
            $startMem = $mem;
            try {
                $result = $callable();
            } finally {
                $endTime = microtime(true);
                $endMem = memory_get_usage(true);
                $duration = ($endTime - $startTime) * 1000;
                $memUsed = $endMem - $startMem;
                $this->type = 'log';
                $this->payload = ['level' => 'info', 'message' => sprintf('Duration: %.2f ms, Memory: %s', $duration, $this->formatBytes($memUsed))];
                $this->meta['label'] = 'Measure';
                $this->send();
            }
            return $this;
        }
        if (self::$lastMeasure !== null) {
            $duration = ($now - self::$lastMeasure['time']) * 1000;
            $memDiff = $mem - self::$lastMeasure['memory'];
            $this->type = 'log';
            $this->payload = ['level' => 'info', 'message' => sprintf('Duration: %.2f ms, Memory: %s', $duration, $this->formatBytes($memDiff))];
            $this->meta['label'] = 'Measure';
        }
        self::$lastMeasure = ['time' => $now, 'memory' => $mem];
        return $this->send();
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, 2) . ' ' . $units[$pow];
    }

    // Limiting
    private static $limitCounters = [];
    public function limit(int $max): self
    {
        $key = spl_object_hash($this);
        self::$limitCounters[$key] = (self::$limitCounters[$key] ?? 0) + 1;
        if (self::$limitCounters[$key] > $max) {
            $this->skipSend = true;
        }
        return $this;
    }

    private static $onceSent = [];
    public function once(...$args): self
    {
        $key = md5(serialize($args) . serialize($this->type) . serialize($this->payload));
        if (isset(self::$onceSent[$key])) {
            $this->skipSend = true;
            return $this;
        }
        self::$onceSent[$key] = true;
        if (!empty($args)) {
            $values = [];
            foreach ($args as $v) {
                $values[] = $this->serializer->serialize($v);
            }
            $this->type = 'dump';
            $this->payload = ['values' => $values];
        }
        return $this;
    }

    // Conditional
    public function showIf($condition): self
    {
        $shouldShow = is_callable($condition) ? $condition() : (bool)$condition;
        if (!$shouldShow) {
            $this->skipSend = true;
        }
        return $this;
    }

    public function if($condition, ?callable $callback = null): self
    {
        $shouldExecute = is_callable($condition) ? $condition() : (bool)$condition;
        if (!$shouldExecute) {
            return $this;
        }
        if ($callback !== null) {
            $callback($this);
        }
        return $this;
    }

    // Exceptions
    public function exception(\Throwable $e): self
    {
        $this->type = 'log';
        $this->payload = [
            'level' => 'error',
            'message' => $e->getMessage(),
            'exception' => [
                'class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ],
        ];
        return $this->send();
    }

    // Execution control
    public function pause(): self
    {
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => 'Execution paused'];
        $this->send();
        // Note: Actual pause would require desktop app support
        return $this;
    }

    public function die(): self
    {
        $this->send();
        exit(1);
    }

    // Flow helpers
    public function pass($value)
    {
        $this->send($value);
        return $value;
    }

    // LaraDumps: validate and display JSON string
    public function isJson(): self
    {
        $str = null;
        if ($this->type === 'dump' && isset($this->payload['values'][0])) {
            $v = $this->payload['values'][0];
            if (is_array($v) && isset($v['type']) && $v['type'] === 'string') {
                $str = $v['value'] ?? '';
            }
        }
        if ($str === null) {
            $this->type = 'log';
            $this->payload = ['level' => 'warning', 'message' => 'isJson() expects a string dump'];
            return $this->send();
        }
        $decoded = json_decode($str, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->type = 'log';
            $this->payload = ['level' => 'error', 'message' => 'Invalid JSON: ' . json_last_error_msg()];
            return $this->send();
        }
        $this->type = 'json';
        $this->payload = ['content' => json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
        return $this->send();
    }

    // LaraDumps: verify string contains substring (chain after ds($string))
    public function contains(string $needle, bool $caseSensitive = false, bool $wholeWord = false): self
    {
        $haystack = null;
        if ($this->type === 'dump' && isset($this->payload['values'][0])) {
            $v = $this->payload['values'][0];
            if (is_array($v) && isset($v['type']) && $v['type'] === 'string') {
                $haystack = $v['value'] ?? '';
            }
        }
        if ($haystack === null) {
            $this->type = 'log';
            $this->payload = ['level' => 'warning', 'message' => 'contains() expects a string dump'];
            return $this->send();
        }
        if (!$caseSensitive) {
            $subject = mb_strtolower($haystack);
            $search = mb_strtolower($needle);
        } else {
            $subject = $haystack;
            $search = $needle;
        }
        $found = $wholeWord
            ? (bool) preg_match('/\b' . preg_quote($search, '/') . '\b/u', $subject)
            : (strpos($subject, $search) !== false);
        $this->type = 'log';
        $this->payload = [
            'level' => $found ? 'info' : 'warning',
            'message' => $found ? "Contains: \"{$needle}\"" : "Does not contain: \"{$needle}\"",
        ];
        $this->meta['label'] = 'Contains';
        return $this->send();
    }

    // LaraDumps: benchmark closures and dump results (time, result, fastest)
    public function benchmark($first = null, ...$rest): self
    {
        $callables = is_array($first) ? $first : array_merge([$first], $rest);
        $results = [];
        $fastest = PHP_FLOAT_MAX;
        foreach ($callables as $label => $callable) {
            if (!is_callable($callable)) {
                continue;
            }
            $key = is_string($label) ? $label : 'Closure #' . (count($results) + 1);
            $start = microtime(true);
            try {
                $result = $callable();
            } catch (\Throwable $e) {
                $results[$key] = ['time_ms' => 0, 'result' => 'Exception: ' . $e->getMessage(), 'fastest' => false];
                continue;
            }
            $timeMs = (microtime(true) - $start) * 1000;
            if ($timeMs < $fastest) {
                $fastest = $timeMs;
            }
            $results[$key] = [
                'time_ms' => round($timeMs, 2),
                'result' => is_scalar($result) ? $result : gettype($result),
                'fastest' => false,
            ];
        }
        foreach ($results as $k => $r) {
            if ($r['time_ms'] > 0 && abs($r['time_ms'] - $fastest) < 0.01) {
                $results[$k]['fastest'] = true;
            }
        }
        $this->type = 'table';
        $rows = [];
        foreach ($results as $label => $r) {
            $rows[] = ['Label' => $label, 'Time (ms)' => $r['time_ms'], 'Result' => $r['result'], 'Fastest' => $r['fastest'] ? '✓' : ''];
        }
        $serialized = [];
        foreach ($rows as $row) {
            $rowData = [];
            foreach ($row as $k => $v) {
                $rowData[(string) $k] = $this->serializer->serialize($v);
            }
            $serialized[] = $rowData;
        }
        $this->payload = ['data' => $serialized];
        $this->meta['label'] = 'Benchmark';
        return $this->send();
    }

    // Table
    public function table(array $data, ?string $label = null): self
    {
        $serialized = [];
        foreach ($data as $row) {
            if (is_array($row) || is_object($row)) {
                $rowData = [];
                foreach ($row as $k => $v) {
                    $rowData[(string) $k] = $this->serializer->serialize($v);
                }
                $serialized[] = $rowData;
            } else {
                $serialized[] = $this->serializer->serialize($row);
            }
        }
        $this->type = 'table';
        $this->payload = ['data' => $serialized];
        if ($label) $this->meta['label'] = $label;
        return $this->send();
    }

    // Enable/disable (affects global client)
    public function enable(): self
    {
        $this->client->setEnabled(true);
        return $this;
    }

    public function disable(): self
    {
        $this->client->setEnabled(false);
        return $this;
    }

    public function enabled(): bool
    {
        return $this->client->isEnabled();
    }

    public function disabled(): bool
    {
        return !$this->client->isEnabled();
    }

    // Raw output (no fancy formatting)
    public function raw($value): self
    {
        $this->type = 'dump';
        $this->payload = ['values' => [$this->serializer->serialize($value)], 'raw' => true];
        $this->meta['raw'] = true;
        return $this->send();
    }

    // Separator
    public function separator(): self
    {
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => '──────────────'];
        $this->meta['label'] = 'Separator';
        return $this->send();
    }

    // Hide (show collapsed) – app may style accordingly
    public function hide(): self
    {
        $this->meta['collapsed'] = true;
        $this->send();
        return $this;
    }

    // Notify / confetti – send as special types (app can show notification or no-op)
    public function notify(string $message): self
    {
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => $message, 'notify' => true];
        return $this->send();
    }

    public function confetti(): self
    {
        $this->type = 'log';
        $this->payload = ['level' => 'info', 'message' => '🎉', 'confetti' => true];
        return $this->send();
    }

    // Screen / app control – send as control types (app may implement)
    public function clearScreen(): self
    {
        $this->client->sendRaw(['type' => 'codeseer_clear_screen']);
        return $this;
    }

    /** LaraDumps: clear all dumps from all screens */
    public function clear(): self
    {
        return $this->clearAll();
    }

    public function clearAll(): self
    {
        $this->client->sendRaw(['type' => 'codeseer_clear_all']);
        return $this;
    }

    public function newScreen(?string $title = null): self
    {
        $this->client->sendRaw(['type' => 'codeseer_new_screen', 'payload' => ['title' => $title ?? '']]);
        return $this;
    }

    /** LaraDumps: send dump to a specific screen by name */
    public function toScreen(string $name): self
    {
        $this->meta['screen'] = $name;
        return $this->send();
    }

    /** Alias for toScreen() */
    public function s(string $name): self
    {
        return $this->toScreen($name);
    }

    public function showApp(): self
    {
        $this->client->sendRaw(['type' => 'codeseer_show_app']);
        return $this;
    }

    public function hideApp(): self
    {
        $this->client->sendRaw(['type' => 'codeseer_hide_app']);
        return $this;
    }

    // Rate limiter
    public function rateLimiter(): CodeSeerRateLimiter
    {
        return new CodeSeerRateLimiter($this->client);
    }

    // Carbon instances (if Carbon is available)
    public function carbon($carbon): self
    {
        if (is_object($carbon) && method_exists($carbon, 'format')) {
            $this->type = 'log';
            $this->payload = ['level' => 'info', 'message' => $carbon->format('Y-m-d H:i:s T')];
            $this->meta['label'] = 'Carbon';
        } else {
            $this->type = 'dump';
            $this->payload = ['values' => [$this->serializer->serialize($carbon)]];
        }
        return $this->send();
    }

    // Catch exceptions in a callable
    public function catch($callable, $handlers = []): self
    {
        try {
            $result = $callable();
            $this->type = 'dump';
            $this->payload = ['values' => [$this->serializer->serialize($result)]];
            $this->send();
        } catch (\Throwable $e) {
            $this->exception($e);
            foreach ((array) $handlers as $handler) {
                if ($handler instanceof \Closure && (new \ReflectionFunction($handler))->getParameters()[0]->getClass() && is_a($e, (string) (new \ReflectionFunction($handler))->getParameters()[0]->getType())) {
                    $handler($e);
                    return $this;
                }
                if (is_string($handler) && is_a($e, $handler)) {
                    return $this;
                }
            }
            throw $e;
        }
        return $this;
    }

    // Invade: access private/protected properties and methods
    public function invade($object): CodeSeerInvade
    {
        return new CodeSeerInvade($object, $this->client, $this->serializer);
    }

    // Instance methods: remove, update (send new content)
    public function remove(): self
    {
        if ($this->lastUuid !== null) {
            $this->client->sendRaw(['type' => 'codeseer_remove', 'uuid' => $this->lastUuid]);
        }
        return $this;
    }

    public function removeWhen($condition): self
    {
        $shouldRemove = is_callable($condition) ? $condition() : (bool) $condition;
        if ($shouldRemove && $this->lastUuid !== null) {
            $this->client->sendRaw(['type' => 'codeseer_remove', 'uuid' => $this->lastUuid]);
        }
        return $this;
    }

    public function removeIf($condition): self
    {
        return $this->removeWhen($condition);
    }
}

/** @internal Rate limiter for CodeSeer */
final class CodeSeerRateLimiter
{
    private CodeSeerGlobal_Client $client;
    private static int $maxCalls = 0;
    private static int $callsSent = 0;
    private static float $perSecondMax = 0;
    private static array $perSecondTimestamps = [];

    public function __construct(CodeSeerGlobal_Client $client)
    {
        $this->client = $client;
    }

    public function max(int $max): self
    {
        self::$maxCalls = $max;
        self::$callsSent = 0;
        return $this;
    }

    public function perSecond(int $max): self
    {
        self::$perSecondMax = (float) $max;
        self::$perSecondTimestamps = [];
        return $this;
    }

    public function clear(): self
    {
        self::$maxCalls = 0;
        self::$callsSent = 0;
        self::$perSecondMax = 0;
        self::$perSecondTimestamps = [];
        return $this;
    }

    public function check(): bool
    {
        if (self::$maxCalls > 0) {
            self::$callsSent++;
            if (self::$callsSent > self::$maxCalls) {
                return false;
            }
        }
        if (self::$perSecondMax > 0) {
            $now = microtime(true);
            self::$perSecondTimestamps[] = $now;
            self::$perSecondTimestamps = array_filter(self::$perSecondTimestamps, fn ($t) => $now - $t < 1);
            if (count(self::$perSecondTimestamps) > self::$perSecondMax) {
                return false;
            }
        }
        return true;
    }
}

/** @internal Invade: expose private/protected via Reflection */
final class CodeSeerInvade
{
    private $object;
    private CodeSeerGlobal_Client $client;
    private CodeSeerGlobal_PayloadSerializer $serializer;

    public function __construct($object, CodeSeerGlobal_Client $client, CodeSeerGlobal_PayloadSerializer $serializer)
    {
        $this->object = $object;
        $this->client = $client;
        $this->serializer = $serializer;
    }

    public function __get(string $name)
    {
        $ref = new \ReflectionClass($this->object);
        if ($ref->hasProperty($name)) {
            $prop = $ref->getProperty($name);
            $prop->setAccessible(true);
            $value = $prop->getValue($this->object);
            $this->client->send('dump', ['values' => [$this->serializer->serialize($value)]], ['label' => "invade->{$name}"]);
            return $value;
        }
        return null;
    }

    public function __call(string $name, array $args)
    {
        $ref = new \ReflectionClass($this->object);
        if ($ref->hasMethod($name)) {
            $method = $ref->getMethod($name);
            $method->setAccessible(true);
            $value = $method->invokeArgs($this->object, $args);
            $this->client->send('dump', ['values' => [$this->serializer->serialize($value)]], ['label' => "invade->{$name}()"]);
            return $value;
        }
        return null;
    }
}

$GLOBALS['__codeseer_global_client'] = null;
$GLOBALS['__codeseer_global_serializer'] = null;

function codeseer_global_client(): CodeSeerGlobal_Client
{
    if (!isset($GLOBALS['__codeseer_global_client']) || $GLOBALS['__codeseer_global_client'] === null) {
        $GLOBALS['__codeseer_global_client'] = new CodeSeerGlobal_Client();
    }
    return $GLOBALS['__codeseer_global_client'];
}

function codeseer_global_serializer(): CodeSeerGlobal_PayloadSerializer
{
    if (!isset($GLOBALS['__codeseer_global_serializer']) || $GLOBALS['__codeseer_global_serializer'] === null) {
        $GLOBALS['__codeseer_global_serializer'] = new CodeSeerGlobal_PayloadSerializer();
    }
    return $GLOBALS['__codeseer_global_serializer'];
}

function cs(...$vars): CodeSeer
{
    $client = codeseer_global_client();
    $serializer = codeseer_global_serializer();
    $cs = new CodeSeer($client, $serializer);
    if (count($vars) === 0) {
        $cs->type = 'dump';
        $cs->payload = null; // Will be set to null dump in send()
    } else {
        $values = [];
        foreach ($vars as $v) {
            $values[] = $serializer->serialize($v);
        }
        $cs->type = 'dump';
        $cs->payload = ['values' => $values];
        // Send immediately for backward compatibility (cs('hello') should just work)
        $cs->send();
    }
    return $cs;
}

function ds(...$vars): CodeSeer
{
    return cs(...$vars);
}

function codeseer_dump(...$vars): CodeSeer
{
    return cs(...$vars);
}

function dd(...$vars): void
{
    cs(...$vars)->die();
}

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
    codeseer_global_client()->send('trace', ['frames' => $frames], $label ? ['label' => $label] : []);
}

function codeseer_log(string $message, string $level = 'info'): void
{
    codeseer_global_client()->send('log', ['message' => $message, 'level' => $level]);
}

function codeseer_table(array $data, ?string $label = null): CodeSeer
{
    $client = codeseer_global_client();
    $serializer = codeseer_global_serializer();
    $cs = new CodeSeer($client, $serializer);
    return $cs->table($data, $label);
}

/** LaraDumps: dump and die (alias of dd) */
function dsd(...$vars): void
{
    dd(...$vars);
}

/** LaraDumps: quiet dump – send without invoking/focusing the app */
function dsq(...$vars): void
{
    $serializer = codeseer_global_serializer();
    $values = empty($vars) ? [$serializer->serialize(null)] : array_map([$serializer, 'serialize'], $vars);
    codeseer_global_client()->send('dump', ['values' => $values], ['quiet' => true]);
}

// Additional helper functions for common patterns
function rd(...$vars): void
{
    dd(...$vars);
}
