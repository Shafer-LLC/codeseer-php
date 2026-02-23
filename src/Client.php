<?php

declare(strict_types=1);

namespace CodeSeer\Debug;

/**
 * Sends payloads to the CodeSeer desktop app via TCP (NDJSON).
 */
final class Client
{
    private const DEFAULT_HOST = '127.0.0.1';
    private const DEFAULT_PORT = 23523;

    private static ?self $instance = null;

    private string $host;
    private int $port;
    private bool $enabled;
    private bool $usePayloadFormat;
    private PayloadSerializer $serializer;

    public function __construct(
        ?string $host = null,
        ?int $port = null,
        ?bool $enabled = null,
        ?bool $usePayloadFormat = null
    ) {
        $this->host = $host ?? (getenv('CODESEER_HOST') ?: self::DEFAULT_HOST);
        $this->port = (int) ($port ?? getenv('CODESEER_PORT') ?: self::DEFAULT_PORT);
        $this->enabled = $enabled ?? (getenv('CODESEER_ENABLED') !== '0');
        $this->usePayloadFormat = $usePayloadFormat ?? (getenv('CODESEER_USE_PAYLOAD_FORMAT') === '1' || getenv('CODESEER_USE_PAYLOAD_FORMAT') === 'true');
        $this->serializer = new PayloadSerializer();
    }

    /**
     * Set the global client instance (e.g. from Laravel config). When set, codeseer_client() returns this.
     */
    public static function setInstance(?self $client): void
    {
        self::$instance = $client;
    }

    /**
     * Get the global client instance if one was set (e.g. by Laravel).
     */
    public static function getInstance(): ?self
    {
        return self::$instance;
    }

    /**
     * Use payload envelope for send() calls (uuid + payloads[] + origin per payload).
     */
    public function setUsePayloadFormat(bool $use): void
    {
        $this->usePayloadFormat = $use;
    }

    public function getUsePayloadFormat(): bool
    {
        return $this->usePayloadFormat;
    }

    public function send(string $type, $payload, array $meta = []): void
    {
        if (!$this->enabled) {
            return;
        }

        if ($this->usePayloadFormat) {
            $this->sendAsPayloadEnvelope($type, $payload, $meta);
            return;
        }

        $message = [
            'uuid' => $this->generateUuid(),
            'type' => $type,
            'payload' => $payload,
            'meta' => array_merge([
                'file' => $this->getCallerFile(),
                'line' => $this->getCallerLine(),
                'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('c'),
                'label' => null,
            ], $meta),
        ];

        $this->sendRaw($message);
    }

    /**
     * Wrap a single send() as a payload envelope with one payload.
     */
    private function sendAsPayloadEnvelope(string $type, $payload, array $meta): void
    {
        $content = \is_array($payload) ? $payload : ['value' => $payload];
        $this->sendPayloads(
            [['type' => $type, 'content' => $content]],
            array_merge(['label' => $meta['label'] ?? null], $meta)
        );
    }

    /**
     * Send a payload envelope (uuid, payloads[], meta with origin per payload).
     *
     * @param array<int, array{type: string, content: array<mixed>, origin?: array{file?: string, line_number?: int, line?: int, function_name?: string, hostname?: string}}> $payloads
     * @param array<string, mixed> $meta Top-level meta (e.g. php_version)
     * @param string|null $uuid Optional UUID v4; generated if not provided
     */
    public function sendPayloads(array $payloads, array $meta = [], ?string $uuid = null): void
    {
        if (!$this->enabled || empty($payloads)) {
            return;
        }

        $defaultOrigin = [
            'file' => $this->getCallerFile(),
            'line_number' => $this->getCallerLine(),
            'function_name' => $this->getCallerFunction(),
            'hostname' => gethostname() ?: null,
        ];

        $normalized = [];
        foreach ($payloads as $p) {
            $origin = array_merge($defaultOrigin, $p['origin'] ?? []);
            if (isset($p['origin']['line']) && !isset($origin['line_number'])) {
                $origin['line_number'] = $p['origin']['line'];
            }
            $normalized[] = [
                'type' => $p['type'] ?? 'custom',
                'content' => $p['content'] ?? [],
                'origin' => $origin,
            ];
        }

        $message = [
            'uuid' => $uuid ?? $this->generateUuid(),
            'payloads' => $normalized,
            'meta' => array_merge([
                'php_version' => PHP_VERSION,
                'php_version_id' => \PHP_VERSION_ID,
                'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('c'),
            ], $meta),
        ];

        $this->sendRaw($message);
    }

    private function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return sprintf(
            '%08s-%04s-%04s-%04s-%012s',
            bin2hex(substr($bytes, 0, 4)),
            bin2hex(substr($bytes, 4, 2)),
            bin2hex(substr($bytes, 6, 2)),
            bin2hex(substr($bytes, 8, 2)),
            bin2hex(substr($bytes, 10, 6))
        );
    }

    private function getCallerFunction(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && strpos($file, 'codeseer') === false) {
                return $frame['function'] ?? '';
            }
        }

        return '';
    }

    public function sendRaw(array $message): void
    {
        if (!$this->enabled) {
            return;
        }

        $json = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $line = $json . "\n";

        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 0.1);
        if ($socket === false) {
            return; // Desktop app not running – fail silently
        }

        @fwrite($socket, $line);
        @fclose($socket);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Enable or disable sending (e.g. enable in production when needed).
     */
    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    private function getCallerFile(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && strpos($file, 'codeseer') === false) {
                return $file;
            }
        }
        return '';
    }

    private function getCallerLine(): int
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== '' && strpos($file, 'codeseer') === false) {
                return (int) ($frame['line'] ?? 0);
            }
        }
        return 0;
    }
}
