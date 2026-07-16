import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart' as intl;

import '../../../core/l10n/app_strings.dart';
import '../../auth/bloc/auth_bloc.dart';
import '../bloc/driver_trips_bloc.dart';
import '../models/driver_trip.dart';
import '../services/gps_publisher.dart';

/// Driver flavor home: assigned trips with status/delay controls.
class DriverHomeScreen extends StatelessWidget {
  const DriverHomeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings.get('my_trips')),
        actions: [
          IconButton(
            icon: const Icon(Icons.logout),
            tooltip: strings.get('logout'),
            onPressed: () =>
                context.read<AuthBloc>().add(const AuthLogoutRequested()),
          ),
        ],
      ),
      body: BlocConsumer<DriverTripsBloc, DriverTripsState>(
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
            case DriverTripsStatus.initial:
            case DriverTripsStatus.loading:
              return const Center(child: CircularProgressIndicator());
            case DriverTripsStatus.failure:
              return Center(child: Text(state.error ?? 'Error'));
            case DriverTripsStatus.loaded:
              if (state.trips.isEmpty) {
                return const Center(child: Text('No assigned trips'));
              }
              return RefreshIndicator(
                onRefresh: () async => context
                    .read<DriverTripsBloc>()
                    .add(const DriverTripsRequested()),
                child: ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: state.trips.length,
                  itemBuilder: (context, index) =>
                      _DriverTripCard(trip: state.trips[index]),
                ),
              );
          }
        },
      ),
    );
  }
}

class _DriverTripCard extends StatelessWidget {
  const _DriverTripCard({required this.trip});

  final DriverTrip trip;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: Column(
        children: [
          ListTile(
            title: Text(trip.routeName ?? trip.referenceNumber),
            subtitle: Text(
              [
                if (trip.departureTime != null)
                  intl.DateFormat.MMMEd()
                      .add_Hm()
                      .format(trip.departureTime!.toLocal()),
                trip.status,
                '${trip.passengersCount} pax',
              ].join(' · '),
            ),
            trailing: Chip(label: Text(trip.status)),
          ),
          OverflowBar(
            children: [
              TextButton.icon(
                icon: const Icon(Icons.people),
                label: Text(strings.get('manifest')),
                onPressed: () =>
                    context.push('/driver/trips/${trip.id}/manifest'),
              ),
              TextButton.icon(
                icon: const Icon(Icons.sync_alt),
                label: Text(strings.get('update_status')),
                onPressed: () => _showStatusSheet(context, trip),
              ),
            ],
          ),
        ],
      ),
    );
  }

  void _showStatusSheet(BuildContext context, DriverTrip trip) {
    final bloc = context.read<DriverTripsBloc>();
    final gps = context.read<GpsPublisher>();

    showModalBottomSheet<void>(
      context: context,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.play_arrow),
              title: const Text('Start trip'),
              onTap: () {
                bloc.add(DriverTripStatusChanged(trip.id,
                    status: 'in_progress'));
                gps.start(trip.id);
                Navigator.of(sheetContext).pop();
              },
            ),
            ListTile(
              leading: const Icon(Icons.timer),
              title: const Text('Report delay'),
              onTap: () {
                Navigator.of(sheetContext).pop();
                _showDelayDialog(context, bloc, trip);
              },
            ),
            ListTile(
              leading: const Icon(Icons.flag),
              title: const Text('Complete trip'),
              onTap: () {
                bloc.add(
                    DriverTripStatusChanged(trip.id, status: 'completed'));
                gps.stop();
                Navigator.of(sheetContext).pop();
              },
            ),
          ],
        ),
      ),
    );
  }

  void _showDelayDialog(
    BuildContext context,
    DriverTripsBloc bloc,
    DriverTrip trip,
  ) {
    final minutesController = TextEditingController();
    final reasonController = TextEditingController();

    showDialog<void>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Report delay'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: minutesController,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Delay (minutes)'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: reasonController,
              decoration: const InputDecoration(labelText: 'Reason'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () {
              final minutes = int.tryParse(minutesController.text.trim());
              if (minutes != null) {
                bloc.add(DriverTripStatusChanged(
                  trip.id,
                  status: trip.isActive ? 'in_progress' : trip.status,
                  delayMinutes: minutes,
                  delayReason: reasonController.text.trim(),
                ));
              }
              Navigator.of(dialogContext).pop();
            },
            child: const Text('Report'),
          ),
        ],
      ),
    );
  }
}
