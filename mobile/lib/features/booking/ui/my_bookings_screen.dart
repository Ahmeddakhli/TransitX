import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/money.dart';
import '../bloc/my_bookings_bloc.dart';
import '../models/booking.dart';

class MyBookingsScreen extends StatelessWidget {
  const MyBookingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('my_bookings'))),
      body: BlocConsumer<MyBookingsBloc, MyBookingsState>(
        listenWhen: (previous, current) =>
            current.notice != null || current.error != null,
        listener: (context, state) {
          final message = state.notice ?? state.error;
          if (message != null) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text(message)),
            );
          }
        },
        builder: (context, state) {
          switch (state.status) {
            case MyBookingsStatus.initial:
            case MyBookingsStatus.loading:
              return const Center(child: CircularProgressIndicator());
            case MyBookingsStatus.failure:
              return Center(child: Text(state.error ?? 'Error'));
            case MyBookingsStatus.loaded:
              if (state.bookings.isEmpty) {
                return const Center(child: Text('No bookings yet'));
              }
              return RefreshIndicator(
                onRefresh: () async => context
                    .read<MyBookingsBloc>()
                    .add(const MyBookingsRequested()),
                child: ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: state.bookings.length,
                  itemBuilder: (context, index) =>
                      _BookingTile(booking: state.bookings[index]),
                ),
              );
          }
        },
      ),
    );
  }
}

class _BookingTile extends StatelessWidget {
  const _BookingTile({required this.booking});

  final Booking booking;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: ListTile(
        onTap: booking.qrPayload != null
            ? () => context.push('/ticket', extra: booking)
            : null,
        leading: Icon(
          switch (booking.status) {
            'confirmed' => Icons.check_circle,
            'boarded' => Icons.directions_bus,
            'completed' => Icons.flag,
            'cancelled' || 'refunded' => Icons.cancel,
            _ => Icons.schedule,
          },
        ),
        title: Text(booking.referenceNumber),
        subtitle: Text(
          '${booking.status} · ${booking.seatLabel}'
          '${booking.totalAmount > 0 ? ' · ${formatPiastres(booking.totalAmount, currency: booking.currency)}' : ''}',
        ),
        trailing: PopupMenuButton<String>(
          onSelected: (action) {
            final bloc = context.read<MyBookingsBloc>();
            if (action == 'cancel') {
              bloc.add(BookingCancelRequested(booking.id));
            } else if (action == 'rate') {
              _showRatingDialog(context, bloc, booking.id);
            }
          },
          itemBuilder: (context) => [
            if (booking.isCancellable)
              const PopupMenuItem(value: 'cancel', child: Text('Cancel')),
            if (booking.status == 'completed')
              const PopupMenuItem(value: 'rate', child: Text('Rate trip')),
          ],
        ),
      ),
    );
  }

  void _showRatingDialog(
    BuildContext context,
    MyBookingsBloc bloc,
    String bookingId,
  ) {
    var stars = 5;
    showDialog<void>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setState) => AlertDialog(
          title: const Text('Rate your trip'),
          content: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: List.generate(5, (i) {
              final filled = i < stars;
              return IconButton(
                icon: Icon(filled ? Icons.star : Icons.star_border),
                onPressed: () => setState(() => stars = i + 1),
              );
            }),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(),
              child: const Text('Later'),
            ),
            FilledButton(
              onPressed: () {
                bloc.add(BookingRated(bookingId, stars: stars));
                Navigator.of(dialogContext).pop();
              },
              child: const Text('Submit'),
            ),
          ],
        ),
      ),
    );
  }
}
