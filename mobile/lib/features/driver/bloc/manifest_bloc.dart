import 'dart:convert';

import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/driver_repository.dart';
import '../models/driver_trip.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class ManifestEvent extends Equatable {
  const ManifestEvent();

  @override
  List<Object?> get props => const [];
}

final class ManifestRequested extends ManifestEvent {
  const ManifestRequested(this.tripId);

  final String tripId;

  @override
  List<Object?> get props => [tripId];
}

/// A QR code was scanned at the door — board the matching passenger.
final class PassengerScanned extends ManifestEvent {
  const PassengerScanned(this.rawQrValue);

  final String rawQrValue;

  @override
  List<Object?> get props => [rawQrValue];
}

// ── States ─────────────────────────────────────────────────────────

enum ManifestStatus { initial, loading, loaded, failure }

final class ManifestState extends Equatable {
  const ManifestState({
    this.status = ManifestStatus.initial,
    this.manifest,
    this.error,
    this.scanResult,
  });

  final ManifestStatus status;
  final TripManifest? manifest;
  final String? error;

  /// One-shot feedback for the scanner overlay ("Boarded 12A — Jane Doe").
  final String? scanResult;

  ManifestState copyWith({
    ManifestStatus? status,
    TripManifest? manifest,
    String? error,
    String? scanResult,
  }) =>
      ManifestState(
        status: status ?? this.status,
        manifest: manifest ?? this.manifest,
        error: error,
        scanResult: scanResult,
      );

  @override
  List<Object?> get props => [status, manifest, error, scanResult];
}

// ── Bloc ───────────────────────────────────────────────────────────

/// Loads the manifest and resolves boarding scans. Passenger QR tickets
/// encode base64 JSON `{"ref": "TX-BK-...", ...}`; the scan is matched
/// against the manifest by reference number then boarded via the API.
class ManifestBloc extends Bloc<ManifestEvent, ManifestState> {
  ManifestBloc({required DriverRepository repository})
      : _repository = repository,
        super(const ManifestState()) {
    on<ManifestRequested>(_onRequested);
    on<PassengerScanned>(_onScanned);
  }

  final DriverRepository _repository;

  Future<void> _onRequested(
    ManifestRequested event,
    Emitter<ManifestState> emit,
  ) async {
    emit(state.copyWith(status: ManifestStatus.loading));
    try {
      final manifest = await _repository.manifest(event.tripId);
      emit(state.copyWith(status: ManifestStatus.loaded, manifest: manifest));
    } on ApiException catch (e) {
      emit(state.copyWith(status: ManifestStatus.failure, error: e.message));
    }
  }

  Future<void> _onScanned(
    PassengerScanned event,
    Emitter<ManifestState> emit,
  ) async {
    final manifest = state.manifest;
    if (manifest == null) {
      return;
    }

    final reference = _extractReference(event.rawQrValue);
    if (reference == null) {
      emit(state.copyWith(scanResult: 'Unrecognized QR code'));
      return;
    }

    final passenger = manifest.findByReference(reference);
    if (passenger == null) {
      emit(state.copyWith(scanResult: 'Ticket $reference is not on this trip'));
      return;
    }
    if (passenger.isBoarded) {
      emit(state.copyWith(
        scanResult: '${passenger.passengerName} already boarded',
      ));
      return;
    }

    try {
      await _repository.board(passenger.bookingId);
      final refreshed = await _repository.manifest(manifest.tripId);
      emit(state.copyWith(
        manifest: refreshed,
        scanResult:
            'Boarded ${passenger.seatLabel ?? ''} — ${passenger.passengerName}',
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(scanResult: e.message));
    }
  }

  /// Accepts either the raw base64 QR payload or a bare reference number.
  String? _extractReference(String rawValue) {
    if (rawValue.startsWith('TX-BK-')) {
      return rawValue;
    }
    try {
      final decoded = jsonDecode(utf8.decode(base64.decode(rawValue.trim())));
      if (decoded is Map<String, dynamic>) {
        return decoded['ref'] as String?;
      }
    } on FormatException {
      // Not base64/JSON — fall through.
    }
    return null;
  }
}
