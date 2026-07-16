import 'package:equatable/equatable.dart';

/// A pickup/dropoff station from `GET /stations`.
class Station extends Equatable {
  const Station({
    required this.id,
    required this.name,
    this.nameAr,
    this.code = '',
    this.cityName,
  });

  factory Station.fromJson(Map<String, dynamic> json) => Station(
        id: json['id'] as String,
        name: json['name'] as String? ?? '',
        nameAr: json['name_ar'] as String?,
        code: json['code'] as String? ?? '',
        cityName: (json['city'] as Map<String, dynamic>?)?['name'] as String?,
      );

  final String id;
  final String name;
  final String? nameAr;
  final String code;
  final String? cityName;

  /// Localized display name.
  String displayName(String languageCode) =>
      languageCode == 'ar' && (nameAr?.isNotEmpty ?? false) ? nameAr! : name;

  @override
  List<Object?> get props => [id, name, nameAr, code, cityName];
}
