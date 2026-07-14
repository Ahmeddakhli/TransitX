<?php

declare(strict_types=1);

namespace Modules\Finance\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Modules\Booking\Models\Booking;

/**
 * Generate, store, and return a presigned URL for a booking invoice PDF.
 */
class GenerateInvoiceAction
{
    /**
     * The S3 disk to store invoices on.
     */
    private const DISK = 's3';

    /**
     * The directory prefix for invoice files.
     */
    private const DIRECTORY = 'invoices';

    /**
     * Generate an invoice PDF, upload it to S3, and return a presigned URL.
     *
     * @param  string  $bookingId The UUID of the booking.
     * @return array{pdf_url: string, expires_at: string}
     */
    public function execute(string $bookingId): array
    {
        /** @var Booking|null $booking */
        $booking = Booking::query()
            ->with(['trip', 'seat', 'passenger'])
            ->findOrFail($bookingId);

        \assert($booking instanceof Booking);

        $tenantId = $booking->tenant_id;
        $referenceNumber = $booking->reference_number;

        // ── Generate PDF ────────────────────────────────────────────
        $pdf = Pdf::loadView('finance::invoices.booking', [
            'booking' => $booking,
            'company' => [
                'name' => config('app.name'),
                'address' => '',
                'phone' => '',
                'email' => '',
            ],
        ]);

        $pdfContent = $pdf->output();

        // ── Store to S3 ─────────────────────────────────────────────
        $filename = sprintf(
            '%s/%s/%s.pdf',
            self::DIRECTORY,
            $tenantId,
            $referenceNumber,
        );

        $disk = Storage::disk(self::DISK);
        $disk->put($filename, $pdfContent, 'private');

        // ── Generate presigned URL (valid for 1 hour) ──────────────
        $expiresAt = now()->addHour();
        $url = $disk->temporaryUrl($filename, $expiresAt);

        return [
            'pdf_url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
