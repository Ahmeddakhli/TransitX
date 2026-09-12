<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway\Results;

/**
 * What a provider told us about a refund attempt.
 *
 * Immutable, and deliberately does not carry a Payment: deciding what the
 * refund means for our ledger is the caller's job, not the driver's. A driver
 * reports; RefundPaymentAction decides.
 */
final readonly class RefundResult
{
    /**
     * @param bool                 $succeeded  Provider confirmed the refund (or accepted it as pending).
     * @param bool                 $pending    Accepted but not yet settled — reconcile via webhook.
     * @param string|null          $reference  Provider's refund id.
     * @param int                  $amount     Amount refunded, in the smallest currency unit.
     * @param array<string, mixed> $response   Raw provider payload, already stripped of secrets.
     * @param string|null          $error      Provider-supplied failure reason, safe to log.
     */
    public function __construct(
        public bool $succeeded,
        public bool $pending,
        public ?string $reference,
        public int $amount,
        public array $response = [],
        public ?string $error = null,
    ) {
    }

    /**
     * @param array<string, mixed> $response
     */
    public static function settled(string $reference, int $amount, array $response = []): self
    {
        return new self(true, false, $reference, $amount, $response);
    }

    /**
     * Provider accepted the refund but has not settled it yet. The money is
     * not back with the payer, so the payment stays in RefundPending until a
     * webhook says otherwise.
     *
     * @param array<string, mixed> $response
     */
    public static function accepted(string $reference, int $amount, array $response = []): self
    {
        return new self(true, true, $reference, $amount, $response);
    }

    /**
     * @param array<string, mixed> $response
     */
    public static function failed(string $error, array $response = []): self
    {
        return new self(false, false, null, 0, $response, $error);
    }
}
