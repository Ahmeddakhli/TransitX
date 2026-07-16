import 'package:equatable/equatable.dart';

/// Authenticated account returned by `/auth/login` and `/auth/register`.
class AuthUser extends Equatable {
  const AuthUser({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    this.type = 'passenger',
    this.locale = 'en',
  });

  factory AuthUser.fromJson(Map<String, dynamic> json) => AuthUser(
        id: json['id'] as String,
        name: json['name'] as String? ?? '',
        email: json['email'] as String? ?? '',
        phone: json['phone'] as String?,
        type: json['type'] as String? ?? 'passenger',
        locale: json['locale'] as String? ?? 'en',
      );

  final String id;
  final String name;
  final String email;
  final String? phone;

  /// `passenger`, `employee` or `driver` — decides which shell is shown.
  final String type;
  final String locale;

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'email': email,
        'phone': phone,
        'type': type,
        'locale': locale,
      };

  @override
  List<Object?> get props => [id, name, email, phone, type, locale];
}
