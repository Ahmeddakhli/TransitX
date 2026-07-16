import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/booking_repository.dart';
import '../models/booking.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class MyBookingsEvent extends Equatable {
  const MyBookingsEvent();

  @override
  List<Object?> get props => const [];
}

final class MyBookingsRequested extends MyBookingsEvent {
  const MyBookingsRequested();
}

final class BookingCancelRequested extends MyBookingsEvent {
  const BookingCancelRequested(this.bookingId, {this.reason});

  final String bookingId;
  final String? reason;

  @override
  List<Object?> get props => [bookingId, reason];
}

final class BookingRated extends MyBookingsEvent {
  const BookingRated(this.bookingId, {required this.stars, this.comment});

  final String bookingId;
  final int stars;
  final String? comment;

  @override
  List<Object?> get props => [bookingId, stars, comment];
}

// ── States ─────────────────────────────────────────────────────────

enum MyBookingsStatus { initial, loading, loaded, failure }

final class MyBookingsState extends Equatable {
  const MyBookingsState({
    this.status = MyBookingsStatus.initial,
    this.bookings = const [],
    this.error,
    this.notice,
  });

  final MyBookingsStatus status;
  final List<Booking> bookings;
  final String? error;

  /// One-shot feedback (cancelled / rated) for a snackbar.
  final String? notice;

  MyBookingsState copyWith({
    MyBookingsStatus? status,
    List<Booking>? bookings,
    String? error,
    String? notice,
  }) =>
      MyBookingsState(
        status: status ?? this.status,
        bookings: bookings ?? this.bookings,
        error: error,
        notice: notice,
      );

  @override
  List<Object?> get props => [status, bookings, error, notice];
}

// ── Bloc ───────────────────────────────────────────────────────────

class MyBookingsBloc extends Bloc<MyBookingsEvent, MyBookingsState> {
  MyBookingsBloc({required BookingRepository repository})
      : _repository = repository,
        super(const MyBookingsState()) {
    on<MyBookingsRequested>(_onRequested);
    on<BookingCancelRequested>(_onCancel);
    on<BookingRated>(_onRated);
  }

  final BookingRepository _repository;

  Future<void> _onRequested(
    MyBookingsRequested event,
    Emitter<MyBookingsState> emit,
  ) async {
    emit(state.copyWith(status: MyBookingsStatus.loading));
    try {
      final bookings = await _repository.myBookings();
      emit(state.copyWith(status: MyBookingsStatus.loaded, bookings: bookings));
    } on ApiException catch (e) {
      emit(state.copyWith(status: MyBookingsStatus.failure, error: e.message));
    }
  }

  Future<void> _onCancel(
    BookingCancelRequested event,
    Emitter<MyBookingsState> emit,
  ) async {
    try {
      await _repository.cancel(event.bookingId, reason: event.reason);
      final bookings = await _repository.myBookings();
      emit(state.copyWith(
        status: MyBookingsStatus.loaded,
        bookings: bookings,
        notice: 'Booking cancelled',
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(status: MyBookingsStatus.loaded, error: e.message));
    }
  }

  Future<void> _onRated(
    BookingRated event,
    Emitter<MyBookingsState> emit,
  ) async {
    try {
      await _repository.rate(
        event.bookingId,
        stars: event.stars,
        comment: event.comment,
      );
      emit(state.copyWith(notice: 'Thanks for your rating'));
    } on ApiException catch (e) {
      emit(state.copyWith(error: e.message));
    }
  }
}
