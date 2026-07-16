/// Build flavors for the single TransitX codebase.
///
/// `passenger` and `driver` ship as separate store listings with their own
/// entrypoints (`flavors/passenger/main_passenger.dart`,
/// `flavors/driver/main_driver.dart`) but share all core infrastructure.
enum AppFlavor { passenger, driver }

/// Runtime configuration resolved at app bootstrap.
class AppConfig {
  const AppConfig({
    required this.flavor,
    this.apiBaseUrl = const String.fromEnvironment(
      'TRANSITX_API_URL',
      defaultValue: 'http://localhost:8000/api/v1',
    ),
    this.reverbKey = const String.fromEnvironment('TRANSITX_REVERB_KEY'),
    this.reverbHost = const String.fromEnvironment(
      'TRANSITX_REVERB_HOST',
      defaultValue: 'localhost',
    ),
    this.reverbPort = const int.fromEnvironment(
      'TRANSITX_REVERB_PORT',
      defaultValue: 8080,
    ),
  });

  final AppFlavor flavor;
  final String apiBaseUrl;
  final String reverbKey;
  final String reverbHost;
  final int reverbPort;

  bool get isDriver => flavor == AppFlavor.driver;

  /// Origin of the backend (scheme://host[:port]) without the API prefix,
  /// used for non-versioned endpoints such as `/broadcasting/auth`.
  String get backendOrigin {
    final uri = Uri.parse(apiBaseUrl);
    return Uri(scheme: uri.scheme, host: uri.host, port: uri.port).toString();
  }
}
