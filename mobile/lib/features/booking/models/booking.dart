import 'dart:convert';

import 'package:equatable/equatable.dart';

/// A confirmed/pending booking (amounts are integer piastres).
class Booking extends Equatable {
  const Booking({
    required this.id,
    required this.referenceNumber,
    required this.status,
    this.seatLabel = '',
    this.fareAmount = 0,
    this.discountAmount = 0,
    this.taxAmount = 0,
    this.totalAmount = 0,
    this.currency = 'EGP',
    this.qrCode,
    this.tripReference,
    this.tripDeparture,
  });

  /// Parses the `POST /bookings` confirmation shape.
  factory Booking.fromJson(Map<String, dynamic> json) => Booking(
        id: json['id'] as String,
        referenceNumber: json['reference_number'] as String? ?? '',
        status: json['status'] as String? ?? 'pending',
        seatLabel: json['seat_label'] as String? ??
            (json['seat'] as Map<String, dynamic>?)?['label'] as String? ??
            '',
        fareAmount: (json['fare_amount'] as num?)?.toInt() ?? 0,
        discountAmount: (json['discount_amount'] as num?)?.toInt() ?? 0,
        taxAmount: (json['tax_amount'] as num?)?.toInt() ?? 0,
        totalAmount: (json['total_amount'] as num?)?.toInt() ?? 0,
        currency: json['currency'] as String? ?? 'EGP',
        qrCode: json['qr_code'] as String?,
        tripReference: (json['trip'] as Map<String, dynamic>?)
            ?['reference_number'] as String?,
        tripDeparture: (json['trip'] as Map<String, dynamic>?)
            ?['scheduled_departure'] as String?,
      );

  final String id;
  final String referenceNumber;
  final String status;
  final String seatLabel;
  final int fareAmount;
  final int discountAmount;
  final int taxAmount;
  final int totalAmount;
  final String currency;

  /// `data:image/png;base64,<base64 JSON payload>` from the API — the raw
  /// payload is what gets rendered as a QR image on the ticket.
  final String? qrCode;
  final String? tripReference;
  final String? tripDeparture;

  /// The QR content to encode client-side (decoded from the data URI).
  String? get qrPayload {
    final raw = qrCode;
    if (raw == null || raw.isEmpty) {
      return null;
    }
    final base64Part = raw.contains(',') ? raw.split(',').last : raw;
    try {
      return utf8.decode(base64.decode(base64Part));
    } on FormatException {
      return base64Part;
    }
  }

  bool get isCancellable => status == 'confirmed' || status == 'pending';

  @override
  List<Object?> get props =>
      [id, referenceNumber, status, seatLabel, totalAmount, qrCode];
}
