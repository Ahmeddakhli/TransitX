<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use App\Exceptions\DomainException;

class InvalidCredentialsException extends DomainException
{
    protected $message = 'The provided credentials are incorrect.';

    public function status(): int
    {
        return 401;
    }
}
