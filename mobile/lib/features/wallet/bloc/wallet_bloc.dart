import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/wallet_repository.dart';
import '../models/wallet.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class WalletEvent extends Equatable {
  const WalletEvent();

  @override
  List<Object?> get props => const [];
}

/// Load (or refresh) balance + recent transactions together.
final class WalletRequested extends WalletEvent {
  const WalletRequested();
}

final class WalletTopUpRequested extends WalletEvent {
  const WalletTopUpRequested({required this.amount, required this.gateway});

  /// Integer piastres.
  final int amount;
  final String gateway;

  @override
  List<Object?> get props => [amount, gateway];
}

// ── States ─────────────────────────────────────────────────────────

enum WalletStatus { initial, loading, loaded, failure }

final class WalletState extends Equatable {
  const WalletState({
    this.status = WalletStatus.initial,
    this.wallet,
    this.transactions = const [],
    this.topUpInProgress = false,
    this.topUpResult,
    this.error,
  });

  final WalletStatus status;
  final Wallet? wallet;
  final List<WalletTransaction> transactions;
  final bool topUpInProgress;

  /// Raw gateway payload (redirect URL / Fawry reference) from the last
  /// successful top-up initiation.
  final Map<String, dynamic>? topUpResult;
  final String? error;

  WalletState copyWith({
    WalletStatus? status,
    Wallet? wallet,
    List<WalletTransaction>? transactions,
    bool? topUpInProgress,
    Map<String, dynamic>? topUpResult,
    String? error,
  }) =>
      WalletState(
        status: status ?? this.status,
        wallet: wallet ?? this.wallet,
        transactions: transactions ?? this.transactions,
        topUpInProgress: topUpInProgress ?? this.topUpInProgress,
        topUpResult: topUpResult,
        error: error,
      );

  @override
  List<Object?> get props =>
      [status, wallet, transactions, topUpInProgress, topUpResult, error];
}

// ── Bloc ───────────────────────────────────────────────────────────

class WalletBloc extends Bloc<WalletEvent, WalletState> {
  WalletBloc({required WalletRepository repository})
      : _repository = repository,
        super(const WalletState()) {
    on<WalletRequested>(_onRequested);
    on<WalletTopUpRequested>(_onTopUp);
  }

  final WalletRepository _repository;

  Future<void> _onRequested(
    WalletRequested event,
    Emitter<WalletState> emit,
  ) async {
    emit(state.copyWith(status: WalletStatus.loading));
    try {
      final wallet = await _repository.wallet();
      final transactions = await _repository.transactions();
      emit(state.copyWith(
        status: WalletStatus.loaded,
        wallet: wallet,
        transactions: transactions,
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(status: WalletStatus.failure, error: e.message));
    }
  }

  Future<void> _onTopUp(
    WalletTopUpRequested event,
    Emitter<WalletState> emit,
  ) async {
    emit(state.copyWith(topUpInProgress: true));
    try {
      final result = await _repository.topUp(
        amount: event.amount,
        gateway: event.gateway,
      );
      emit(state.copyWith(topUpInProgress: false, topUpResult: result));

      // Refresh the balance — wallet-gateway top-ups settle synchronously.
      final wallet = await _repository.wallet();
      final transactions = await _repository.transactions();
      emit(state.copyWith(
        status: WalletStatus.loaded,
        wallet: wallet,
        transactions: transactions,
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(topUpInProgress: false, error: e.message));
    }
  }
}
