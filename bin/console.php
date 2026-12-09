#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Core\Container\Container;
use App\Infrastructure\Database\DatabaseManager;
use App\Infrastructure\Database\MigrationRunner;
use App\Infrastructure\Security\PasswordHasher;
use App\Runtime\Database\PdoPoolInterface;
use Database\Seeders\DatabaseSeeder;

require dirname(__DIR__) . '/vendor/autoload.php';

// Console commands execute synchronously outside an OpenSwoole coroutine loop
$_ENV['APP_RUNTIME'] = 'cli';
putenv('APP_RUNTIME=cli');

/** @var callable(): Container $buildContainer */
$buildContainer = require dirname(__DIR__) . '/bootstrap/container.php';
$container = $buildContainer();

$command = $argv[1] ?? 'help';

switch ($command) {
    case 'migrate':
        $runner = new MigrationRunner(
            $container->make(PdoPoolInterface::class),
            dirname(__DIR__) . '/database/migrations',
        );
        $executed = $runner->migrate();
        if ($executed === []) {
            echo "Database schema is up to date.\n";
        } else {
            foreach ($executed as $version) {
                echo "Migrated: {$version}\n";
            }
        }
        break;

    case 'seed':
        require_once dirname(__DIR__) . '/database/seeders/DatabaseSeeder.php';
        $seeder = new DatabaseSeeder(
            $container->make(DatabaseManager::class),
            $container->make(PasswordHasher::class),
        );
        $counts = $seeder->run();
        echo sprintf(
            "Seed complete: users=%d, products=%d, orders=%d\n",
            $counts['users'],
            $counts['products'],
            $counts['orders'],
        );
        break;

    case 'health':
        $db = $container->make(DatabaseManager::class);
        $ok = $db->ping();
        echo $ok ? "DB: OK\n" : "DB: FAILED\n";
        exit($ok ? 0 : 1);

    default:
        echo "Usage: php bin/console.php [migrate|seed|health]\n";
        exit($command === 'help' ? 0 : 1);
}
