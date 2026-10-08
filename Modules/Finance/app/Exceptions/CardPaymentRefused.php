<?php

declare(strict_types=1);

namespace Modules\Finance\Exceptions;

use App\Exceptions\DomainException;

/**
 * A card payment could not be started.
 *
 * Carries its own HTTP status because the two refusals mean different things
 * to a caller, and telling them apart matters:
 *
 *  - **404** — no such booking, or it is not yours. Deliberately the same
 *    answer for both, so the endpoint cannot be walked to discover which
 *    booking ids exist.
 *  - **422** — the booking is real and yours, but cannot be paid for right now
 *    (already confirmed, cancelled, or the gateway named cannot take cards).
 */
class CardPaymentRefused extends DomainException
{
    private function __construct(string $message, private readonly int $status)
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('Resource not found.', 404);
    }

    public static function unprocessable(string $why): self
    {
        return new self($why, 422);
    }

    public function status(): int
    {
        return $this->status;
    }
}
