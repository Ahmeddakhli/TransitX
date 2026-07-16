import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../../core/l10n/app_strings.dart';
import '../bloc/manifest_bloc.dart';

/// Camera QR scanner for boarding: each detected code is resolved against
/// the manifest and boarded through the API by [ManifestBloc].
class BoardingScannerScreen extends StatefulWidget {
  const BoardingScannerScreen({super.key});

  @override
  State<BoardingScannerScreen> createState() => _BoardingScannerScreenState();
}

class _BoardingScannerScreenState extends State<BoardingScannerScreen> {
  final _controller = MobileScannerController();
  String? _lastValue;
  DateTime _lastScanAt = DateTime.fromMillisecondsSinceEpoch(0);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _onDetect(BarcodeCapture capture) {
    final raw = capture.barcodes.firstOrNull?.rawValue;
    if (raw == null) {
      return;
    }
    // Debounce repeat detections of the same code.
    final now = DateTime.now();
    if (raw == _lastValue &&
        now.difference(_lastScanAt) < const Duration(seconds: 3)) {
      return;
    }
    _lastValue = raw;
    _lastScanAt = now;
    context.read<ManifestBloc>().add(PassengerScanned(raw));
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings.get('scan_to_board'))),
      body: Stack(
        children: [
          MobileScanner(controller: _controller, onDetect: _onDetect),
          Align(
            alignment: Alignment.bottomCenter,
            child: BlocBuilder<ManifestBloc, ManifestState>(
              builder: (context, state) => state.scanResult != null
                  ? Container(
                      width: double.infinity,
                      color: Colors.black54,
                      padding: const EdgeInsets.all(16),
                      child: Text(
                        state.scanResult!,
                        textAlign: TextAlign.center,
                        style: const TextStyle(color: Colors.white),
                      ),
                    )
                  : const SizedBox.shrink(),
            ),
          ),
        ],
      ),
    );
  }
}
