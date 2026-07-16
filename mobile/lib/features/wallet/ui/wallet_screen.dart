import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:intl/intl.dart' as intl;

import '../../../core/l10n/app_strings.dart';
import '../../../core/money.dart';
import '../bloc/wallet_bloc.dart';
import '../models/wallet.dart';

class WalletScreen extends StatelessWidget {
  const WalletScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('wallet'))),
      body: BlocConsumer<WalletBloc, WalletState>(
        listenWhen: (previous, current) =>
            current.error != null || current.topUpResult != null,
        listener: (context, state) {
          if (state.error != null) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text(state.error!)),
            );
          } else if (state.topUpResult != null) {
            final reference = state.topUpResult!['reference_code'] ??
                state.topUpResult!['redirect_url'];
            if (reference != null) {
              ScaffoldMessenger.of(context).showSnackBar(
                SnackBar(content: Text('Top-up initiated: $reference')),
              );
            }
          }
        },
        builder: (context, state) {
          switch (state.status) {
            case WalletStatus.initial:
            case WalletStatus.loading:
              return const Center(child: CircularProgressIndicator());
            case WalletStatus.failure:
              return Center(child: Text(state.error ?? 'Error'));
            case WalletStatus.loaded:
              final wallet = state.wallet!;
              return RefreshIndicator(
                onRefresh: () async =>
                    context.read<WalletBloc>().add(const WalletRequested()),
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(16),
                  children: [
                    _BalanceCard(wallet: wallet, strings: strings),
                    const SizedBox(height: 16),
                    Text(
                      strings.get('transactions'),
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 8),
                    if (state.transactions.isEmpty)
                      const Padding(
                        padding: EdgeInsets.all(24),
                        child: Center(child: Text('No transactions yet')),
                      )
                    else
                      ...state.transactions
                          .map((tx) => _TransactionTile(transaction: tx)),
                  ],
                ),
              );
          }
        },
      ),
    );
  }
}

class _BalanceCard extends StatelessWidget {
  const _BalanceCard({required this.wallet, required this.strings});

  final Wallet wallet;
  final AppStrings strings;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Card(
      color: scheme.primaryContainer,
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(strings.get('balance')),
            const SizedBox(height: 4),
            Text(
              formatPiastres(wallet.balance, currency: wallet.currency),
              style: Theme.of(context).textTheme.headlineMedium,
            ),
            if (wallet.reservedBalance > 0)
              Text(
                'Reserved: ${formatPiastres(wallet.reservedBalance, currency: wallet.currency)}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            const SizedBox(height: 12),
            BlocBuilder<WalletBloc, WalletState>(
              builder: (context, state) => FilledButton.icon(
                onPressed: state.topUpInProgress
                    ? null
                    : () => _showTopUpSheet(context),
                icon: const Icon(Icons.add),
                label: Text(strings.get('top_up')),
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _showTopUpSheet(BuildContext context) {
    final bloc = context.read<WalletBloc>();
    final controller = TextEditingController();
    var gateway = 'paymob';

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (sheetContext, setState) => Padding(
          padding: EdgeInsets.only(
            left: 16,
            right: 16,
            top: 16,
            bottom: MediaQuery.of(sheetContext).viewInsets.bottom + 16,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                strings.get('top_up'),
                style: Theme.of(sheetContext).textTheme.titleMedium,
              ),
              const SizedBox(height: 16),
              TextField(
                controller: controller,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(
                  labelText: 'Amount (EGP)',
                  prefixIcon: Icon(Icons.payments_outlined),
                ),
              ),
              const SizedBox(height: 16),
              SegmentedButton<String>(
                segments: const [
                  ButtonSegment(value: 'paymob', label: Text('Card')),
                  ButtonSegment(value: 'fawry', label: Text('Fawry')),
                ],
                selected: {gateway},
                onSelectionChanged: (selection) =>
                    setState(() => gateway = selection.first),
              ),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: () {
                  final pounds = int.tryParse(controller.text.trim());
                  if (pounds != null && pounds > 0) {
                    bloc.add(WalletTopUpRequested(
                      amount: pounds * 100,
                      gateway: gateway,
                    ));
                    Navigator.of(sheetContext).pop();
                  }
                },
                child: Text(strings.get('top_up')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _TransactionTile extends StatelessWidget {
  const _TransactionTile({required this.transaction});

  final WalletTransaction transaction;

  @override
  Widget build(BuildContext context) {
    final credit = transaction.isCredit;
    final sign = credit ? '+' : '-';
    final color = credit ? Colors.green : Theme.of(context).colorScheme.error;

    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(
        credit ? Icons.south_west : Icons.north_east,
        color: color,
      ),
      title: Text(transaction.description ?? transaction.type),
      subtitle: transaction.createdAt != null
          ? Text(intl.DateFormat.yMMMd().add_Hm()
              .format(transaction.createdAt!.toLocal()))
          : null,
      trailing: Text(
        '$sign${formatPiastres(transaction.amount.abs())}',
        style: TextStyle(color: color, fontWeight: FontWeight.w600),
      ),
    );
  }
}
