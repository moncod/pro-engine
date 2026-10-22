# ProjectSpec package

Version `1.0.0` is read-compatible for all `1.x` snapshots. Approved snapshots retain
their original schema version forever. A breaking field/semantic change requires a new
major schema directory and an explicit, non-destructive reader migration; historical
JSON and hashes are never rewritten.

Canonical hashing recursively sorts object keys, preserves array order, JSON-encodes
without escaped Unicode/slashes, and hashes the exact UTF-8 bytes with SHA-256.
