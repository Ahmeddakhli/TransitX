import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../bloc/seat_map_cubit.dart';
import '../models/seat_map.dart';

/// Segment pickers + seat grid. Seats stay selectable when free for the
/// chosen pickup→dropoff segment even if occupied elsewhere on the route
/// (dynamic seat reuse).
class SeatSelectionScreen extends StatelessWidget {
  const SeatSelectionScreen({super.key, required this.tripId});

  final String tripId;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('select_seat'))),
      body: BlocBuilder<SeatMapCubit, SeatMapState>(
        builder: (context, state) {
          switch (state.status) {
            case SeatMapStatus.loading:
              return const Center(child: CircularProgressIndicator());
            case SeatMapStatus.failure:
              return Center(child: Text(state.error ?? 'Error'));
            case SeatMapStatus.loaded:
              final map = state.seatMap!;
              return Column(
                children: [
                  Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(
                      children: [
                        Expanded(
                          child: _StopDropdown(
                            label: strings.get('origin'),
                            stops: map.stops
                                .where((s) => s != map.stops.last)
                                .toList(),
                            value: state.pickupStop,
                            onChanged: (stop) => context
                                .read<SeatMapCubit>()
                                .selectPickup(stop),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: _StopDropdown(
                            label: strings.get('destination'),
                            stops: map.stops
                                .where((s) =>
                                    state.pickupStop == null ||
                                    s.sequenceOrder >
                                        state.pickupStop!.sequenceOrder)
                                .toList(),
                            value: state.dropoffStop,
                            onChanged: (stop) => context
                                .read<SeatMapCubit>()
                                .selectDropoff(stop),
                          ),
                        ),
                      ],
                    ),
                  ),
                  Expanded(child: _SeatGrid(state: state)),
                  SafeArea(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: FilledButton(
                        onPressed: state.canProceed
                            ? () => context.push('/checkout', extra: {
                                  'trip_id': map.tripId,
                                  'seat_id': state.selectedSeat!.id,
                                  'seat_label': state.selectedSeat!.label,
                                  'pickup_stop_id': state.pickupStop!.id,
                                  'dropoff_stop_id': state.dropoffStop!.id,
                                })
                            : null,
                        child: Text(strings.get('book_now')),
                      ),
                    ),
                  ),
                ],
              );
          }
        },
      ),
    );
  }
}

class _StopDropdown extends StatelessWidget {
  const _StopDropdown({
    required this.label,
    required this.stops,
    required this.onChanged,
    this.value,
  });

  final String label;
  final List<TripStop> stops;
  final TripStop? value;
  final ValueChanged<TripStop> onChanged;

  @override
  Widget build(BuildContext context) {
    return DropdownButtonFormField<TripStop>(
      initialValue: stops.contains(value) ? value : null,
      decoration: InputDecoration(labelText: label),
      items: stops
          .map((stop) => DropdownMenuItem(
                value: stop,
                child: Text('Stop ${stop.sequenceOrder}'),
              ))
          .toList(),
      onChanged: (stop) {
        if (stop != null) {
          onChanged(stop);
        }
      },
    );
  }
}

class _SeatGrid extends StatelessWidget {
  const _SeatGrid({required this.state});

  final SeatMapState state;

  @override
  Widget build(BuildContext context) {
    final seats = state.seatMap!.seats;
    final rows = <int, List<SeatInfo>>{};
    for (final seat in seats) {
      rows.putIfAbsent(seat.rowNumber, () => []).add(seat);
    }
    final orderedRows = rows.keys.toList()..sort();

    return ListView.builder(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
      itemCount: orderedRows.length,
      itemBuilder: (context, index) {
        final rowSeats = rows[orderedRows[index]]!;
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 4),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
            children: rowSeats
                .map((seat) => _SeatTile(
                      seat: seat,
                      available: state.isSeatAvailable(seat),
                      selected: state.selectedSeat?.id == seat.id,
                      onTap: () =>
                          context.read<SeatMapCubit>().selectSeat(seat),
                    ))
                .toList(),
          ),
        );
      },
    );
  }
}

class _SeatTile extends StatelessWidget {
  const _SeatTile({
    required this.seat,
    required this.available,
    required this.selected,
    required this.onTap,
  });

  final SeatInfo seat;
  final bool available;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final background = selected
        ? scheme.primary
        : available
            ? scheme.surfaceContainerHighest
            : scheme.outlineVariant;
    final foreground = selected
        ? scheme.onPrimary
        : available
            ? scheme.onSurface
            : scheme.onSurface.withValues(alpha: 0.4);

    return InkWell(
      onTap: available ? onTap : null,
      borderRadius: BorderRadius.circular(8),
      child: Container(
        width: 52,
        height: 48,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: background,
          borderRadius: BorderRadius.circular(8),
        ),
        child: Text(
          seat.label,
          style: TextStyle(color: foreground, fontWeight: FontWeight.w600),
        ),
      ),
    );
  }
}
