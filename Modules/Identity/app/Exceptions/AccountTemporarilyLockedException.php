<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use App\Exceptions\DomainException;

class AccountTemporarilyLockedException extends DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct(sprintf(
            'Too many failed login attempts. Try again in %d seconds.',
            $retryAfterSeconds,
        ));
    }

    public function status(): int
    {
        return 429;
    }
}
