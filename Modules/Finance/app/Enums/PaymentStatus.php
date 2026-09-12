<?php

declare(strict_types=1);

namespace Modules\Finance\Enums;

/**
 * Payment lifecycle.
 *
 * `Success` is this domain's "paid" — it predates the refund work and is
 * persisted in existing rows, so it keeps its name rather than being renamed
 * for tidiness.
 *
 * Refunds carry their own states because a provider refund is asynchronous and
 * can fail: money leaves our ledger only once the provider confirms, and a
 * failed refund must be distinguishable from one that never started.
 */
enum PaymentStatus: string
{
    /** Created locally; the provider has not confirmed anything yet. */
    case Pending = 'pending';

    /** Provider accepted the charge and is working on it (3DS, bank capture). */
    case Processing = 'processing';

    /** Captured. The payer's money is ours. */
    case Success = 'success';

    /** Provider rejected the charge. Terminal. */
    case Failed = 'failed';

    /** Abandoned before capture. Terminal. */
    case Cancelled = 'cancelled';

    /** Refund submitted to the provider, awaiting confirmation. */
    case RefundPending = 'refund_pending';

    /** Some, but not all, of the captured amount has been returned. */
    case PartiallyRefunded = 'partially_refunded';

    /** The full captured amount has been returned. Terminal. */
    case Refunded = 'refunded';

    /** The provider rejected the refund. Recoverable — a retry is allowed. */
    case RefundFailed = 'refund_failed';

    /**
     * Statuses from which a refund may be attempted.
     *
     * @return list<self>
     */
    public static function refundable(): array
    {
        return [self::Success, self::PartiallyRefunded, self::RefundFailed];
    }

    /**
     * Nothing more can happen to a payment in one of these states.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Failed, self::Cancelled, self::Refunded], true);
    }

    public function isRefundable(): bool
    {
        return in_array($this, self::refundable(), true);
    }

    /**
     * Whether the money is currently ours.
     */
    public function isCaptured(): bool
    {
        return in_array($this, [self::Success, self::PartiallyRefunded], true);
    }

    /**
     * Legal transitions.
     *
     * Deliberately strict: an invalid move means the provider told us something
     * we did not expect, which is exactly when silently accepting it corrupts
     * the ledger.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            // Idempotent replays (a webhook delivered twice) are not failures,
            // but they must not re-run any side effect either. Callers check
            // this before acting.
            return true;
        }

        return match ($this) {
            self::Pending => in_array($target, [
                self::Processing, self::Success, self::Failed, self::Cancelled,
            ], true),

            self::Processing => in_array($target, [
                self::Success, self::Failed, self::Cancelled,
            ], true),

            self::Success => in_array($target, [
                self::RefundPending, self::PartiallyRefunded, self::Refunded,
            ], true),

            self::RefundPending => in_array($target, [
                self::Refunded, self::PartiallyRefunded, self::RefundFailed,
            ], true),

            self::PartiallyRefunded => in_array($target, [
                self::RefundPending, self::Refunded,
            ], true),

            // A failed refund may be retried.
            self::RefundFailed => in_array($target, [
                self::RefundPending, self::Refunded, self::PartiallyRefunded,
            ], true),

            self::Failed, self::Cancelled, self::Refunded => false,
        };
    }
}
