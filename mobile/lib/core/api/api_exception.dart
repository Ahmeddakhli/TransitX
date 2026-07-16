/// Uniform error surfaced to blocs/UI regardless of which of the two
/// backend error shapes produced it:
///
/// - controller errors: `{"success": false, "data": null, "message": "..."}`
/// - validation errors (422): `{"message": "...", "errors": {field: [msg]}}`
class ApiException implements Exception {
  const ApiException(
    this.message, {
    this.statusCode,
    this.fieldErrors = const {},
  });

  final String message;
  final int? statusCode;

  /// Per-field validation messages (only populated on 422 responses).
  final Map<String, List<String>> fieldErrors;

  bool get isUnauthenticated => statusCode == 401;
  bool get isValidation => statusCode == 422;

  /// First message for [field], if the server rejected it.
  String? fieldError(String field) => fieldErrors[field]?.first;

  @override
  String toString() => 'ApiException($statusCode): $message';
}
