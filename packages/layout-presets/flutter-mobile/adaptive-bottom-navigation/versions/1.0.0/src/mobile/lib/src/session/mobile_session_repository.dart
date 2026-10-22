import '../api/api_client.dart';
import 'secure_token_store.dart';

class MobileSession {
  const MobileSession({
    required this.token,
    required this.expiresAt,
    required this.userId,
  });

  final String token;
  final DateTime expiresAt;
  final String userId;
}

class MobileSessionRepository {
  const MobileSessionRepository({
    required ApiClient api,
    required SecureTokenStore tokens,
  }) : _api = api,
       _tokens = tokens;

  final ApiClient _api;
  final SecureTokenStore _tokens;

  Future<MobileSession> login({
    required String email,
    required String password,
    required String deviceId,
    required String deviceName,
    String? mfaCode,
  }) async {
    final response = await _api.send(
      '/api/v1/mobile/session',
      method: 'POST',
      body: {
        'email': email,
        'password': password,
        'device_id': deviceId,
        'device_name': deviceName,
        'mfa_code': ?mfaCode,
      },
    );
    final data = response['data'];
    if (data is! Map<String, Object?> ||
        data['token'] is! String ||
        data['expires_at'] is! String ||
        data['user'] is! Map<String, Object?> ||
        (data['user']! as Map<String, Object?>)['id'] is! String) {
      throw const FormatException('Malformed mobile session response.');
    }
    final session = MobileSession(
      token: data['token']! as String,
      expiresAt: DateTime.parse(data['expires_at']! as String).toUtc(),
      userId: (data['user']! as Map<String, Object?>)['id']! as String,
    );
    await _tokens.write(session.token);

    return session;
  }

  Future<String?> currentToken() => _tokens.read();

  Future<void> logout() async {
    final token = await _tokens.read();
    try {
      if (token != null) {
        await _api.send(
          '/api/v1/mobile/session',
          method: 'DELETE',
          headers: {'Authorization': 'Bearer $token'},
        );
      }
    } finally {
      await _tokens.delete();
    }
  }

  Future<void> revokeDevice(int tokenId) async {
    final token = await _tokens.read();
    if (token == null) {
      throw StateError('A mobile session is required.');
    }
    await _api.send(
      '/api/v1/mobile/devices/$tokenId',
      method: 'DELETE',
      headers: {'Authorization': 'Bearer $token'},
    );
  }
}
