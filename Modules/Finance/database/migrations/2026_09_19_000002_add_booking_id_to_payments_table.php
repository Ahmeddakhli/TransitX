<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link a gateway payment to the booking it was taken for.
 *
 * Payments were wallet top-ups and nothing else: a passenger loaded money, and
 * what they later spent it on was the wallet ledger's business, not the
 * payment's. Card checkout needs the other direction — when a provider's
 * webhook arrives, the system has to know which seat that money was for, so it
 * can confirm the booking rather than leave a paid passenger holding a Pending
 * reservation that the expiry job will cancel underneath them.
 *
 * NULLABLE, because the original case is still the common one: a plain wallet
 * top-up has no booking. `nullOnDelete` rather than cascade — a payment is a
 * financial record and must outlive the booking it settled.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignUuid('booking_id')
                ->nullable()
                ->after('wallet_id')
                ->constrained('bookings')
                ->nullOnDelete();

            // The webhook path looks a payment up by booking to decide whether
            // it still needs settling, and the booking page looks up its
            // payments. Both are point lookups on a growth table.
            $table->index(['booking_id', 'status'], 'payments_booking_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_booking_status_idx');
            $table->dropConstrainedForeignId('booking_id');
        });
    }
};
