<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use App\Runtime\Database\PdoPoolInterface;
use PDO;
use RuntimeException;

final readonly class MigrationRunner
{
    public function __construct(
        private PdoPoolInterface $pool,
        private string $migrationsPath,
    ) {
    }

    /**
     * @return list<string> Executed migration filenames
     */
    public function migrate(): array
    {
        return $this->pool->withConnection(function (PDO $pdo): array {
            $pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS schema_migrations (
                    version VARCHAR(120) NOT NULL PRIMARY KEY,
                    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

            $stmt = $pdo->query('SELECT version FROM schema_migrations');
            /** @var list<string> $applied */
            $applied = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            $appliedMap = array_flip($applied);

            $files = glob(rtrim($this->migrationsPath, '/') . '/*.sql');
            if ($files === false) {
                return [];
            }
            sort($files);

            $executed = [];
            foreach ($files as $file) {
                $version = basename($file);
                if (isset($appliedMap[$version])) {
                    continue;
                }

                $sql = file_get_contents($file);
                if ($sql === false) {
                    throw new RuntimeException(sprintf('Unable to read migration file "%s".', $file));
                }

                $pdo->exec($sql);
                $insert = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
                $insert->execute(['version' => $version]);
                $executed[] = $version;
            }

            return $executed;
        });
    }
}
