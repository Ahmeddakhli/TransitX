import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/trip_repository.dart';
import '../models/seat_map.dart';

enum SeatMapStatus { loading, loaded, failure }

final class SeatMapState extends Equatable {
  const SeatMapState({
    this.status = SeatMapStatus.loading,
    this.seatMap,
    this.pickupStop,
    this.dropoffStop,
    this.selectedSeat,
    this.error,
  });

  final SeatMapStatus status;
  final TripSeatMap? seatMap;
  final TripStop? pickupStop;
  final TripStop? dropoffStop;
  final SeatInfo? selectedSeat;
  final String? error;

  bool get canProceed =>
      pickupStop != null && dropoffStop != null && selectedSeat != null;

  /// Seats selectable for the chosen pickup→dropoff segment.
  bool isSeatAvailable(SeatInfo seat) {
    final from = pickupStop?.sequenceOrder;
    final to = dropoffStop?.sequenceOrder;
    if (from == null || to == null) {
      return false;
    }
    return seat.availableFor(from, to);
  }

  SeatMapState copyWith({
    SeatMapStatus? status,
    TripSeatMap? seatMap,
    TripStop? pickupStop,
    TripStop? dropoffStop,
    SeatInfo? selectedSeat,
    bool clearSeat = false,
    String? error,
  }) =>
      SeatMapState(
        status: status ?? this.status,
        seatMap: seatMap ?? this.seatMap,
        pickupStop: pickupStop ?? this.pickupStop,
        dropoffStop: dropoffStop ?? this.dropoffStop,
        selectedSeat: clearSeat ? null : (selectedSeat ?? this.selectedSeat),
        error: error,
      );

  @override
  List<Object?> get props =>
      [status, seatMap, pickupStop, dropoffStop, selectedSeat, error];
}

/// Drives the seat-selection screen: loads the map, tracks the chosen
/// segment and enforces per-segment seat availability (dynamic seat reuse).
class SeatMapCubit extends Cubit<SeatMapState> {
  SeatMapCubit({required TripRepository repository})
      : _repository = repository,
        super(const SeatMapState());

  final TripRepository _repository;

  Future<void> load(String tripId) async {
    emit(const SeatMapState());
    try {
      final map = await _repository.seatMap(tripId);
      TripStop? pickup;
      TripStop? dropoff;
      if (map.stops.isNotEmpty) {
        pickup = map.stops.first;
        dropoff = map.stops.last;
      }
      emit(SeatMapState(
        status: SeatMapStatus.loaded,
        seatMap: map,
        pickupStop: pickup,
        dropoffStop: dropoff,
      ));
    } on ApiException catch (e) {
      emit(SeatMapState(status: SeatMapStatus.failure, error: e.message));
    }
  }

  void selectPickup(TripStop stop) {
    var dropoff = state.dropoffStop;
    if (dropoff != null && dropoff.sequenceOrder <= stop.sequenceOrder) {
      dropoff = null;
    }
    emit(SeatMapState(
      status: state.status,
      seatMap: state.seatMap,
      pickupStop: stop,
      dropoffStop: dropoff,
    ));
  }

  void selectDropoff(TripStop stop) {
    emit(state.copyWith(dropoffStop: stop, clearSeat: true));
  }

  void selectSeat(SeatInfo seat) {
    if (!state.isSeatAvailable(seat)) {
      return;
    }
    emit(state.copyWith(selectedSeat: seat));
  }
}
