<?php

declare(strict_types=1);

namespace App\Runtime\Swoole;

use App\Core\Support\Config;
use OpenSwoole\Coroutine;
use OpenSwoole\Runtime;

final readonly class RuntimeHooks
{
    public static function enable(Config $config): void
    {
        Runtime::enableCoroutine(true, Runtime::HOOK_ALL);

        $options = [
            'max_coroutine' => $config->int('swoole.max_coroutine', 3000),
            'hook_flags' => Runtime::HOOK_ALL,
        ];

        if ($config->bool('swoole.use_fiber_context', false)) {
            $options['use_fiber_context'] = true;
        }

        Coroutine::set($options);
    }
}
