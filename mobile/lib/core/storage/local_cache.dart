import 'package:hive_flutter/hive_flutter.dart';

/// Hive-backed key/value cache for offline data (stations, pending coupon
/// code, notification center entries).
class LocalCache {
  LocalCache._(this._box);

  static const _boxName = 'transitx_cache';

  final Box<dynamic> _box;

  static Future<LocalCache> open() async {
    await Hive.initFlutter();
    return LocalCache._(await Hive.openBox<dynamic>(_boxName));
  }

  /// Test constructor around an already-open box.
  static LocalCache forBox(Box<dynamic> box) => LocalCache._(box);

  T? read<T>(String key) {
    final value = _box.get(key);
    return value is T ? value : null;
  }

  Future<void> write(String key, dynamic value) => _box.put(key, value);

  Future<void> remove(String key) => _box.delete(key);
}
