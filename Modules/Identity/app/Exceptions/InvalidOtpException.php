<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class InvalidOtpException extends UnprocessableEntityHttpException
{
    public function __construct(string $message = 'The provided OTP code is invalid.')
    {
        parent::__construct($message);
    }
}
