import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';
import 'package:sqflite_sqlcipher/sqflite.dart';

import 'offline_database_key_store.dart';
import 'offline_models.dart';
import 'offline_store.dart';

class SqlCipherOfflineStore implements OfflineStore {
  SqlCipherOfflineStore({
    required this.accountId,
    OfflineDatabaseKeyStore? keyStore,
  }) : _keyStore = keyStore ?? PlatformOfflineDatabaseKeyStore();

  final String accountId;
  final OfflineDatabaseKeyStore _keyStore;
  Database? _database;
  String? _path;

  Database get _db {
    final value = _database;
    if (value == null) throw StateError('Offline store is not open.');
    return value;
  }

  @override
  Future<void> open() async {
    if (_database != null) return;
    final directory = await getApplicationSupportDirectory();
    await directory.create(recursive: true);
    final safeAccount = base64Url
        .encode(utf8.encode(accountId))
        .replaceAll('=', '');
    _path = '${directory.path}/tor2build-$safeAccount.db';
    final password = await _keyStore.readOrCreate();
    _database = await openDatabase(
      _path!,
      password: password,
      version: 1,
      onConfigure: (database) async {
        await database.execute('PRAGMA foreign_keys = ON');
      },
      onCreate: (database, _) async {
        await database.execute('''
          CREATE TABLE records (
            resource TEXT NOT NULL,
            record_id TEXT NOT NULL,
            payload_json TEXT NOT NULL,
            server_version INTEGER NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT,
            PRIMARY KEY (resource, record_id)
          )
        ''');
        await database.execute('''
          CREATE TABLE outbox (
            idempotency_key TEXT PRIMARY KEY,
            resource TEXT NOT NULL,
            record_id TEXT NOT NULL,
            action TEXT NOT NULL,
            payload_json TEXT NOT NULL,
            base_version INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            state TEXT NOT NULL DEFAULT 'pending'
          )
        ''');
        await database.execute('''
          CREATE TABLE sync_metadata (key TEXT PRIMARY KEY, value TEXT)
        ''');
        await database.execute('''
          CREATE TABLE sync_conflicts (
            idempotency_key TEXT PRIMARY KEY,
            server_payload_json TEXT NOT NULL,
            created_at TEXT NOT NULL
          )
        ''');
      },
    );
  }

  @override
  Future<void> saveMutation(OfflineRecord record, OutboxOperation operation) =>
      _db.transaction((transaction) async {
        await transaction.insert(
          'records',
          record.toRow(),
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
        await transaction.insert('outbox', _operationRow(operation));
      });

  @override
  Future<List<OutboxOperation>> pendingOperations({int limit = 50}) async {
    final rows = await _db.query(
      'outbox',
      where: 'state = ?',
      whereArgs: [OutboxState.pending.name],
      orderBy: 'created_at ASC',
      limit: limit,
    );
    return rows.map(_operationFromRow).toList(growable: false);
  }

  @override
  Future<void> acknowledge(Set<String> idempotencyKeys) async {
    if (idempotencyKeys.isEmpty) return;
    final placeholders = List.filled(idempotencyKeys.length, '?').join(',');
    await _db.delete(
      'outbox',
      where: 'idempotency_key IN ($placeholders)',
      whereArgs: idempotencyKeys.toList(growable: false),
    );
  }

  @override
  Future<void> applyPullPage(PullPage page) =>
      _db.transaction((transaction) async {
        for (final record in page.records) {
          await transaction.insert(
            'records',
            record.toRow(),
            conflictAlgorithm: ConflictAlgorithm.replace,
          );
        }
        await transaction.insert('sync_metadata', {
          'key': 'cursor',
          'value': page.nextCursor,
        }, conflictAlgorithm: ConflictAlgorithm.replace);
      });

  @override
  Future<String?> readCursor() async {
    final rows = await _db.query(
      'sync_metadata',
      columns: ['value'],
      where: 'key = ?',
      whereArgs: ['cursor'],
      limit: 1,
    );
    return rows.isEmpty ? null : rows.single['value'] as String?;
  }

  @override
  Future<void> resetReplicaPreservingOutbox() =>
      _db.transaction((transaction) async {
        await transaction.delete('records');
        await transaction.delete(
          'sync_metadata',
          where: 'key = ?',
          whereArgs: ['cursor'],
        );
      });

  @override
  Future<void> recordConflicts(List<SyncConflict> conflicts) =>
      _db.transaction((transaction) async {
        for (final conflict in conflicts) {
          await transaction.insert('sync_conflicts', {
            'idempotency_key': conflict.operation.idempotencyKey,
            'server_payload_json': jsonEncode(conflict.serverRecord.toRow()),
            'created_at': DateTime.now().toUtc().toIso8601String(),
          }, conflictAlgorithm: ConflictAlgorithm.replace);
        }
      });

  @override
  Future<void> close() async {
    await _database?.close();
    _database = null;
  }

  @override
  Future<void> deleteAccountData() async {
    final path = _path;
    await close();
    if (path != null) {
      final file = File(path);
      if (await file.exists()) await file.delete();
    }
    await _keyStore.delete();
  }

  Map<String, Object?> _operationRow(OutboxOperation operation) => {
    'idempotency_key': operation.idempotencyKey,
    'resource': operation.resource,
    'record_id': operation.recordId,
    'action': operation.action,
    'payload_json': jsonEncode(operation.payload),
    'base_version': operation.baseVersion,
    'created_at': operation.createdAt.toUtc().toIso8601String(),
    'state': operation.state.name,
  };

  OutboxOperation _operationFromRow(Map<String, Object?> row) =>
      OutboxOperation(
        idempotencyKey: row['idempotency_key']! as String,
        resource: row['resource']! as String,
        recordId: row['record_id']! as String,
        action: row['action']! as String,
        payload: Map<String, Object?>.from(
          jsonDecode(row['payload_json']! as String) as Map,
        ),
        baseVersion: row['base_version']! as int,
        createdAt: DateTime.parse(row['created_at']! as String),
        state: OutboxState.values.byName(row['state']! as String),
      );
}
