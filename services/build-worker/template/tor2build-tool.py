#!/usr/bin/env python3
from __future__ import annotations

import base64
import json
import os
import pathlib
import shutil
import secrets
import subprocess
import sys
import tempfile
import zipfile

ROOT = pathlib.Path('/workspace').resolve()
MAX_FILES = 20_000
MAX_EXPANDED = 250_000_000
COMMANDS = {
    'environment_versions': (['/usr/local/bin/tor2build-versions'], ROOT, 30),
    'network_isolation': (['/usr/local/bin/tor2build-network-check'], ROOT, 30),
    'backend_install': (['composer', 'install', '--no-interaction', '--no-progress', '--prefer-dist'], ROOT / 'backend', 300),
    'backend_migrate': (['php', 'artisan', 'migrate:fresh', '--seed', '--force'], ROOT / 'backend', 120),
    'backend_test': (['php', 'artisan', 'test', '--stop-on-failure'], ROOT / 'backend', 300),
    'frontend_install': (['npm', 'ci', '--no-audit'], ROOT / 'web', 300),
    'frontend_typecheck': (['npm', 'run', 'typecheck'], ROOT / 'web', 180),
    'frontend_test': (['npm', 'test', '--', '--run'], ROOT / 'web', 300),
    'frontend_build': (['npm', 'run', 'build'], ROOT / 'web', 300),
}
SNAPSHOT_EXCLUDED_DIRS = {'.git', 'vendor', 'node_modules', 'dist', 'build', '.cache', 'storage/logs'}
SNAPSHOT_EXCLUDED_FILES = {'.env', '.env.local', '.env.testing', 'database.sqlite'}

def safe_path(relative: str, writing: bool = False) -> pathlib.Path:
    if not relative or '\x00' in relative or pathlib.PurePosixPath(relative).is_absolute() or '..' in pathlib.PurePosixPath(relative).parts:
        raise ValueError('unsafe path')
    candidate = ROOT.joinpath(*pathlib.PurePosixPath(relative).parts)
    current = ROOT
    for part in pathlib.PurePosixPath(relative).parts[:-1 if writing else None]:
        current = current / part
        if current.is_symlink(): raise ValueError('symlink path')
    parent = candidate.parent.resolve(strict=False)
    if ROOT != parent and ROOT not in parent.parents: raise ValueError('path escape')
    if candidate.exists() and candidate.is_symlink(): raise ValueError('symlink target')
    return candidate

def prepare(archive_name: str) -> None:
    archive = pathlib.Path(archive_name)
    with zipfile.ZipFile(archive) as source:
        members = source.infolist()
        if len(members) > MAX_FILES or sum(item.file_size for item in members) > MAX_EXPANDED: raise ValueError('archive limit')
        for item in members:
            if item.is_dir(): continue
            target = safe_path(item.filename, writing=True)
            mode = item.external_attr >> 16
            if mode & 0o170000 == 0o120000: raise ValueError('archive symlink')
            target.parent.mkdir(parents=True, exist_ok=True)
            with source.open(item) as incoming, tempfile.NamedTemporaryFile(dir=target.parent, delete=False) as outgoing:
                shutil.copyfileobj(incoming, outgoing)
                temporary = pathlib.Path(outgoing.name)
            temporary.replace(target)
    archive.unlink(missing_ok=True)
    if subprocess.run(['pg_isready', '-h', '127.0.0.1', '-p', '5432'], capture_output=True).returncode != 0:
        raise ValueError('postgres unavailable')
    for runtime_dir in ['backend/bootstrap/cache', 'backend/storage/framework/cache', 'backend/storage/framework/sessions',
                        'backend/storage/framework/views', 'backend/storage/logs']:
        (ROOT / runtime_dir).mkdir(parents=True, exist_ok=True)
    environment = ROOT / 'backend' / '.env'
    environment.write_text('APP_ENV=testing\nAPP_KEY=base64:' + base64.b64encode(secrets.token_bytes(32)).decode() +
        '\nDB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=5432\nDB_DATABASE=tor2build_run\nDB_USERNAME=tor2build_run\nDB_PASSWORD=synthetic-run-only\n', encoding='utf-8')
    with environment.open('a', encoding='utf-8') as stream:
        stream.write('SESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=sync\n')
    os.chmod(environment, 0o600)

def snapshot(archive_name: str) -> None:
    archive = pathlib.Path(archive_name)
    count = 0
    expanded = 0
    with zipfile.ZipFile(archive, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=6) as target:
        for path in sorted(ROOT.rglob('*')):
            if not path.is_file() or path.is_symlink(): continue
            relative = path.relative_to(ROOT)
            parts = relative.parts
            joined = '/'.join(parts)
            if path.name in SNAPSHOT_EXCLUDED_FILES or any(part in SNAPSHOT_EXCLUDED_DIRS for part in parts): continue
            if joined.startswith('backend/storage/logs/') or joined.startswith('backend/bootstrap/cache/'): continue
            size = path.stat().st_size
            count += 1; expanded += size
            if count > MAX_FILES or expanded > MAX_EXPANDED: raise ValueError('snapshot limit')
            target.write(path, relative.as_posix())

def execute(encoded: str) -> None:
    request = json.loads(base64.urlsafe_b64decode(encoded + '=' * (-len(encoded) % 4)))
    if request['tool'] == 'read_file':
        content = safe_path(request['path']).read_text(encoding='utf-8')
        offset = max(0, min(250_000, int(request.get('offset') or 0)))
        limit = max(1, min(50_000, int(request.get('limit') or 16_000)))
        chunk = content[offset:offset + limit]
        print(json.dumps({'content': chunk, 'offset': offset, 'next_offset': offset + len(chunk), 'eof': offset + len(chunk) >= len(content)})); return
    if request['tool'] == 'write_file':
        target = safe_path(request['path'], writing=True); target.parent.mkdir(parents=True, exist_ok=True)
        data = request['content'].encode('utf-8')
        if len(data) > 250_000: raise ValueError('oversized write')
        with tempfile.NamedTemporaryFile(dir=target.parent, delete=False) as stream: stream.write(data); temporary = pathlib.Path(stream.name)
        temporary.replace(target); print(json.dumps({'written': len(data)})); return
    if request['tool'] == 'delete_file':
        target = safe_path(request['path'], writing=True)
        if target.exists() and not target.is_file(): raise ValueError('delete target is not a file')
        existed = target.exists(); target.unlink(missing_ok=True)
        print(json.dumps({'deleted': existed})); return
    command, cwd, timeout = COMMANDS[request['command_id']]
    environment = {'PATH': '/usr/local/bin:/usr/bin:/bin', 'HOME': '/tmp/tor2build-home', 'CI': '1',
        'APP_ENV': 'testing', 'DB_CONNECTION': 'pgsql', 'DB_HOST': '127.0.0.1', 'DB_PORT': '5432',
        'DB_DATABASE': 'tor2build_run', 'DB_USERNAME': 'tor2build_run', 'DB_PASSWORD': 'synthetic-run-only'}
    result = subprocess.run(command, cwd=cwd, env=environment, timeout=timeout, capture_output=True, text=True)
    sys.stdout.write(result.stdout[:1_000_000]); sys.stderr.write(result.stderr[:1_000_000]); raise SystemExit(result.returncode)

if __name__ == '__main__':
    try:
        if sys.argv[1] == 'prepare': prepare(sys.argv[2])
        elif sys.argv[1] == 'snapshot': snapshot(sys.argv[2])
        else: execute(sys.argv[2])
    except Exception as exc:
        print(json.dumps({'error': type(exc).__name__}), file=sys.stderr); raise SystemExit(2)
