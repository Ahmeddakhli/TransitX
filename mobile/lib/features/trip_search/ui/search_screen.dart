import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart' as intl;

import '../../../core/l10n/app_strings.dart';
import '../../../core/money.dart';
import '../bloc/trip_search_bloc.dart';
import '../data/trip_repository.dart';
import '../models/station.dart';
import '../models/trip_summary.dart';
import 'station_picker.dart';

/// Passenger home: origin/destination/date form plus the result list.
class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  Station? _origin;
  Station? _destination;
  DateTime _date = DateTime.now();

  Future<void> _pickStation({required bool origin}) async {
    final strings = AppStrings.of(context);
    final station = await showStationPicker(
      context,
      repository: context.read<TripRepository>(),
      title: strings.get(origin ? 'origin' : 'destination'),
    );
    if (station != null && mounted) {
      setState(() {
        if (origin) {
          _origin = station;
        } else {
          _destination = station;
        }
      });
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 90)),
    );
    if (picked != null && mounted) {
      setState(() => _date = picked);
    }
  }

  void _search() {
    final origin = _origin;
    final destination = _destination;
    if (origin == null || destination == null) {
      return;
    }
    context.read<TripSearchBloc>().add(TripSearchSubmitted(
          origin: origin,
          destination: destination,
          date: _date,
        ));
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final languageCode = Localizations.localeOf(context).languageCode;

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('search_trips'))),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              children: [
                _SelectorTile(
                  icon: Icons.trip_origin,
                  label: strings.get('origin'),
                  value: _origin?.displayName(languageCode),
                  onTap: () => _pickStation(origin: true),
                ),
                const SizedBox(height: 8),
                _SelectorTile(
                  icon: Icons.location_on,
                  label: strings.get('destination'),
                  value: _destination?.displayName(languageCode),
                  onTap: () => _pickStation(origin: false),
                ),
                const SizedBox(height: 8),
                _SelectorTile(
                  icon: Icons.calendar_today,
                  label: strings.get('date'),
                  value: intl.DateFormat.yMMMEd(languageCode).format(_date),
                  onTap: _pickDate,
                ),
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed:
                      (_origin != null && _destination != null) ? _search : null,
                  icon: const Icon(Icons.search),
                  label: Text(strings.get('search_trips')),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: BlocBuilder<TripSearchBloc, TripSearchState>(
              builder: (context, state) {
                switch (state.status) {
                  case TripSearchStatus.initial:
                    return const SizedBox.shrink();
                  case TripSearchStatus.loading:
                    return const Center(child: CircularProgressIndicator());
                  case TripSearchStatus.failure:
                    return Center(child: Text(state.error ?? 'Error'));
                  case TripSearchStatus.loaded:
                    if (state.trips.isEmpty) {
                      return Center(child: Text(strings.get('no_trips')));
                    }
                    return ListView.builder(
                      itemCount: state.trips.length,
                      itemBuilder: (context, index) => _TripCard(
                        trip: state.trips[index],
                        languageCode: languageCode,
                        onTap: () => context.push(
                          '/trips/${state.trips[index].id}/seats',
                        ),
                      ),
                    );
                }
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _SelectorTile extends StatelessWidget {
  const _SelectorTile({
    required this.icon,
    required this.label,
    required this.onTap,
    this.value,
  });

  final IconData icon;
  final String label;
  final String? value;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: EdgeInsets.zero,
      child: ListTile(
        leading: Icon(icon),
        title: Text(value ?? label),
        subtitle: value != null ? Text(label) : null,
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}

class _TripCard extends StatelessWidget {
  const _TripCard({
    required this.trip,
    required this.languageCode,
    required this.onTap,
  });

  final TripSummary trip;
  final String languageCode;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final timeFormat = intl.DateFormat.Hm(languageCode);

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: ListTile(
        onTap: trip.availableSeatsCount > 0 ? onTap : null,
        title: Row(
          children: [
            Text(timeFormat.format(trip.departureAt.toLocal())),
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 8),
              child: Icon(Icons.arrow_forward, size: 16),
            ),
            Text(timeFormat.format(trip.arrivalAt.toLocal())),
          ],
        ),
        subtitle: Text(
          '${trip.vehicleType} · ${trip.availableSeatsCount} seats',
        ),
        trailing: Text(
          formatPiastres(trip.fareAmount, currency: trip.currency),
          style: Theme.of(context).textTheme.titleMedium,
        ),
      ),
    );
  }
}
