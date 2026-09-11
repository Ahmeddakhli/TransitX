<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class OtpExpiredException extends UnprocessableEntityHttpException
{
    public function __construct(string $message = 'The OTP code has expired. Please request a new one.')
    {
        parent::__construct($message);
    }
}
