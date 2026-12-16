<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Support;

use Martive\EInvoiceLaravel\ConfigurationException;

/**
 * Reads one value of the "einvoice" configuration with the type it must
 * have. A missing key or null gives the default; a value of the wrong type
 * throws, naming the key, instead of failing later somewhere else.
 *
 * Laravel merges a published configuration file with the package's only at
 * the top level, so nested keys can be missing: every caller passes the
 * default.
 *
 * @internal
 */
final readonly class Settings
{
    /** @param array<array-key, mixed> $values */
    public function __construct(
        private array $values,
        /** The path of these values, for messages, e.g. "einvoice.sapi". */
        private string $path,
    ) {}

    public function section(string $key): self
    {
        return new self($this->array($key), $this->path . '.' . $key);
    }

    public function int(string $key, int $default, int $min = \PHP_INT_MIN): int
    {
        $value = $this->values[$key] ?? $default;
        if (\is_string($value) && \preg_match('/^-?\d+$/', $value) === 1) {
            // From env(), which gives strings.
            $value = (int) $value;
        }
        if (!\is_int($value)) {
            throw $this->unexpected($key, 'an integer', $value);
        }
        if ($value < $min) {
            throw new ConfigurationException(\sprintf('The option "%s.%s" must be at least %d, %d given.', $this->path, $key, $min, $value));
        }

        return $value;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->values[$key] ?? $default;

        return \is_bool($value) ? $value : throw $this->unexpected($key, 'a boolean', $value);
    }

    public function string(string $key, string $default): string
    {
        $value = $this->values[$key] ?? $default;

        return \is_string($value) ? $value : throw $this->unexpected($key, 'a string', $value);
    }

    /** null and "" both mean "not set". */
    public function nullableString(string $key): ?string
    {
        $value = $this->values[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }

        return \is_string($value) ? $value : throw $this->unexpected($key, 'a string or null', $value);
    }

    /** @return array<array-key, mixed> */
    public function array(string $key): array
    {
        $value = $this->values[$key] ?? [];

        return \is_array($value) ? $value : throw $this->unexpected($key, 'an array', $value);
    }

    /** @return array<string, string> */
    public function stringMap(string $key): array
    {
        $map = [];
        foreach ($this->array($key) as $name => $value) {
            if (!\is_string($name) || !\is_string($value)) {
                throw $this->unexpected($key, 'an array of strings keyed by strings', $value);
            }
            $map[$name] = $value;
        }

        return $map;
    }

    /** @return list<string> */
    public function stringList(string $key): array
    {
        $list = [];
        foreach ($this->array($key) as $value) {
            $list[] = \is_string($value) ? $value : throw $this->unexpected($key, 'a list of strings', $value);
        }

        return $list;
    }

    public function path(): string
    {
        return $this->path;
    }

    private function unexpected(string $key, string $expected, mixed $value): ConfigurationException
    {
        return new ConfigurationException(\sprintf('The option "%s.%s" must be %s, %s given.', $this->path, $key, $expected, \get_debug_type($value)));
    }
}
