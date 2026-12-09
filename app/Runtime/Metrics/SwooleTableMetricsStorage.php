<?php

declare(strict_types=1);

namespace App\Runtime\Metrics;

use OpenSwoole\Table;
use RuntimeException;

/**
 * Multi-worker safe Prometheus metrics storage backed by OpenSwoole\Table shared memory.
 *
 * Uses xxh128 (32 hex chars) as the Table row key to stay strictly under OpenSwoole's
 * 63-byte row key limit while storing the full metric sample key in a dedicated column.
 * Values are stored as scaled 64-bit integers (micro-units, scale 1e6) for exact atomic
 * integer increments across worker processes without floating-point accumulation drift.
 *
 * Must be instantiated in the Master process before OpenSwoole\Http\Server::start().
 */
final class SwooleTableMetricsStorage implements MetricsStorageInterface
{
    private const int SCALE = 1_000_000;

    private readonly Table $table;

    public function __construct(int $capacity = 8192)
    {
        $table = new Table($capacity);
        $table->column('metric_key', Table::TYPE_STRING, 256);
        $table->column('value', Table::TYPE_INT, 8);

        if (!$table->create()) {
            throw new RuntimeException('Failed to allocate OpenSwoole\Table shared memory for metrics.');
        }

        $this->table = $table;
    }

    public function increment(string $key, float $delta = 1.0): void
    {
        $hash = $this->hashKey($key);
        $scaled = (int) round($delta * self::SCALE);

        if (!$this->table->exists($hash)) {
            $this->table->set($hash, [
                'metric_key' => substr($key, 0, 255),
                'value' => $scaled,
            ]);

            return;
        }

        if ($scaled !== 0) {
            $this->table->incr($hash, 'value', $scaled);
        }
    }

    public function set(string $key, float $value): void
    {
        $hash = $this->hashKey($key);
        $this->table->set($hash, [
            'metric_key' => substr($key, 0, 255),
            'value' => (int) round($value * self::SCALE),
        ]);
    }

    public function get(string $key): float
    {
        $hash = $this->hashKey($key);
        $value = $this->table->get($hash, 'value');

        return is_int($value) || is_float($value) ? ((float) $value) / self::SCALE : 0.0;
    }

    public function all(): array
    {
        $result = [];

        /** @var array{metric_key: string, value: int|float} $row */
        foreach ($this->table as $row) {
            if ($row['metric_key'] !== '') {
                $result[$row['metric_key']] = ((float) $row['value']) / self::SCALE;
            }
        }

        return $result;
    }

    public function rowCount(): int
    {
        return $this->table->count();
    }

    private function hashKey(string $key): string
    {
        return hash('xxh128', $key);
    }
}
