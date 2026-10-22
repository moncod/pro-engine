import 'dart:convert';
import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

abstract interface class OfflineDatabaseKeyStore {
  Future<String> readOrCreate();
  Future<void> delete();
}

class PlatformOfflineDatabaseKeyStore implements OfflineDatabaseKeyStore {
  PlatformOfflineDatabaseKeyStore({FlutterSecureStorage? storage})
    : _storage = storage ?? const FlutterSecureStorage();

  static const _keyName = 'tor2build.offline.database-key.v1';
  final FlutterSecureStorage _storage;

  @override
  Future<String> readOrCreate() async {
    final existing = await _storage.read(key: _keyName);
    if (existing != null && existing.isNotEmpty) return existing;

    final random = Random.secure();
    final key = base64UrlEncode(
      List<int>.generate(32, (_) => random.nextInt(256)),
    );
    await _storage.write(key: _keyName, value: key);
    return key;
  }

  @override
  Future<void> delete() => _storage.delete(key: _keyName);
}
