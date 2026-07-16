import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/driver_repository.dart';
import '../models/driver_trip.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class DriverTripsEvent extends Equatable {
  const DriverTripsEvent();

  @override
  List<Object?> get props => const [];
}

final class DriverTripsRequested extends DriverTripsEvent {
  const DriverTripsRequested();
}

final class DriverTripStatusChanged extends DriverTripsEvent {
  const DriverTripStatusChanged(
    this.tripId, {
    required this.status,
    this.delayMinutes,
    this.delayReason,
  });

  final String tripId;
  final String status;
  final int? delayMinutes;
  final String? delayReason;

  @override
  List<Object?> get props => [tripId, status, delayMinutes, delayReason];
}

// ── States ─────────────────────────────────────────────────────────

enum DriverTripsStatus { initial, loading, loaded, failure }

final class DriverTripsState extends Equatable {
  const DriverTripsState({
    this.status = DriverTripsStatus.initial,
    this.trips = const [],
    this.error,
    this.notice,
  });

  final DriverTripsStatus status;
  final List<DriverTrip> trips;
  final String? error;
  final String? notice;

  DriverTripsState copyWith({
    DriverTripsStatus? status,
    List<DriverTrip>? trips,
    String? error,
    String? notice,
  }) =>
      DriverTripsState(
        status: status ?? this.status,
        trips: trips ?? this.trips,
        error: error,
        notice: notice,
      );

  @override
  List<Object?> get props => [status, trips, error, notice];
}

// ── Bloc ───────────────────────────────────────────────────────────

class DriverTripsBloc extends Bloc<DriverTripsEvent, DriverTripsState> {
  DriverTripsBloc({required DriverRepository repository})
      : _repository = repository,
        super(const DriverTripsState()) {
    on<DriverTripsRequested>(_onRequested);
    on<DriverTripStatusChanged>(_onStatusChanged);
  }

  final DriverRepository _repository;

  Future<void> _onRequested(
    DriverTripsRequested event,
    Emitter<DriverTripsState> emit,
  ) async {
    emit(state.copyWith(status: DriverTripsStatus.loading));
    try {
      final trips = await _repository.trips();
      emit(state.copyWith(status: DriverTripsStatus.loaded, trips: trips));
    } on ApiException catch (e) {
      emit(state.copyWith(status: DriverTripsStatus.failure, error: e.message));
    }
  }

  Future<void> _onStatusChanged(
    DriverTripStatusChanged event,
    Emitter<DriverTripsState> emit,
  ) async {
    try {
      await _repository.updateStatus(
        event.tripId,
        status: event.status,
        delayMinutes: event.delayMinutes,
        delayReason: event.delayReason,
      );
      final trips = await _repository.trips();
      emit(state.copyWith(
        status: DriverTripsStatus.loaded,
        trips: trips,
        notice: 'Trip status updated',
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(error: e.message));
    }
  }
}
