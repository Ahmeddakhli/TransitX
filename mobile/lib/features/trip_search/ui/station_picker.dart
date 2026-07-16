import 'package:flutter/material.dart';

import '../data/trip_repository.dart';
import '../models/station.dart';

/// Modal bottom-sheet station search backed by `GET /stations?q=`.
Future<Station?> showStationPicker(
  BuildContext context, {
  required TripRepository repository,
  required String title,
}) {
  return showModalBottomSheet<Station>(
    context: context,
    isScrollControlled: true,
    builder: (_) => _StationPickerSheet(repository: repository, title: title),
  );
}

class _StationPickerSheet extends StatefulWidget {
  const _StationPickerSheet({required this.repository, required this.title});

  final TripRepository repository;
  final String title;

  @override
  State<_StationPickerSheet> createState() => _StationPickerSheetState();
}

class _StationPickerSheetState extends State<_StationPickerSheet> {
  List<Station> _stations = const [];
  bool _loading = true;
  String _query = '';

  @override
  void initState() {
    super.initState();
    _search('');
  }

  Future<void> _search(String query) async {
    setState(() {
      _query = query;
      _loading = true;
    });
    try {
      final stations = await widget.repository.stations(query: query);
      if (mounted && query == _query) {
        setState(() {
          _stations = stations;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final languageCode = Localizations.localeOf(context).languageCode;

    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      builder: (context, scrollController) => Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            Text(widget.title,
                style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 12),
            TextField(
              autofocus: true,
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
              ),
              onChanged: _search,
            ),
            const SizedBox(height: 8),
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : ListView.builder(
                      controller: scrollController,
                      itemCount: _stations.length,
                      itemBuilder: (context, index) {
                        final station = _stations[index];
                        return ListTile(
                          leading: const Icon(Icons.location_on_outlined),
                          title: Text(station.displayName(languageCode)),
                          subtitle: station.cityName != null
                              ? Text(station.cityName!)
                              : null,
                          onTap: () => Navigator.of(context).pop(station),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
