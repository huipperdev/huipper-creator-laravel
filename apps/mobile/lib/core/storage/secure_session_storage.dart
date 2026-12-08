import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

abstract class SessionStorage {
  Future<String?> readAccessToken();
  Future<void> writeAccessToken(String token);
  Future<String?> readDevicePublicId();
  Future<void> writeDevicePublicId(String devicePublicId);
  Future<void> clearSensitiveSessionAndCaches();
}

class PlatformSecureSessionStorage implements SessionStorage {
  PlatformSecureSessionStorage({
    FlutterSecureStorage? secureStorage,
  }) : _secureStorage = secureStorage ?? const FlutterSecureStorage();

  static const _tokenKey = 'cp_sanctum_access_token';
  static const _deviceKey = 'cp_device_public_id';
  static const _privateCachePrefix = 'cp_private_';

  final FlutterSecureStorage _secureStorage;

  @override
  Future<String?> readAccessToken() => _secureStorage.read(key: _tokenKey);

  @override
  Future<void> writeAccessToken(String token) =>
      _secureStorage.write(key: _tokenKey, value: token);

  @override
  Future<String?> readDevicePublicId() => _secureStorage.read(key: _deviceKey);

  @override
  Future<void> writeDevicePublicId(String devicePublicId) =>
      _secureStorage.write(key: _deviceKey, value: devicePublicId);

  @override
  Future<void> clearSensitiveSessionAndCaches() async {
    await _secureStorage.delete(key: _tokenKey);
    await _secureStorage.delete(key: _deviceKey);

    // Clear all private user caches while keeping public last-known-good branding config
    final prefs = await SharedPreferences.getInstance();
    final privateKeys = prefs
        .getKeys()
        .where((key) => key.startsWith(_privateCachePrefix))
        .toList(growable: false);
    for (final key in privateKeys) {
      await prefs.remove(key);
    }
  }
}

class InMemorySessionStorage implements SessionStorage {
  String? _token;
  String? _deviceId;

  @override
  Future<String?> readAccessToken() async => _token;

  @override
  Future<void> writeAccessToken(String token) async {
    _token = token;
  }

  @override
  Future<String?> readDevicePublicId() async => _deviceId;

  @override
  Future<void> writeDevicePublicId(String devicePublicId) async {
    _deviceId = devicePublicId;
  }

  @override
  Future<void> clearSensitiveSessionAndCaches() async {
    _token = null;
    _deviceId = null;
  }
}
