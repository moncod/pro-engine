import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'secure_token_store.dart';

class PlatformSecureTokenStore implements SecureTokenStore {
  const PlatformSecureTokenStore({FlutterSecureStorage? storage})
    : _storage =
          storage ??
          const FlutterSecureStorage(
            aOptions: AndroidOptions(encryptedSharedPreferences: true),
            iOptions: IOSOptions(
              accessibility: KeychainAccessibility.first_unlock_this_device,
            ),
          );

  static const _tokenKey = 'tor2build.mobile.access_token';
  final FlutterSecureStorage _storage;

  @override
  Future<void> delete() => _storage.delete(key: _tokenKey);

  @override
  Future<String?> read() => _storage.read(key: _tokenKey);

  @override
  Future<void> write(String token) =>
      _storage.write(key: _tokenKey, value: token);
}
