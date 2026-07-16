import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:transitx_mobile/core/api/api_exception.dart';
import 'package:transitx_mobile/features/booking/bloc/checkout_bloc.dart';
import 'package:transitx_mobile/features/booking/data/booking_repository.dart';
import 'package:transitx_mobile/features/booking/models/booking.dart';
import 'package:transitx_mobile/features/trip_search/bloc/seat_map_cubit.dart';
import 'package:transitx_mobile/features/trip_search/data/trip_repository.dart';
import 'package:transitx_mobile/features/trip_search/models/seat_map.dart';

class MockBookingRepository extends Mock implements BookingRepository {}

class MockTripRepository extends Mock implements TripRepository {}

const _booking = Booking(
  id: 'b-1',
  referenceNumber: 'TX-BK-20260716-0001',
  status: 'confirmed',
  seatLabel: '1A',
  fareAmount: 15000,
  totalAmount: 15000,
  qrCode: 'data:image/png;base64,eyJyZWYiOiJUWC1CSy0yMDI2MDcxNi0wMDAxIn0=',
);

TripSeatMap _seatMap() => TripSeatMap.fromJson({
      'trip': {
        'id': 't-1',
        'reference_number': 'TRX-001',
        'vehicle_type': 'VIP Bus',
      },
      'stops': [
        {'id': 's-1', 'sequence_order': 1, 'station_id': 'st-1'},
        {'id': 's-2', 'sequence_order': 2, 'station_id': 'st-2'},
        {'id': 's-3', 'sequence_order': 3, 'station_id': 'st-3'},
      ],
      'seats': [
        {
          'id': 'seat-1',
          'label': '1A',
          'row_number': 1,
          'position': 'window',
          'segments': [
            {'from': 1, 'to': 2, 'available': true},
            {'from': 2, 'to': 3, 'available': false},
          ],
        },
        {
          'id': 'seat-2',
          'label': '1B',
          'row_number': 1,
          'position': 'aisle',
          'segments': [
            {'from': 1, 'to': 2, 'available': true},
            {'from': 2, 'to': 3, 'available': true},
          ],
        },
      ],
    });

void main() {
  group('SeatMapCubit', () {
    late MockTripRepository tripRepository;

    setUp(() {
      tripRepository = MockTripRepository();
      when(() => tripRepository.seatMap('t-1'))
          .thenAnswer((_) async => _seatMap());
    });

    blocTest<SeatMapCubit, SeatMapState>(
      'loads the seat map and defaults to the full route segment',
      build: () => SeatMapCubit(repository: tripRepository),
      act: (cubit) => cubit.load('t-1'),
      verify: (cubit) {
        expect(cubit.state.status, SeatMapStatus.loaded);
        expect(cubit.state.pickupStop!.sequenceOrder, 1);
        expect(cubit.state.dropoffStop!.sequenceOrder, 3);
      },
    );

    blocTest<SeatMapCubit, SeatMapState>(
      'seat occupied on a later segment stays available for a shorter one '
      '(dynamic seat reuse)',
      build: () => SeatMapCubit(repository: tripRepository),
      act: (cubit) async {
        await cubit.load('t-1');
        // Full route: seat-1 blocked (segment 2→3 taken), seat-2 free.
        final fullRouteSeat1 = cubit.state
            .isSeatAvailable(cubit.state.seatMap!.seats.first);
        expect(fullRouteSeat1, isFalse);

        // Shrink to segment 1→2: seat-1 becomes available.
        cubit.selectDropoff(cubit.state.seatMap!.stops[1]);
        expect(
          cubit.state.isSeatAvailable(cubit.state.seatMap!.seats.first),
          isTrue,
        );
      },
    );

    blocTest<SeatMapCubit, SeatMapState>(
      'ignores selecting a seat that is unavailable for the segment',
      build: () => SeatMapCubit(repository: tripRepository),
      act: (cubit) async {
        await cubit.load('t-1');
        cubit.selectSeat(cubit.state.seatMap!.seats.first); // blocked seat
      },
      verify: (cubit) => expect(cubit.state.selectedSeat, isNull),
    );
  });

  group('CheckoutBloc', () {
    late MockBookingRepository repository;

    setUp(() {
      repository = MockBookingRepository();
    });

    blocTest<CheckoutBloc, CheckoutState>(
      'submits a booking with the selected payment method and coupon',
      build: () {
        when(() => repository.create(
              tripId: any(named: 'tripId'),
              seatId: any(named: 'seatId'),
              pickupStopId: any(named: 'pickupStopId'),
              dropoffStopId: any(named: 'dropoffStopId'),
              paymentMethod: any(named: 'paymentMethod'),
              couponCode: any(named: 'couponCode'),
            )).thenAnswer((_) async => _booking);
        return CheckoutBloc(repository: repository);
      },
      act: (bloc) => bloc
        ..add(const CheckoutCouponChanged('SAVE10'))
        ..add(const CheckoutSubmitted(
          tripId: 't-1',
          seatId: 'seat-2',
          pickupStopId: 's-1',
          dropoffStopId: 's-3',
        )),
      expect: () => [
        const CheckoutState(couponCode: 'SAVE10'),
        const CheckoutState(
          status: CheckoutStatus.submitting,
          couponCode: 'SAVE10',
        ),
        const CheckoutState(
          status: CheckoutStatus.success,
          couponCode: 'SAVE10',
          booking: _booking,
        ),
      ],
      verify: (_) {
        verify(() => repository.create(
              tripId: 't-1',
              seatId: 'seat-2',
              pickupStopId: 's-1',
              dropoffStopId: 's-3',
              paymentMethod: 'wallet',
              couponCode: 'SAVE10',
            )).called(1);
      },
    );

    blocTest<CheckoutBloc, CheckoutState>(
      'surfaces the server message when the seat segment is already booked',
      build: () {
        when(() => repository.create(
              tripId: any(named: 'tripId'),
              seatId: any(named: 'seatId'),
              pickupStopId: any(named: 'pickupStopId'),
              dropoffStopId: any(named: 'dropoffStopId'),
              paymentMethod: any(named: 'paymentMethod'),
              couponCode: any(named: 'couponCode'),
            )).thenThrow(const ApiException(
          'Seat is already booked for this segment.',
          statusCode: 422,
        ));
        return CheckoutBloc(repository: repository);
      },
      act: (bloc) => bloc.add(const CheckoutSubmitted(
        tripId: 't-1',
        seatId: 'seat-1',
        pickupStopId: 's-1',
        dropoffStopId: 's-3',
      )),
      expect: () => [
        const CheckoutState(status: CheckoutStatus.submitting),
        const CheckoutState(
          status: CheckoutStatus.failure,
          error: 'Seat is already booked for this segment.',
        ),
      ],
    );
  });

  group('Booking model', () {
    test('decodes the QR data URI back to the JSON payload', () {
      expect(_booking.qrPayload, '{"ref":"TX-BK-20260716-0001"}');
    });

    test('only pending/confirmed bookings are cancellable', () {
      expect(_booking.isCancellable, isTrue);
      expect(
        const Booking(id: 'b', referenceNumber: 'r', status: 'completed')
            .isCancellable,
        isFalse,
      );
    });
  });
}
