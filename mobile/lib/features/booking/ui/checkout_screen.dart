import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../bloc/checkout_bloc.dart';

/// Payment-method + coupon step; submits the booking and hands the
/// confirmed ticket to the ticket screen.
class CheckoutScreen extends StatelessWidget {
  const CheckoutScreen({super.key, required this.details});

  /// `trip_id`, `seat_id`, `seat_label`, `pickup_stop_id`, `dropoff_stop_id`.
  final Map<String, String> details;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('book_now'))),
      body: BlocConsumer<CheckoutBloc, CheckoutState>(
        listener: (context, state) {
          if (state.status == CheckoutStatus.success) {
            context.pushReplacement('/ticket', extra: state.booking);
          } else if (state.status == CheckoutStatus.failure) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text(state.error ?? 'Booking failed')),
            );
          }
        },
        builder: (context, state) {
          final submitting = state.status == CheckoutStatus.submitting;

          return SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Card(
                    child: ListTile(
                      leading: const Icon(Icons.event_seat),
                      title: Text(strings.get('select_seat')),
                      trailing: Text(
                        details['seat_label'] ?? '',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(
                        value: 'wallet',
                        icon: Icon(Icons.account_balance_wallet),
                        label: Text('Wallet'),
                      ),
                      ButtonSegment(
                        value: 'pay_later',
                        icon: Icon(Icons.schedule),
                        label: Text('Pay later'),
                      ),
                    ],
                    selected: {state.paymentMethod},
                    onSelectionChanged: (selection) =>
                        context.read<CheckoutBloc>().add(
                              CheckoutPaymentMethodChanged(selection.first),
                            ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    decoration: InputDecoration(
                      labelText: strings.get('coupon_code'),
                      prefixIcon: const Icon(Icons.local_offer_outlined),
                    ),
                    textCapitalization: TextCapitalization.characters,
                    onChanged: (code) => context
                        .read<CheckoutBloc>()
                        .add(CheckoutCouponChanged(code.trim())),
                  ),
                  const Spacer(),
                  FilledButton(
                    onPressed: submitting
                        ? null
                        : () => context.read<CheckoutBloc>().add(
                              CheckoutSubmitted(
                                tripId: details['trip_id']!,
                                seatId: details['seat_id']!,
                                pickupStopId: details['pickup_stop_id']!,
                                dropoffStopId: details['dropoff_stop_id']!,
                              ),
                            ),
                    child: submitting
                        ? const SizedBox(
                            height: 20,
                            width: 20,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : Text(strings.get('book_now')),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
