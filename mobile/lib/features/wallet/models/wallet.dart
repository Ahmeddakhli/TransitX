import 'package:equatable/equatable.dart';

/// Wallet balance snapshot from `GET /wallet` (integer piastres).
class Wallet extends Equatable {
  const Wallet({
    required this.id,
    required this.balance,
    required this.reservedBalance,
    this.currency = 'EGP',
  });

  factory Wallet.fromJson(Map<String, dynamic> json) => Wallet(
        id: json['id'] as String,
        balance: (json['balance'] as num?)?.toInt() ?? 0,
        reservedBalance: (json['reserved_balance'] as num?)?.toInt() ?? 0,
        currency: json['currency'] as String? ?? 'EGP',
      );

  final String id;
  final int balance;
  final int reservedBalance;
  final String currency;

  int get availableBalance => balance - reservedBalance;

  @override
  List<Object?> get props => [id, balance, reservedBalance, currency];
}

/// One immutable ledger entry from `GET /wallet/transactions`.
class WalletTransaction extends Equatable {
  const WalletTransaction({
    required this.id,
    required this.type,
    required this.amount,
    required this.balanceAfter,
    this.description,
    this.createdAt,
  });

  factory WalletTransaction.fromJson(Map<String, dynamic> json) =>
      WalletTransaction(
        id: json['id'] as String,
        type: json['type'] as String? ?? '',
        amount: (json['amount'] as num?)?.toInt() ?? 0,
        balanceAfter: (json['balance_after'] as num?)?.toInt() ?? 0,
        description: json['description'] as String?,
        createdAt: json['created_at'] != null
            ? DateTime.tryParse(json['created_at'] as String)
            : null,
      );

  final String id;
  final String type;
  final int amount;
  final int balanceAfter;
  final String? description;
  final DateTime? createdAt;

  bool get isCredit => type == 'credit' || type == 'topup' || type == 'refund';

  @override
  List<Object?> get props => [id, type, amount, balanceAfter];
}
