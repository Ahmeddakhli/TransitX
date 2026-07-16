import '../../../core/api/api_client.dart';
import '../models/driver_trip.dart';

/// Driver-flavor endpoints: assigned trips, manifests, boarding and status.
class DriverRepository {
  DriverRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<List<DriverTrip>> trips() async {
    final data = await _api.get('/driver/trips') as Map<String, dynamic>;
    return (data['trips'] as List<dynamic>? ?? const [])
        .map((t) => DriverTrip.fromJson(t as Map<String, dynamic>))
        .toList();
  }

  Future<TripManifest> manifest(String tripId) async {
    final data =
        await _api.get('/driver/trips/$tripId/manifest') as Map<String, dynamic>;
    return TripManifest.fromJson(data);
  }

  Future<void> updateStatus(
    String tripId, {
    required String status,
    String? currentStopId,
    int? delayMinutes,
    String? delayReason,
  }) async {
    await _api.post('/driver/trips/$tripId/status', body: {
      'status': status,
      if (currentStopId != null) 'current_stop_id': currentStopId,
      if (delayMinutes != null) 'delay_minutes': delayMinutes,
      if (delayReason != null && delayReason.isNotEmpty)
        'delay_reason': delayReason,
    });
  }

  /// REST fallback for GPS publishing (authoritative server-side record);
  /// the Reverb client-event path is best-effort realtime.
  Future<void> publishGps(
    String tripId, {
    required double latitude,
    required double longitude,
    double? speedKph,
    double? heading,
  }) async {
    await _api.post('/driver/trips/$tripId/gps', body: {
      'latitude': latitude,
      'longitude': longitude,
      if (speedKph != null) 'speed_kph': speedKph,
      if (heading != null) 'heading': heading,
    });
  }

  /// Marks a scanned booking as boarded.
  Future<void> board(String bookingId) async {
    await _api.post('/bookings/$bookingId/board');
  }
}
