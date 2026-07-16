import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/money.dart';
import '../models/booking.dart';

/// Confirmation screen showing the boarding QR ticket.
class TicketScreen extends StatelessWidget {
  const TicketScreen({super.key, required this.booking});

  final Booking booking;

  @override
  Widget build(BuildContext context) {
    final qrPayload = booking.qrPayload;

    return Scaffold(
      appBar: AppBar(title: Text(booking.referenceNumber)),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    children: [
                      if (qrPayload != null)
                        QrImageView(
                          data: qrPayload,
                          size: 220,
                          backgroundColor: Colors.white,
                        )
                      else
                        const Icon(Icons.qr_code_2, size: 120),
                      const SizedBox(height: 16),
                      Text(
                        booking.referenceNumber,
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      Chip(label: Text(booking.status.toUpperCase())),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              _AmountRow(
                label: 'Seat',
                value: booking.seatLabel,
              ),
              _AmountRow(
                label: 'Fare',
                value: formatPiastres(booking.fareAmount,
                    currency: booking.currency),
              ),
              if (booking.discountAmount > 0)
                _AmountRow(
                  label: 'Discount',
                  value: '-${formatPiastres(booking.discountAmount, currency: booking.currency)}',
                ),
              if (booking.taxAmount > 0)
                _AmountRow(
                  label: 'Tax',
                  value: formatPiastres(booking.taxAmount,
                      currency: booking.currency),
                ),
              const Divider(),
              _AmountRow(
                label: 'Total',
                value: formatPiastres(booking.totalAmount,
                    currency: booking.currency),
                emphasize: true,
              ),
              const SizedBox(height: 24),
              FilledButton(
                onPressed: () => context.go('/bookings'),
                child: const Text('Done'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _AmountRow extends StatelessWidget {
  const _AmountRow({
    required this.label,
    required this.value,
    this.emphasize = false,
  });

  final String label;
  final String value;
  final bool emphasize;

  @override
  Widget build(BuildContext context) {
    final style = emphasize
        ? Theme.of(context).textTheme.titleMedium
        : Theme.of(context).textTheme.bodyMedium;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [Text(label, style: style), Text(value, style: style)],
      ),
    );
  }
}
