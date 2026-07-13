<?php

declare(strict_types=1);

namespace Modules\Finance\Exceptions;

use Exception;

class InsufficientBalanceException extends Exception
{
    public function __construct(
        public readonly int $available,
        public readonly int $required,
    ) {
        parent::__construct(
            message: "Insufficient balance: have {$this->available}, need {$this->required}",
        );
    }

    public function shortfall(): int
    {
        return $this->required - $this->available;
    }
}
