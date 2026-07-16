import 'package:equatable/equatable.dart';

/// A trip assigned to the authenticated driver (`GET /driver/trips`).
class DriverTrip extends Equatable {
  const DriverTrip({
    required this.id,
    required this.referenceNumber,
    required this.status,
    this.routeName,
    this.departureTime,
    this.passengersCount = 0,
  });

  factory DriverTrip.fromJson(Map<String, dynamic> json) => DriverTrip(
        id: json['id'] as String,
        referenceNumber: json['reference_number'] as String? ?? '',
        routeName: json['route_name'] as String?,
        departureTime: json['departure_time'] != null
            ? DateTime.tryParse(json['departure_time'] as String)
            : null,
        status: json['status'] as String? ?? 'scheduled',
        passengersCount: (json['passengers_count'] as num?)?.toInt() ?? 0,
      );

  final String id;
  final String referenceNumber;
  final String? routeName;
  final DateTime? departureTime;
  final String status;
  final int passengersCount;

  bool get isActive => status == 'in_progress' || status == 'boarding';

  @override
  List<Object?> get props => [id, referenceNumber, status, passengersCount];
}

/// A passenger row inside a manifest stop group.
class ManifestPassenger extends Equatable {
  const ManifestPassenger({
    required this.bookingId,
    required this.referenceNumber,
    required this.passengerName,
    required this.status,
    this.passengerPhone,
    this.seatLabel,
    this.boardedAt,
  });

  factory ManifestPassenger.fromJson(Map<String, dynamic> json) =>
      ManifestPassenger(
        bookingId: json['id'] as String,
        referenceNumber: json['reference_number'] as String? ?? '',
        passengerName: json['passenger_name'] as String? ?? 'N/A',
        passengerPhone: json['passenger_phone'] as String?,
        seatLabel: json['seat_label'] as String?,
        status: json['status'] as String? ?? 'confirmed',
        boardedAt: json['boarded_at'] as String?,
      );

  final String bookingId;
  final String referenceNumber;
  final String passengerName;
  final String? passengerPhone;
  final String? seatLabel;
  final String status;
  final String? boardedAt;

  bool get isBoarded => status == 'boarded';

  ManifestPassenger copyWith({String? status, String? boardedAt}) =>
      ManifestPassenger(
        bookingId: bookingId,
        referenceNumber: referenceNumber,
        passengerName: passengerName,
        passengerPhone: passengerPhone,
        seatLabel: seatLabel,
        status: status ?? this.status,
        boardedAt: boardedAt ?? this.boardedAt,
      );

  @override
  List<Object?> get props => [bookingId, referenceNumber, status, boardedAt];
}

/// Manifest passengers grouped under a pickup stop.
class ManifestStop extends Equatable {
  const ManifestStop({
    required this.stopId,
    required this.stopName,
    required this.sequenceOrder,
    required this.scheduledTime,
    required this.passengers,
  });

  factory ManifestStop.fromJson(Map<String, dynamic> json) => ManifestStop(
        stopId: json['stop_id'] as String,
        stopName: json['stop_name'] as String? ?? 'Stop',
        sequenceOrder: (json['sequence_order'] as num?)?.toInt() ?? 0,
        scheduledTime: json['scheduled_time'] as String? ?? '',
        passengers: (json['passengers'] as List<dynamic>? ?? const [])
            .map((p) => ManifestPassenger.fromJson(p as Map<String, dynamic>))
            .toList(),
      );

  final String stopId;
  final String stopName;
  final int sequenceOrder;
  final String scheduledTime;
  final List<ManifestPassenger> passengers;

  @override
  List<Object?> get props => [stopId, sequenceOrder, passengers];
}

/// Full manifest for one trip (`GET /driver/trips/{id}/manifest`).
class TripManifest extends Equatable {
  const TripManifest({
    required this.tripId,
    required this.referenceNumber,
    required this.status,
    this.routeName,
    this.stops = const [],
  });

  factory TripManifest.fromJson(Map<String, dynamic> json) {
    final trip = json['trip'] as Map<String, dynamic>? ?? const {};
    return TripManifest(
      tripId: trip['id'] as String? ?? '',
      referenceNumber: trip['reference_number'] as String? ?? '',
      routeName: trip['route_name'] as String?,
      status: trip['status'] as String? ?? 'scheduled',
      stops: (json['stops'] as List<dynamic>? ?? const [])
          .map((s) => ManifestStop.fromJson(s as Map<String, dynamic>))
          .toList(),
    );
  }

  final String tripId;
  final String referenceNumber;
  final String? routeName;
  final String status;
  final List<ManifestStop> stops;

  /// Finds a booking by the `ref` field scanned from a passenger QR.
  ManifestPassenger? findByReference(String referenceNumber) {
    for (final stop in stops) {
      for (final passenger in stop.passengers) {
        if (passenger.referenceNumber == referenceNumber) {
          return passenger;
        }
      }
    }
    return null;
  }

  @override
  List<Object?> get props => [tripId, referenceNumber, status, stops];
}
