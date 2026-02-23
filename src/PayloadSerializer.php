<?php

declare(strict_types=1);

namespace CodeSeer\Debug;

/**
 * Serializes PHP values into a safe structure for the desktop app (depth/length limits).
 */
final class PayloadSerializer
{
    private int $maxDepth;
    private int $maxStringLength;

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

        if (is_null($value)) {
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
            } catch (\Throwable $e) {
                return ['type' => 'object', 'class' => $class, 'value' => null, 'error' => $e->getMessage()];
            }
        }
        if (is_resource($value)) {
            return ['type' => 'resource', 'value' => get_resource_type($value)];
        }

        return ['type' => 'unknown', 'value' => null];
    }
}
