<?php

declare(strict_types=1);

namespace App\Runtime\Redis;

use App\Core\Contracts\ConnectionPoolInterface;
use Redis;

/**
 * @extends ConnectionPoolInterface<Redis>
 */
interface RedisPoolInterface extends ConnectionPoolInterface
{
}
