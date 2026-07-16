import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/app_strings.dart';
import '../bloc/manifest_bloc.dart';
import '../models/driver_trip.dart';

/// Passenger manifest grouped by pickup stop, with the boarding scanner.
class ManifestScreen extends StatelessWidget {
  const ManifestScreen({super.key, required this.tripId});

  final String tripId;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('manifest'))),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.qr_code_scanner),
        label: Text(strings.get('scan_to_board')),
        onPressed: () => context.push('/driver/trips/$tripId/scan'),
      ),
      body: BlocConsumer<ManifestBloc, ManifestState>(
        listenWhen: (previous, current) => current.scanResult != null,
        listener: (context, state) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text(state.scanResult!)),
          );
        },
        builder: (context, state) {
          switch (state.status) {
            case ManifestStatus.initial:
            case ManifestStatus.loading:
              return const Center(child: CircularProgressIndicator());
            case ManifestStatus.failure:
              return Center(child: Text(state.error ?? 'Error'));
            case ManifestStatus.loaded:
              final manifest = state.manifest!;
              return RefreshIndicator(
                onRefresh: () async => context
                    .read<ManifestBloc>()
                    .add(ManifestRequested(tripId)),
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: manifest.stops
                      .map((stop) => _StopSection(stop: stop))
                      .toList(),
                ),
              );
          }
        },
      ),
    );
  }
}

class _StopSection extends StatelessWidget {
  const _StopSection({required this.stop});

  final ManifestStop stop;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 4),
          child: Text(
            '${stop.stopName} · ${stop.scheduledTime}'
            ' · ${stop.passengers.length} pax',
            style: Theme.of(context).textTheme.titleSmall,
          ),
        ),
        ...stop.passengers.map(
          (passenger) => ListTile(
            dense: true,
            leading: Icon(
              passenger.isBoarded
                  ? Icons.check_circle
                  : Icons.radio_button_unchecked,
              color: passenger.isBoarded ? Colors.green : null,
            ),
            title: Text(passenger.passengerName),
            subtitle: Text(
              '${passenger.referenceNumber}'
              '${passenger.seatLabel != null ? ' · ${passenger.seatLabel}' : ''}',
            ),
            trailing: Text(passenger.status),
          ),
        ),
      ],
    );
  }
}
