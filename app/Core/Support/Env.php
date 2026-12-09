<?php

declare(strict_types=1);

namespace App\Core\Support;

final class Env
{
    public static function string(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || !is_scalar($value)) {
            return $default;
        }

        $str = trim((string) $value);

        return $str === '' ? $default : $str;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::string($key, (string) $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function float(string $key, float $default = 0.0): float
    {
        $value = self::string($key, (string) $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = strtolower(self::string($key, $default ? 'true' : 'false'));

        return match ($value) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    /**
     * Load a .env file into $_ENV without overriding already-set environment variables.
     */
    public static function loadFile(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }

            $name = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));

            if ($name === '' || getenv($name) !== false || isset($_ENV[$name])) {
                continue;
            }

            if (
                strlen($val) >= 2
                && (
                    ($val[0] === '"' && $val[-1] === '"')
                    || ($val[0] === "'" && $val[-1] === "'")
                )
            ) {
                $val = substr($val, 1, -1);
            }

            $_ENV[$name] = $val;
            putenv(sprintf('%s=%s', $name, $val));
        }
    }
}
