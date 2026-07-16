import '../../../core/api/api_client.dart';
import '../../../core/storage/local_cache.dart';
import '../../../core/storage/token_storage.dart';
import '../models/auth_user.dart';

/// Login/registration against `/auth/*` plus Sanctum token persistence.
class AuthRepository {
  AuthRepository({
    required ApiClient api,
    required TokenStorage tokenStorage,
    required LocalCache cache,
  })  : _api = api,
        _tokenStorage = tokenStorage,
        _cache = cache;

  static const _userCacheKey = 'auth.user';

  final ApiClient _api;
  final TokenStorage _tokenStorage;
  final LocalCache _cache;

  /// Restores the persisted session, if any.
  Future<AuthUser?> restoreSession() async {
    final token = await _tokenStorage.read();
    if (token == null) {
      return null;
    }
    final cached = _cache.read<Map<dynamic, dynamic>>(_userCacheKey);
    if (cached == null) {
      return null;
    }
    return AuthUser.fromJson(Map<String, dynamic>.from(cached));
  }

  Future<AuthUser> login({
    required String email,
    required String password,
    String deviceName = 'TransitX Mobile',
  }) async {
    final data = await _api.post('/auth/login', body: {
      'email': email,
      'password': password,
      'device_name': deviceName,
    }) as Map<String, dynamic>;

    return _persistSession(data);
  }

  Future<AuthUser> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    String deviceName = 'TransitX Mobile',
  }) async {
    final data = await _api.post('/auth/register', body: {
      'name': name,
      'email': email,
      'phone': phone,
      'password': password,
      'password_confirmation': password,
      'device_name': deviceName,
    }) as Map<String, dynamic>;

    return _persistSession(data);
  }

  Future<void> logout() async {
    await _tokenStorage.clear();
    await _cache.remove(_userCacheKey);
  }

  Future<AuthUser> _persistSession(Map<String, dynamic> data) async {
    final token = data['token'] as String;
    final user = AuthUser.fromJson(data['user'] as Map<String, dynamic>);
    await _tokenStorage.write(token);
    await _cache.write(_userCacheKey, user.toJson());
    return user;
  }
}
