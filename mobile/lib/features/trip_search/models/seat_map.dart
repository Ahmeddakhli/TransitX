import 'package:equatable/equatable.dart';

/// A stop on the trip, in sequence order (`GET /trips/{id}/seats`).
class TripStop extends Equatable {
  const TripStop({
    required this.id,
    required this.sequenceOrder,
    required this.stationId,
    this.scheduledArrival,
    this.scheduledDeparture,
  });

  factory TripStop.fromJson(Map<String, dynamic> json) => TripStop(
        id: json['id'] as String,
        sequenceOrder: (json['sequence_order'] as num).toInt(),
        stationId: json['station_id'] as String,
        scheduledArrival: json['scheduled_arrival'] as String?,
        scheduledDeparture: json['scheduled_departure'] as String?,
      );

  final String id;
  final int sequenceOrder;
  final String stationId;
  final String? scheduledArrival;
  final String? scheduledDeparture;

  @override
  List<Object?> get props => [id, sequenceOrder, stationId];
}

/// A physical seat with per-segment availability flags.
class SeatInfo extends Equatable {
  const SeatInfo({
    required this.id,
    required this.label,
    required this.rowNumber,
    required this.position,
    required this.segments,
  });

  factory SeatInfo.fromJson(Map<String, dynamic> json) => SeatInfo(
        id: json['id'] as String,
        label: json['label'] as String? ?? '',
        rowNumber: (json['row_number'] as num?)?.toInt() ?? 0,
        position: json['position'] as String? ?? 'aisle',
        segments: (json['segments'] as List<dynamic>? ?? const [])
            .map((s) => SeatSegment.fromJson(s as Map<String, dynamic>))
            .toList(),
      );

  final String id;
  final String label;
  final int rowNumber;
  final String position;
  final List<SeatSegment> segments;

  /// Whether this seat is free for the whole `[from, to)` journey segment.
  bool availableFor(int fromSequence, int toSequence) => segments
      .where((s) => s.from >= fromSequence && s.to <= toSequence)
      .every((s) => s.available);

  @override
  List<Object?> get props => [id, label, rowNumber, position, segments];
}

/// Availability of one adjacent stop pair for a seat.
class SeatSegment extends Equatable {
  const SeatSegment({
    required this.from,
    required this.to,
    required this.available,
  });

  factory SeatSegment.fromJson(Map<String, dynamic> json) => SeatSegment(
        from: (json['from'] as num).toInt(),
        to: (json['to'] as num).toInt(),
        available: json['available'] as bool? ?? false,
      );

  final int from;
  final int to;
  final bool available;

  @override
  List<Object?> get props => [from, to, available];
}

/// Full seat map response for the seat-selection screen.
class TripSeatMap extends Equatable {
  const TripSeatMap({
    required this.tripId,
    required this.referenceNumber,
    required this.vehicleType,
    required this.stops,
    required this.seats,
  });

  factory TripSeatMap.fromJson(Map<String, dynamic> json) {
    final trip = json['trip'] as Map<String, dynamic>? ?? const {};
    return TripSeatMap(
      tripId: trip['id'] as String? ?? '',
      referenceNumber: trip['reference_number'] as String? ?? '',
      vehicleType: trip['vehicle_type'] as String? ?? 'Bus',
      stops: (json['stops'] as List<dynamic>? ?? const [])
          .map((s) => TripStop.fromJson(s as Map<String, dynamic>))
          .toList(),
      seats: (json['seats'] as List<dynamic>? ?? const [])
          .map((s) => SeatInfo.fromJson(s as Map<String, dynamic>))
          .toList(),
    );
  }

  final String tripId;
  final String referenceNumber;
  final String vehicleType;
  final List<TripStop> stops;
  final List<SeatInfo> seats;

  @override
  List<Object?> get props => [tripId, referenceNumber, stops, seats];
}
