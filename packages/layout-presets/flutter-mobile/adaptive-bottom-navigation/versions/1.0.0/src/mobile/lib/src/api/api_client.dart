abstract interface class ApiClient {
  Future<Map<String, Object?>> get(String path);

  Future<Map<String, Object?>> send(
    String path, {
    required String method,
    Map<String, Object?>? body,
    Map<String, String>? headers,
  });
}
