abstract interface class SecureTokenStore {
  Future<String?> read();

  Future<void> write(String token);

  Future<void> delete();
}
