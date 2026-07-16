import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:transitx_mobile/core/api/api_exception.dart';
import 'package:transitx_mobile/core/money.dart';
import 'package:transitx_mobile/features/wallet/bloc/wallet_bloc.dart';
import 'package:transitx_mobile/features/wallet/data/wallet_repository.dart';
import 'package:transitx_mobile/features/wallet/models/wallet.dart';

class MockWalletRepository extends Mock implements WalletRepository {}

const _wallet = Wallet(id: 'w-1', balance: 50000, reservedBalance: 10000);

const _transactions = [
  WalletTransaction(
      id: 'tx-1', type: 'credit', amount: 50000, balanceAfter: 50000),
];

void main() {
  late MockWalletRepository repository;

  setUp(() {
    repository = MockWalletRepository();
    when(() => repository.wallet()).thenAnswer((_) async => _wallet);
    when(() => repository.transactions())
        .thenAnswer((_) async => _transactions);
  });

  group('WalletBloc', () {
    blocTest<WalletBloc, WalletState>(
      'loads balance and transaction history together',
      build: () => WalletBloc(repository: repository),
      act: (bloc) => bloc.add(const WalletRequested()),
      expect: () => [
        const WalletState(status: WalletStatus.loading),
        const WalletState(
          status: WalletStatus.loaded,
          wallet: _wallet,
          transactions: _transactions,
        ),
      ],
    );

    blocTest<WalletBloc, WalletState>(
      'initiates a top-up then refreshes the balance',
      build: () {
        when(() => repository.topUp(amount: 10000, gateway: 'fawry'))
            .thenAnswer((_) async => {'reference_code': 'FWR-123'});
        return WalletBloc(repository: repository);
      },
      act: (bloc) =>
          bloc.add(const WalletTopUpRequested(amount: 10000, gateway: 'fawry')),
      expect: () => [
        const WalletState(topUpInProgress: true),
        const WalletState(topUpResult: {'reference_code': 'FWR-123'}),
        const WalletState(
          status: WalletStatus.loaded,
          wallet: _wallet,
          transactions: _transactions,
        ),
      ],
      verify: (_) {
        verify(() => repository.topUp(amount: 10000, gateway: 'fawry'))
            .called(1);
      },
    );

    blocTest<WalletBloc, WalletState>(
      'keeps the wallet visible when a top-up fails',
      build: () {
        when(() => repository.topUp(
              amount: any(named: 'amount'),
              gateway: any(named: 'gateway'),
            )).thenThrow(const ApiException('Gateway unavailable'));
        return WalletBloc(repository: repository);
      },
      seed: () => const WalletState(
        status: WalletStatus.loaded,
        wallet: _wallet,
        transactions: _transactions,
      ),
      act: (bloc) => bloc
          .add(const WalletTopUpRequested(amount: 10000, gateway: 'paymob')),
      expect: () => [
        const WalletState(
          status: WalletStatus.loaded,
          wallet: _wallet,
          transactions: _transactions,
          topUpInProgress: true,
        ),
        const WalletState(
          status: WalletStatus.loaded,
          wallet: _wallet,
          transactions: _transactions,
          error: 'Gateway unavailable',
        ),
      ],
    );
  });

  group('money formatting', () {
    test('renders integer piastres without floating point', () {
      expect(formatPiastres(15000), '150.00 EGP');
      expect(formatPiastres(1), '0.01 EGP');
      expect(formatPiastres(123456789), '1,234,567.89 EGP');
    });

    test('available balance subtracts the reserved amount', () {
      expect(_wallet.availableBalance, 40000);
    });
  });
}
