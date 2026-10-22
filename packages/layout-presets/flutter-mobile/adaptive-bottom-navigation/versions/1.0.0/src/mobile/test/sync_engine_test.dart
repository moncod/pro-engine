import 'package:flutter_test/flutter_test.dart';
import 'package:tor2build_mobile/src/offline/offline_models.dart';
import 'package:tor2build_mobile/src/offline/offline_store.dart';
import 'package:tor2build_mobile/src/offline/sync_engine.dart';

void main() {
  group('SyncEngine', () {
    test(
      'retries the same idempotency key and removes only acknowledgements',
      () async {
        final operation = _operation('stable-key');
        final store = _MemoryStore(outbox: [operation]);
        final transport = _Transport(
          pushes: [
            const PushResult(acknowledgedKeys: {}),
            const PushResult(acknowledgedKeys: {'stable-key'}),
          ],
          pulls: [_emptyPage, _emptyPage],
        );
        final engine = SyncEngine(store: store, transport: transport);

        await engine.synchronize();
        expect(store.outbox, [operation]);
        await engine.synchronize();

        expect(store.outbox, isEmpty);
        expect(transport.pushed.map((batch) => batch.single.idempotencyKey), [
          'stable-key',
          'stable-key',
        ]);
      },
    );

    test(
      'applies paginated records and tombstones while advancing cursor',
      () async {
        final store = _MemoryStore();
        final transport = _Transport(
          pulls: [
            PullPage(
              records: [_record('1')],
              nextCursor: 'page-2',
              hasMore: true,
            ),
            PullPage(
              records: [_record('1', deleted: true)],
              nextCursor: 'done',
              hasMore: false,
            ),
          ],
        );

        final report = await SyncEngine(
          store: store,
          transport: transport,
        ).synchronize();

        expect(report.pulled, 2);
        expect(store.cursor, 'done');
        expect(store.records.single.deletedAt, isNotNull);
      },
    );

    test(
      'records conflicts without acknowledging the local operation',
      () async {
        final operation = _operation('conflict-key');
        final conflict = SyncConflict(
          operation: operation,
          serverRecord: _record('1'),
        );
        final store = _MemoryStore(outbox: [operation]);
        final transport = _Transport(
          pushes: [
            PushResult(acknowledgedKeys: const {}, conflicts: [conflict]),
          ],
          pulls: [_emptyPage],
        );

        final report = await SyncEngine(
          store: store,
          transport: transport,
        ).synchronize();

        expect(report.conflicts, 1);
        expect(store.conflicts, [conflict]);
        expect(store.outbox, [operation]);
      },
    );

    test(
      'recovers an expired cursor without deleting pending writes',
      () async {
        final operation = _operation('pending-key');
        final store = _MemoryStore(outbox: [operation], cursor: 'expired');
        final transport = _Transport(
          pushes: [const PushResult(acknowledgedKeys: {})],
          pulls: [const CursorExpiredException(), _emptyPage],
        );

        final report = await SyncEngine(
          store: store,
          transport: transport,
        ).synchronize();

        expect(report.recoveredExpiredCursor, isTrue);
        expect(store.resetCount, 1);
        expect(store.outbox, [operation]);
        expect(transport.pulledCursors, ['expired', null]);
      },
    );
  });
}

final _emptyPage = const PullPage(
  records: [],
  nextCursor: 'done',
  hasMore: false,
);

OfflineRecord _record(String id, {bool deleted = false}) => OfflineRecord(
  resource: 'tasks',
  id: id,
  payload: {'title': 'Task $id'},
  version: 2,
  updatedAt: DateTime.utc(2026, 1, 1),
  deletedAt: deleted ? DateTime.utc(2026, 1, 2) : null,
);

OutboxOperation _operation(String key) => OutboxOperation(
  idempotencyKey: key,
  resource: 'tasks',
  recordId: '1',
  action: 'upsert',
  payload: const {'title': 'Edited offline'},
  baseVersion: 1,
  createdAt: DateTime.utc(2026, 1, 1),
);

class _MemoryStore implements OfflineStore {
  _MemoryStore({List<OutboxOperation>? outbox, this.cursor})
    : outbox = [...?outbox];

  final List<OutboxOperation> outbox;
  final List<OfflineRecord> records = [];
  final List<SyncConflict> conflicts = [];
  String? cursor;
  int resetCount = 0;

  @override
  Future<void> acknowledge(Set<String> keys) async {
    outbox.removeWhere((operation) => keys.contains(operation.idempotencyKey));
  }

  @override
  Future<void> applyPullPage(PullPage page) async {
    for (final incoming in page.records) {
      records.removeWhere(
        (record) =>
            record.resource == incoming.resource && record.id == incoming.id,
      );
      records.add(incoming);
    }
    cursor = page.nextCursor;
  }

  @override
  Future<List<OutboxOperation>> pendingOperations({int limit = 50}) async =>
      outbox.take(limit).toList();

  @override
  Future<String?> readCursor() async => cursor;

  @override
  Future<void> recordConflicts(List<SyncConflict> values) async {
    conflicts.addAll(values);
  }

  @override
  Future<void> resetReplicaPreservingOutbox() async {
    records.clear();
    cursor = null;
    resetCount++;
  }

  @override
  Future<void> saveMutation(
    OfflineRecord record,
    OutboxOperation operation,
  ) async {
    records.add(record);
    outbox.add(operation);
  }

  @override
  Future<void> close() async {}

  @override
  Future<void> deleteAccountData() async {
    records.clear();
    outbox.clear();
  }

  @override
  Future<void> open() async {}
}

class _Transport implements SyncTransport {
  _Transport({this.pushes = const [], required this.pulls});

  final List<PushResult> pushes;
  final List<Object> pulls;
  final List<List<OutboxOperation>> pushed = [];
  final List<String?> pulledCursors = [];
  int _pushIndex = 0;
  int _pullIndex = 0;

  @override
  Future<PullPage> pull(String? cursor) async {
    pulledCursors.add(cursor);
    final result = pulls[_pullIndex++];
    if (result is Exception) throw result;
    return result as PullPage;
  }

  @override
  Future<PushResult> push(List<OutboxOperation> operations) async {
    pushed.add([...operations]);
    return pushes[_pushIndex++];
  }
}
