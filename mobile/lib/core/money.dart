import 'package:intl/intl.dart';

/// All money in TransitX is integer piastres (1 EGP = 100 piastres) —
/// the client never does floating-point arithmetic on amounts, only
/// formatting at the display boundary.
String formatPiastres(int piastres, {String currency = 'EGP'}) {
  final pounds = piastres ~/ 100;
  final fraction = (piastres.abs() % 100).toString().padLeft(2, '0');
  final grouped = NumberFormat.decimalPattern('en').format(pounds);
  return '$grouped.$fraction $currency';
}
