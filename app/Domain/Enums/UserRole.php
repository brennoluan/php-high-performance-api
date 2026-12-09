<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum UserRole: string
{
    case USER = 'user';
    case ADMIN = 'admin';
}
