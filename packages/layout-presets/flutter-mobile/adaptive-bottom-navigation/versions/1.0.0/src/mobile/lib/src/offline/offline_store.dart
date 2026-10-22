import 'offline_models.dart';

abstract interface class OfflineStore {
  Future<void> open();
  Future<void> close();
  Future<void> saveMutation(OfflineRecord record, OutboxOperation operation);
  Future<List<OutboxOperation>> pendingOperations({int limit = 50});
  Future<void> acknowledge(Set<String> idempotencyKeys);
  Future<void> applyPullPage(PullPage page);
  Future<String?> readCursor();
  Future<void> resetReplicaPreservingOutbox();
  Future<void> recordConflicts(List<SyncConflict> conflicts);
  Future<void> deleteAccountData();
}

abstract interface class SyncTransport {
  Future<PushResult> push(List<OutboxOperation> operations);
  Future<PullPage> pull(String? cursor);
}
