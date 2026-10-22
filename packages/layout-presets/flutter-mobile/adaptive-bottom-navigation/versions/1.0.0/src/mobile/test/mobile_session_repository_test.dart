import 'package:flutter_test/flutter_test.dart';
import 'package:tor2build_mobile/src/api/api_client.dart';
import 'package:tor2build_mobile/src/session/mobile_session_repository.dart';
import 'package:tor2build_mobile/src/session/secure_token_store.dart';

void main() {
  test('stores only a validated issued token after login', () async {
    final api = _FakeApi();
    final tokens = _MemoryTokens();
    final repository = MobileSessionRepository(api: api, tokens: tokens);

    final session = await repository.login(
      email: 'staff@example.test',
      password: 'secret',
      deviceId: '8b4eed7d-e542-4eff-b770-16af78d7bd92',
      deviceName: 'Field phone',
    );

    expect(session.token, '1|plain-token');
    expect(await repository.currentToken(), '1|plain-token');
    expect(api.lastBody, containsPair('device_name', 'Field phone'));
    expect(api.lastBody, isNot(contains('token')));
  });

  test(
    'logout deletes the local token even if remote revocation fails',
    () async {
      final api = _FakeApi()..failDelete = true;
      final tokens = _MemoryTokens()..value = '1|plain-token';
      final repository = MobileSessionRepository(api: api, tokens: tokens);

      await expectLater(repository.logout(), throwsStateError);
      expect(await repository.currentToken(), isNull);
      expect(api.lastHeaders, {'Authorization': 'Bearer 1|plain-token'});
    },
  );

  test(
    'remote device revocation requires and sends the current bearer token',
    () async {
      final api = _FakeApi();
      final tokens = _MemoryTokens()..value = '1|plain-token';
      final repository = MobileSessionRepository(api: api, tokens: tokens);

      await repository.revokeDevice(42);
      expect(api.lastPath, '/api/v1/mobile/devices/42');
      expect(api.lastHeaders, {'Authorization': 'Bearer 1|plain-token'});
    },
  );
}

class _MemoryTokens implements SecureTokenStore {
  String? value;

  @override
  Future<void> delete() async => value = null;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String token) async => value = token;
}

class _FakeApi implements ApiClient {
  bool failDelete = false;
  String? lastPath;
  Map<String, Object?>? lastBody;
  Map<String, String>? lastHeaders;

  @override
  Future<Map<String, Object?>> get(String path) async => {};

  @override
  Future<Map<String, Object?>> send(
    String path, {
    required String method,
    Map<String, Object?>? body,
    Map<String, String>? headers,
  }) async {
    lastPath = path;
    lastBody = body;
    lastHeaders = headers;
    if (method == 'DELETE' && failDelete) {
      throw StateError('offline');
    }
    return {
      'data': {
        'token': '1|plain-token',
        'expires_at': '2026-11-20T00:00:00Z',
        'user': {'id': 'user-1'},
      },
    };
  }
}
