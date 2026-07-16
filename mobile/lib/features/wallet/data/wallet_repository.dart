import '../../../core/api/api_client.dart';
import '../models/wallet.dart';

/// Wallet balance, ledger history and gateway top-ups.
class WalletRepository {
  WalletRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<Wallet> wallet() async {
    final data = await _api.get('/wallet') as Map<String, dynamic>;
    return Wallet.fromJson(data['wallet'] as Map<String, dynamic>);
  }

  Future<List<WalletTransaction>> transactions({int page = 1}) async {
    final data = await _api.get('/wallet/transactions', query: {
      'page': page,
    }) as Map<String, dynamic>;

    return (data['transactions'] as List<dynamic>? ?? const [])
        .map((t) => WalletTransaction.fromJson(t as Map<String, dynamic>))
        .toList();
  }

  /// Enabled gateways for this tenant (paymob / fawry / stripe / wallet).
  Future<List<String>> paymentMethods() async {
    final data = await _api.get('/payments/methods') as Map<String, dynamic>;
    return (data['methods'] as List<dynamic>? ?? const [])
        .map((m) => m is Map<String, dynamic>
            ? (m['key'] ?? m['name'] ?? m.toString()).toString()
            : m.toString())
        .toList();
  }

  /// Initiates a top-up; returns the raw gateway payload (redirect URL or
  /// Fawry cash reference code).
  Future<Map<String, dynamic>> topUp({
    required int amount,
    required String gateway,
  }) async {
    final data = await _api.post('/wallet/topup', body: {
      'amount': amount,
      'gateway': gateway,
    });
    return data is Map<String, dynamic> ? data : {'result': data};
  }
}
