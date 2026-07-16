import 'dart:convert';

import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:transitx_mobile/features/driver/bloc/manifest_bloc.dart';
import 'package:transitx_mobile/features/driver/data/driver_repository.dart';
import 'package:transitx_mobile/features/driver/models/driver_trip.dart';

class MockDriverRepository extends Mock implements DriverRepository {}

TripManifest _manifest({String status = 'confirmed'}) =>
    TripManifest.fromJson({
      'trip': {
        'id': 't-1',
        'reference_number': 'TRX-001',
        'route_name': 'Cairo → Alex',
        'status': 'in_progress',
      },
      'stops': [
        {
          'stop_id': 's-1',
          'stop_name': 'Cairo Terminal',
          'sequence_order': 1,
          'scheduled_time': '08:00',
          'passengers': [
            {
              'id': 'b-1',
              'reference_number': 'TX-BK-20260716-0001',
              'passenger_name': 'Jane Doe',
              'seat_label': '1A',
              'status': status,
            },
          ],
        },
      ],
    });

/// The QR content the passenger ticket encodes.
final _qrValue = base64.encode(
  utf8.encode(jsonEncode({'ref': 'TX-BK-20260716-0001', 'trip': 't-1'})),
);

void main() {
  late MockDriverRepository repository;

  setUp(() {
    repository = MockDriverRepository();
    when(() => repository.manifest('t-1'))
        .thenAnswer((_) async => _manifest());
  });

  group('ManifestBloc boarding', () {
    blocTest<ManifestBloc, ManifestState>(
      'boards a passenger from a scanned QR payload',
      build: () {
        when(() => repository.board('b-1')).thenAnswer((_) async {});
        return ManifestBloc(repository: repository);
      },
      act: (bloc) async {
        bloc.add(const ManifestRequested('t-1'));
        await Future<void>.delayed(Duration.zero);
        when(() => repository.manifest('t-1'))
            .thenAnswer((_) async => _manifest(status: 'boarded'));
        bloc.add(PassengerScanned(_qrValue));
      },
      verify: (bloc) {
        verify(() => repository.board('b-1')).called(1);
        expect(bloc.state.scanResult, 'Boarded 1A — Jane Doe');
        expect(
          bloc.state.manifest!.findByReference('TX-BK-20260716-0001')!
              .isBoarded,
          isTrue,
        );
      },
    );

    blocTest<ManifestBloc, ManifestState>(
      'rejects a ticket that is not on the manifest',
      build: () => ManifestBloc(repository: repository),
      act: (bloc) async {
        bloc.add(const ManifestRequested('t-1'));
        await Future<void>.delayed(Duration.zero);
        bloc.add(PassengerScanned(base64
            .encode(utf8.encode(jsonEncode({'ref': 'TX-BK-XXXX-9999'})))));
      },
      verify: (bloc) {
        verifyNever(() => repository.board(any()));
        expect(bloc.state.scanResult, contains('not on this trip'));
      },
    );

    blocTest<ManifestBloc, ManifestState>(
      'does not re-board an already boarded passenger',
      build: () {
        when(() => repository.manifest('t-1'))
            .thenAnswer((_) async => _manifest(status: 'boarded'));
        return ManifestBloc(repository: repository);
      },
      act: (bloc) async {
        bloc.add(const ManifestRequested('t-1'));
        await Future<void>.delayed(Duration.zero);
        bloc.add(PassengerScanned(_qrValue));
      },
      verify: (bloc) {
        verifyNever(() => repository.board(any()));
        expect(bloc.state.scanResult, contains('already boarded'));
      },
    );

    blocTest<ManifestBloc, ManifestState>(
      'flags garbage QR content instead of crashing',
      build: () => ManifestBloc(repository: repository),
      act: (bloc) async {
        bloc.add(const ManifestRequested('t-1'));
        await Future<void>.delayed(Duration.zero);
        bloc.add(const PassengerScanned('https://not-a-ticket.example'));
      },
      verify: (bloc) =>
          expect(bloc.state.scanResult, 'Unrecognized QR code'),
    );
  });
}
