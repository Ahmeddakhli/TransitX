import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/booking_repository.dart';
import '../models/booking.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class CheckoutEvent extends Equatable {
  const CheckoutEvent();

  @override
  List<Object?> get props => const [];
}

final class CheckoutPaymentMethodChanged extends CheckoutEvent {
  const CheckoutPaymentMethodChanged(this.method);

  final String method;

  @override
  List<Object?> get props => [method];
}

final class CheckoutCouponChanged extends CheckoutEvent {
  const CheckoutCouponChanged(this.code);

  final String code;

  @override
  List<Object?> get props => [code];
}

final class CheckoutSubmitted extends CheckoutEvent {
  const CheckoutSubmitted({
    required this.tripId,
    required this.seatId,
    required this.pickupStopId,
    required this.dropoffStopId,
  });

  final String tripId;
  final String seatId;
  final String pickupStopId;
  final String dropoffStopId;

  @override
  List<Object?> get props => [tripId, seatId, pickupStopId, dropoffStopId];
}

// ── States ─────────────────────────────────────────────────────────

enum CheckoutStatus { idle, submitting, success, failure }

final class CheckoutState extends Equatable {
  const CheckoutState({
    this.status = CheckoutStatus.idle,
    this.paymentMethod = 'wallet',
    this.couponCode = '',
    this.booking,
    this.error,
  });

  final CheckoutStatus status;
  final String paymentMethod;
  final String couponCode;

  /// Confirmed booking (set on success) — carries the QR ticket payload.
  final Booking? booking;
  final String? error;

  CheckoutState copyWith({
    CheckoutStatus? status,
    String? paymentMethod,
    String? couponCode,
    Booking? booking,
    String? error,
  }) =>
      CheckoutState(
        status: status ?? this.status,
        paymentMethod: paymentMethod ?? this.paymentMethod,
        couponCode: couponCode ?? this.couponCode,
        booking: booking ?? this.booking,
        error: error,
      );

  @override
  List<Object?> get props =>
      [status, paymentMethod, couponCode, booking, error];
}

// ── Bloc ───────────────────────────────────────────────────────────

/// Submits the seat-selection outcome as a booking. Errors (seat taken,
/// insufficient balance, invalid coupon) surface as [CheckoutStatus.failure]
/// with the server message so the passenger can retry.
class CheckoutBloc extends Bloc<CheckoutEvent, CheckoutState> {
  CheckoutBloc({required BookingRepository repository})
      : _repository = repository,
        super(const CheckoutState()) {
    on<CheckoutPaymentMethodChanged>(
      (event, emit) => emit(state.copyWith(paymentMethod: event.method)),
    );
    on<CheckoutCouponChanged>(
      (event, emit) => emit(state.copyWith(couponCode: event.code)),
    );
    on<CheckoutSubmitted>(_onSubmitted);
  }

  final BookingRepository _repository;

  Future<void> _onSubmitted(
    CheckoutSubmitted event,
    Emitter<CheckoutState> emit,
  ) async {
    emit(state.copyWith(status: CheckoutStatus.submitting));
    try {
      final booking = await _repository.create(
        tripId: event.tripId,
        seatId: event.seatId,
        pickupStopId: event.pickupStopId,
        dropoffStopId: event.dropoffStopId,
        paymentMethod: state.paymentMethod,
        couponCode: state.couponCode.isEmpty ? null : state.couponCode,
      );
      emit(state.copyWith(status: CheckoutStatus.success, booking: booking));
    } on ApiException catch (e) {
      emit(state.copyWith(status: CheckoutStatus.failure, error: e.message));
    }
  }
}
