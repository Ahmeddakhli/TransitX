<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use App\Exceptions\DomainException;

class EmailNotVerifiedException extends DomainException
{
    protected $message = 'Your email address is not verified.';

    public function status(): int
    {
        return 403;
    }
}
