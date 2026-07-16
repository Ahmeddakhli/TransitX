import 'package:equatable/equatable.dart';

/// One result row from `GET /trips` (fare is integer piastres).
class TripSummary extends Equatable {
  const TripSummary({
    required this.id,
    required this.referenceNumber,
    required this.departureAt,
    required this.arrivalAt,
    required this.fareAmount,
    required this.availableSeatsCount,
    this.vehicleType = 'Bus',
    this.amenities = const [],
    this.currency = 'EGP',
  });

  factory TripSummary.fromJson(Map<String, dynamic> json) {
    final vehicle = json['vehicle'] as Map<String, dynamic>? ?? const {};
    return TripSummary(
      id: json['id'] as String,
      referenceNumber: json['reference_number'] as String? ?? '',
      departureAt: DateTime.parse(json['departure_at'] as String),
      arrivalAt: DateTime.parse(json['arrival_at'] as String),
      vehicleType: vehicle['type'] as String? ?? 'Bus',
      amenities: (vehicle['amenities'] as List<dynamic>? ?? const [])
          .map((a) => a.toString())
          .toList(),
      fareAmount: (json['fare_amount'] as num?)?.toInt() ?? 0,
      currency: json['currency'] as String? ?? 'EGP',
      availableSeatsCount:
          (json['available_seats_count'] as num?)?.toInt() ?? 0,
    );
  }

  final String id;
  final String referenceNumber;
  final DateTime departureAt;
  final DateTime arrivalAt;
  final String vehicleType;
  final List<String> amenities;
  final int fareAmount;
  final String currency;
  final int availableSeatsCount;

  @override
  List<Object?> get props =>
      [id, referenceNumber, departureAt, arrivalAt, fareAmount];
}
