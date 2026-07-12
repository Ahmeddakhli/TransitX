<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/**
 * Base class for business-rule violations raised inside module Actions.
 * The global exception handler maps these onto the API response envelope
 * using the HTTP status each subclass declares.
 */
abstract class DomainException extends Exception
{
    public function status(): int
    {
        return 422;
    }
}
