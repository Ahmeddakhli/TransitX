<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refund tracking and idempotency for payments.
 *
 * Before this, a Payment recorded only an amount and a status. There was
 * nowhere to record how much had been sent back, no provider refund reference
 * to reconcile against, and no key to make a retried refund safe — so the only
 * honest thing the system could do was refuse to refund at all.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // How much of `amount` has actually been returned. Integer
            // piastres, like every other money column.
            $table->unsignedBigInteger('refunded_amount')->default(0)->after('amount');

            // The provider's own refund id, for reconciliation against their
            // dashboard and for detecting a refund we already issued.
            $table->string('refund_reference', 255)->nullable()->after('gateway_reference');

            // Raw provider refund payload, kept separate from the charge
            // response so neither overwrites the other.
            $table->jsonb('refund_response')->nullable()->after('gateway_response');

            $table->timestampTz('captured_at')->nullable();
            $table->timestampTz('refunded_at')->nullable();

            // Caller-supplied key making a retried charge or refund safe.
            // Unique per tenant: two tenants may legitimately generate the same
            // key, and a global unique would have them collide — the same class
            // of bug as the reference numbers.
            $table->string('idempotency_key', 100)->nullable();
            $table->unique(['tenant_id', 'idempotency_key'], 'payments_tenant_idempotency_unique');

            // Reconciling a provider webhook means looking a payment up by the
            // provider's reference; without this it was a sequential scan.
            $table->index(['gateway', 'gateway_reference'], 'idx_payments_gateway_reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique('payments_tenant_idempotency_unique');
            $table->dropIndex('idx_payments_gateway_reference');
            $table->dropColumn([
                'refunded_amount',
                'refund_reference',
                'refund_response',
                'captured_at',
                'refunded_at',
                'idempotency_key',
            ]);
        });
    }
};
