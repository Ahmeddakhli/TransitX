import '../../../core/api/api_client.dart';
import '../models/booking.dart';

/// Booking lifecycle: create, list, cancel and rate.
class BookingRepository {
  BookingRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<Booking> create({
    required String tripId,
    required String seatId,
    required String pickupStopId,
    required String dropoffStopId,
    String paymentMethod = 'wallet',
    String? couponCode,
  }) async {
    final data = await _api.post('/bookings', body: {
      'trip_id': tripId,
      'seat_id': seatId,
      'pickup_stop_id': pickupStopId,
      'dropoff_stop_id': dropoffStopId,
      'payment_method': paymentMethod,
      if (couponCode != null && couponCode.isNotEmpty)
        'coupon_code': couponCode,
    }) as Map<String, dynamic>;

    return Booking.fromJson(data['booking'] as Map<String, dynamic>);
  }

  Future<List<Booking>> myBookings() async {
    final data = await _api.get('/bookings') as Map<String, dynamic>;
    return (data['bookings'] as List<dynamic>? ?? const [])
        .map((b) => Booking.fromJson(b as Map<String, dynamic>))
        .toList();
  }

  Future<void> cancel(String bookingId, {String? reason}) async {
    await _api.delete('/bookings/$bookingId', body: {
      if (reason != null) 'reason': reason,
    });
  }

  Future<void> rate(String bookingId,
      {required int stars, String? comment}) async {
    await _api.post('/bookings/$bookingId/rating', body: {
      'stars': stars,
      if (comment != null && comment.isNotEmpty) 'comment': comment,
    });
  }
}
