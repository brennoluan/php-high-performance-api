<?php

declare(strict_types=1);

namespace App\Runtime\Database;

use App\Core\Contracts\ConnectionPoolInterface;
use PDO;

/**
 * @extends ConnectionPoolInterface<PDO>
 */
interface PdoPoolInterface extends ConnectionPoolInterface
{
}
