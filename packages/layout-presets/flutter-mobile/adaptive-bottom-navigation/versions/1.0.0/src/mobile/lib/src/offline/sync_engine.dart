import 'offline_models.dart';
import 'offline_store.dart';

class SyncReport {
  const SyncReport({
    required this.pushed,
    required this.pulled,
    required this.conflicts,
    required this.recoveredExpiredCursor,
  });

  final int pushed;
  final int pulled;
  final int conflicts;
  final bool recoveredExpiredCursor;
}

class SyncEngine {
  const SyncEngine({required this.store, required this.transport});

  final OfflineStore store;
  final SyncTransport transport;

  Future<SyncReport> synchronize() async {
    var pushed = 0;
    var pulled = 0;
    var conflicts = 0;
    var recovered = false;

    final pending = await store.pendingOperations();
    if (pending.isNotEmpty) {
      final result = await transport.push(pending);
      await store.acknowledge(result.acknowledgedKeys);
      await store.recordConflicts(result.conflicts);
      pushed = result.acknowledgedKeys.length;
      conflicts = result.conflicts.length;
    }

    var cursor = await store.readCursor();
    while (true) {
      PullPage page;
      try {
        page = await transport.pull(cursor);
      } on CursorExpiredException {
        if (recovered) rethrow;
        await store.resetReplicaPreservingOutbox();
        cursor = null;
        recovered = true;
        continue;
      }
      await store.applyPullPage(page);
      pulled += page.records.length;
      cursor = page.nextCursor;
      if (!page.hasMore) break;
    }

    return SyncReport(
      pushed: pushed,
      pulled: pulled,
      conflicts: conflicts,
      recoveredExpiredCursor: recovered,
    );
  }
}
