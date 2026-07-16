import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/trip_repository.dart';
import '../models/station.dart';
import '../models/trip_summary.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class TripSearchEvent extends Equatable {
  const TripSearchEvent();

  @override
  List<Object?> get props => const [];
}

final class TripSearchSubmitted extends TripSearchEvent {
  const TripSearchSubmitted({
    required this.origin,
    required this.destination,
    required this.date,
  });

  final Station origin;
  final Station destination;
  final DateTime date;

  @override
  List<Object?> get props => [origin, destination, date];
}

// ── States ─────────────────────────────────────────────────────────

enum TripSearchStatus { initial, loading, loaded, failure }

final class TripSearchState extends Equatable {
  const TripSearchState({
    this.status = TripSearchStatus.initial,
    this.trips = const [],
    this.origin,
    this.destination,
    this.date,
    this.error,
  });

  final TripSearchStatus status;
  final List<TripSummary> trips;
  final Station? origin;
  final Station? destination;
  final DateTime? date;
  final String? error;

  TripSearchState copyWith({
    TripSearchStatus? status,
    List<TripSummary>? trips,
    Station? origin,
    Station? destination,
    DateTime? date,
    String? error,
  }) =>
      TripSearchState(
        status: status ?? this.status,
        trips: trips ?? this.trips,
        origin: origin ?? this.origin,
        destination: destination ?? this.destination,
        date: date ?? this.date,
        error: error,
      );

  @override
  List<Object?> get props => [status, trips, origin, destination, date, error];
}

// ── Bloc ───────────────────────────────────────────────────────────

class TripSearchBloc extends Bloc<TripSearchEvent, TripSearchState> {
  TripSearchBloc({required TripRepository repository})
      : _repository = repository,
        super(const TripSearchState()) {
    on<TripSearchSubmitted>(_onSubmitted);
  }

  final TripRepository _repository;

  Future<void> _onSubmitted(
    TripSearchSubmitted event,
    Emitter<TripSearchState> emit,
  ) async {
    emit(state.copyWith(
      status: TripSearchStatus.loading,
      origin: event.origin,
      destination: event.destination,
      date: event.date,
    ));
    try {
      final trips = await _repository.search(
        originStationId: event.origin.id,
        destinationStationId: event.destination.id,
        departureDate: event.date,
      );
      emit(state.copyWith(status: TripSearchStatus.loaded, trips: trips));
    } on ApiException catch (e) {
      emit(state.copyWith(status: TripSearchStatus.failure, error: e.message));
    }
  }
}
