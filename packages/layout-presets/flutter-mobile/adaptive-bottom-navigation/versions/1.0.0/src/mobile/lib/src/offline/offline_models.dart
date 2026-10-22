import 'dart:convert';

enum OutboxState { pending, pushing }

class OfflineRecord {
  const OfflineRecord({
    required this.resource,
    required this.id,
    required this.payload,
    required this.version,
    required this.updatedAt,
    this.deletedAt,
  });

  final String resource;
  final String id;
  final Map<String, Object?> payload;
  final int version;
  final DateTime updatedAt;
  final DateTime? deletedAt;

  Map<String, Object?> toRow() => {
    'resource': resource,
    'record_id': id,
    'payload_json': jsonEncode(payload),
    'server_version': version,
    'updated_at': updatedAt.toUtc().toIso8601String(),
    'deleted_at': deletedAt?.toUtc().toIso8601String(),
  };

  factory OfflineRecord.fromRow(Map<String, Object?> row) => OfflineRecord(
    resource: row['resource']! as String,
    id: row['record_id']! as String,
    payload: Map<String, Object?>.from(
      jsonDecode(row['payload_json']! as String) as Map,
    ),
    version: row['server_version']! as int,
    updatedAt: DateTime.parse(row['updated_at']! as String),
    deletedAt: row['deleted_at'] == null
        ? null
        : DateTime.parse(row['deleted_at']! as String),
  );
}

class OutboxOperation {
  const OutboxOperation({
    required this.idempotencyKey,
    required this.resource,
    required this.recordId,
    required this.action,
    required this.payload,
    required this.baseVersion,
    required this.createdAt,
    this.state = OutboxState.pending,
  });

  final String idempotencyKey;
  final String resource;
  final String recordId;
  final String action;
  final Map<String, Object?> payload;
  final int baseVersion;
  final DateTime createdAt;
  final OutboxState state;
}

class PullPage {
  const PullPage({
    required this.records,
    required this.nextCursor,
    required this.hasMore,
  });

  final List<OfflineRecord> records;
  final String? nextCursor;
  final bool hasMore;
}

class PushResult {
  const PushResult({required this.acknowledgedKeys, this.conflicts = const []});

  final Set<String> acknowledgedKeys;
  final List<SyncConflict> conflicts;
}

class SyncConflict {
  const SyncConflict({required this.operation, required this.serverRecord});

  final OutboxOperation operation;
  final OfflineRecord serverRecord;
}

class CursorExpiredException implements Exception {
  const CursorExpiredException();
}
