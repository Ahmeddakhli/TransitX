import '../../../core/api/api_client.dart';
import '../models/seat_map.dart';
import '../models/station.dart';
import '../models/trip_summary.dart';

/// Station directory, trip search and seat maps.
class TripRepository {
  TripRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<List<Station>> stations({String? query}) async {
    final data = await _api.get('/stations', query: {
      if (query != null && query.isNotEmpty) 'q': query,
    }) as Map<String, dynamic>;

    return (data['stations'] as List<dynamic>? ?? const [])
        .map((s) => Station.fromJson(s as Map<String, dynamic>))
        .toList();
  }

  Future<List<TripSummary>> search({
    required String originStationId,
    required String destinationStationId,
    required DateTime departureDate,
  }) async {
    final date = departureDate.toIso8601String().split('T').first;
    final data = await _api.get('/trips', query: {
      'origin_station_id': originStationId,
      'destination_station_id': destinationStationId,
      'departure_date': date,
    }) as Map<String, dynamic>;

    return (data['trips'] as List<dynamic>? ?? const [])
        .map((t) => TripSummary.fromJson(t as Map<String, dynamic>))
        .toList();
  }

  Future<TripSeatMap> seatMap(String tripId) async {
    final data = await _api.get('/trips/$tripId/seats') as Map<String, dynamic>;
    return TripSeatMap.fromJson(data);
  }
}
