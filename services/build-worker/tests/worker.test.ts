import assert from 'node:assert/strict';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { createHash, randomUUID } from 'node:crypto';
import { BuildWorker } from '../src/worker.js';
import type {
    CreatePreviewJob,
    CreateRunJob,
    SandboxResult,
} from '../src/contracts.js';
import type { SandboxHandle, SandboxProvider } from '../src/provider.js';

class FakeHandle implements SandboxHandle {
    public killed = false;
    public network: boolean[] = [];
    public commands: string[] = [];
    public constructor(public readonly id: string) {}
    public async run(
        command: string,
        _timeoutMs: number,
    ): Promise<SandboxResult> {
        this.commands.push(command);
        return {
            exit_code: 0,
            stdout: command.includes('execute')
                ? JSON.stringify({ content: 'x'.repeat(100) })
                : '',
            stderr: '',
            duration_ms: 2,
        };
    }
    public async write(): Promise<void> {}
    public async read(): Promise<Uint8Array> {
        return Buffer.from('PK checkpoint fixture');
    }
    public async setDependencyNetwork(enabled: boolean): Promise<void> {
        this.network.push(enabled);
    }
    public async publicUrl(port: number): Promise<string> {
        return `http://preview.localhost:${port}`;
    }
    public async setPreviewNetwork(): Promise<void> {}
    public async kill(): Promise<void> {
        this.killed = true;
    }
}
class FakeProvider implements SandboxProvider {
    public readonly handle = new FakeHandle(randomUUID());
    public async create(): Promise<SandboxHandle> {
        return this.handle;
    }
    public async connect(id: string): Promise<SandboxHandle> {
        assert.equal(id, this.handle.id);
        return this.handle;
    }
}

function fixture(): { job: CreateRunJob; token: string } {
    const token = 'lease-'.repeat(8);
    const source = Buffer.from('PK synthetic fixture');
    return {
        token,
        job: {
            contract_version: '1',
            run_id: randomUUID(),
            workspace_id: randomUUID(),
            project_id: randomUUID(),
            attempt_id: randomUUID(),
            lease_token: token,
            lease_expires_at: new Date(Date.now() + 60_000).toISOString(),
            deadline_at: new Date(Date.now() + 300_000).toISOString(),
            source_sha256: createHash('sha256').update(source).digest('hex'),
            source_archive_base64: source.toString('base64'),
            limits: {
                lifetime_seconds: 300,
                output_bytes: 32,
                source_bytes: 1000,
            },
        },
    };
}

void test('creates a scoped run and survives a trusted worker restart', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    await new BuildWorker(provider, state).createRun(job);
    const restarted = new BuildWorker(provider, state);
    const result = await restarted.execute({
        contract_version: '1',
        run_id: job.run_id,
        attempt_id: job.attempt_id,
        lease_token: token,
        request: { tool: 'read_file', path: 'backend/app/Models/Asset.php' },
    });
    assert.equal(result.status, 'ok');
    assert.match(result.stdout, /\[TRUNCATED\]$/);
});

void test('provisions an expiring token-protected preview with synthetic credentials', async () => {
    const provider = new FakeProvider();
    const state = join(
        mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
        'runs.json',
    );
    const worker = new BuildWorker(provider, state);
    const { job } = fixture();
    const preview = {
        ...job,
        preview_token: 'p'.repeat(48),
        preview_user: { email: 'admin@example.test', password: 'A'.repeat(24) },
    } satisfies CreatePreviewJob;

    const result = await worker.createPreview(preview);

    assert.equal(result.status, 'ready');
    assert.match(
        result.url,
        new RegExp(
            `^http://${job.run_id}\\.preview\\.localhost:8201/\\?preview_token=`,
        ),
    );
    assert.ok(
        provider.handle.commands.some((command) =>
            command.includes('migrate:fresh'),
        ),
    );
    assert.ok(
        provider.handle.commands.some((command) =>
            command.includes('TOR2BUILD_PREVIEW_PASSWORD'),
        ),
    );
    assert.ok(
        provider.handle.commands.some((command) =>
            command.includes('firstOrNew'),
        ),
    );
    assert.deepEqual(provider.handle.network, [true, false]);
});

void test('creates a lease-scoped source checkpoint and force-recreates from it', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    const worker = new BuildWorker(provider, state);
    await worker.createRun(job);
    const checkpoint = await worker.snapshot({
        contract_version: '1',
        run_id: job.run_id,
        attempt_id: job.attempt_id,
        lease_token: token,
    });
    assert.equal(checkpoint.bytes, Buffer.byteLength('PK checkpoint fixture'));
    assert.equal(
        Buffer.from(checkpoint.archive_base64, 'base64').toString(),
        'PK checkpoint fixture',
    );
    assert.match(
        provider.handle.commands.at(-1) ?? '',
        /tor2build-tool snapshot/,
    );
});

void test('rejects traversal and stale leases before reaching the sandbox', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    const worker = new BuildWorker(provider, state);
    await worker.createRun(job);
    await assert.rejects(
        worker.execute({
            contract_version: '1',
            run_id: job.run_id,
            attempt_id: job.attempt_id,
            lease_token: token,
            request: { tool: 'read_file', path: '../.env' },
        }),
        /escaping/,
    );
    await assert.rejects(
        worker.execute({
            contract_version: '1',
            run_id: job.run_id,
            attempt_id: job.attempt_id,
            lease_token: 'wrong-'.repeat(8),
            request: { tool: 'read_file', path: 'backend/.env' },
        }),
        /lease/,
    );
    assert.equal(provider.handle.commands.length, 1);
});

void test('opens dependency egress only around locked installation and always closes it', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    const worker = new BuildWorker(provider, state);
    await worker.createRun(job);
    await worker.execute({
        contract_version: '1',
        run_id: job.run_id,
        attempt_id: job.attempt_id,
        lease_token: token,
        request: { tool: 'run_command', command_id: 'backend_install' },
    });
    assert.deepEqual(provider.handle.network, [true, false]);
});

void test('cancellation kills and forgets only the selected run', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    const worker = new BuildWorker(provider, state);
    await worker.createRun(job);
    await worker.cancel(job.run_id);
    assert.equal(provider.handle.killed, true);
    await assert.rejects(
        worker.execute({
            contract_version: '1',
            run_id: job.run_id,
            attempt_id: job.attempt_id,
            lease_token: token,
            request: { tool: 'read_file', path: 'README.md' },
        }),
        /lease/,
    );
});

void test('attempt scope, run scope, and deadlines isolate callbacks', async () => {
    const provider = new FakeProvider(),
        state = join(
            mkdtempSync(join(tmpdir(), 'tor2build-worker-')),
            'runs.json',
        );
    const { job, token } = fixture();
    const worker = new BuildWorker(provider, state);
    await worker.createRun(job);
    await assert.rejects(
        worker.execute({
            contract_version: '1',
            run_id: job.run_id,
            attempt_id: randomUUID(),
            lease_token: token,
            request: { tool: 'read_file', path: 'README.md' },
        }),
        /lease/,
    );
    await assert.rejects(
        worker.execute({
            contract_version: '1',
            run_id: randomUUID(),
            attempt_id: job.attempt_id,
            lease_token: token,
            request: { tool: 'read_file', path: 'README.md' },
        }),
        /lease/,
    );
    const expired = fixture();
    expired.job.deadline_at = new Date(Date.now() - 1).toISOString();
    await assert.rejects(
        new BuildWorker(
            new FakeProvider(),
            join(mkdtempSync(join(tmpdir(), 'tor2build-worker-')), 'runs.json'),
        ).createRun(expired.job),
        /Expired/,
    );
});
