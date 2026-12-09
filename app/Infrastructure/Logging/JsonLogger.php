<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

final class JsonLogger extends AbstractLogger
{
    private const array LEVEL_WEIGHT = [
        LogLevel::DEBUG => 100,
        LogLevel::INFO => 200,
        LogLevel::NOTICE => 250,
        LogLevel::WARNING => 300,
        LogLevel::ERROR => 400,
        LogLevel::CRITICAL => 500,
        LogLevel::ALERT => 550,
        LogLevel::EMERGENCY => 600,
    ];

    private readonly int $minWeight;

    public function __construct(
        string $minLevel = LogLevel::INFO,
        private readonly string $stream = 'php://stdout',
        private readonly bool $silent = false,
    ) {
        $normalized = strtolower($minLevel);
        $this->minWeight = self::LEVEL_WEIGHT[$normalized] ?? self::LEVEL_WEIGHT[LogLevel::INFO];
    }

    /**
     * @param mixed $level
     * @param array<mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($this->silent) {
            return;
        }

        $levelStr = is_string($level) ? strtolower($level) : LogLevel::INFO;
        $weight = self::LEVEL_WEIGHT[$levelStr] ?? self::LEVEL_WEIGHT[LogLevel::INFO];

        if ($weight < $this->minWeight) {
            return;
        }

        $record = [
            'ts' => gmdate('Y-m-d\TH:i:s.v\Z'),
            'level' => $levelStr,
            'message' => (string) $message,
            'pid' => getmypid() ?: 0,
        ];

        if ($context !== []) {
            $record['context'] = $context;
        }

        $encoded = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }

        file_put_contents($this->stream, $encoded . "\n", FILE_APPEND);
    }
}
