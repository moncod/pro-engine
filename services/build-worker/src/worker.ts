import { createHash, timingSafeEqual } from 'node:crypto';
import { mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import type {
    CreatePreviewJob,
    CreateRunJob,
    SandboxResult,
    SnapshotRunJob,
    ToolJob,
} from './contracts.js';
import {
    commandIds,
    validateId,
    validateLease,
    validateRelativePath,
} from './contracts.js';
import type { SandboxProvider } from './provider.js';
interface RunState {
    sandboxId: string;
    attemptId: string;
    leaseHash: string;
    deadline: number;
    outputBytes: number;
}
export class BuildWorker {
    private readonly runs = new Map<string, RunState>();
    public constructor(
        private readonly provider: SandboxProvider,
        private readonly statePath = process.env.BUILD_WORKER_STATE_PATH ??
            '/data/runs.json',
    ) {
        try {
            const saved = JSON.parse(
                readFileSync(this.statePath, 'utf8'),
            ) as Record<string, RunState>;
            for (const [runId, state] of Object.entries(saved))
                this.runs.set(runId, state);
        } catch {
            /* A missing state file is an empty worker, not a fallback sandbox. */
        }
    }
    public async createRun(
        job: CreateRunJob,
    ): Promise<{ sandbox_id: string; status: 'ready' }> {
        if (
            job?.contract_version !== '1' ||
            !job.limits ||
            !Number.isInteger(job.limits.lifetime_seconds) ||
            !Number.isInteger(job.limits.output_bytes) ||
            !Number.isInteger(job.limits.source_bytes) ||
            job.limits.lifetime_seconds < 1 ||
            job.limits.output_bytes < 1 ||
            job.limits.source_bytes < 1
        )
            throw new Error('Invalid create-run contract.');
        validateId(job.run_id, 'run_id');
        validateId(job.workspace_id, 'workspace_id');
        validateId(job.project_id, 'project_id');
        validateId(job.attempt_id, 'attempt_id');
        validateLease(job.lease_token);
        const deadline = Date.parse(job.deadline_at),
            leaseExpiry = Date.parse(job.lease_expires_at);
        if (
            !Number.isFinite(deadline) ||
            !Number.isFinite(leaseExpiry) ||
            deadline <= Date.now() ||
            leaseExpiry <= Date.now()
        )
            throw new Error('Expired run deadline or lease.');
        const archive = Buffer.from(job.source_archive_base64, 'base64');
        if (
            archive.length === 0 ||
            archive.length > job.limits.source_bytes ||
            archive.length > 50_000_000
        )
            throw new Error('Source archive is empty or oversized.');
        if (
            createHash('sha256').update(archive).digest('hex') !==
            job.source_sha256
        )
            throw new Error('Source archive hash mismatch.');
        const existing = this.runs.get(job.run_id);
        if (existing && job.force_recreate) {
            try {
                await (await this.provider.connect(existing.sandboxId)).kill();
            } catch {
                // An expired or externally removed sandbox is already safely gone.
            }
            this.runs.delete(job.run_id);
            this.persist();
        }
        if (existing && !job.force_recreate && existing.deadline > Date.now()) {
            await this.provider.connect(existing.sandboxId);
            this.runs.set(job.run_id, {
                sandboxId: existing.sandboxId,
                attemptId: job.attempt_id,
                leaseHash: this.hash(job.lease_token),
                deadline: Math.min(existing.deadline, deadline),
                outputBytes: Math.min(job.limits.output_bytes, 2_000_000),
            });
            this.persist();
            return { sandbox_id: existing.sandboxId, status: 'ready' };
        }
        const lifetime = Math.min(
            job.limits.lifetime_seconds,
            3600,
            Math.ceil((deadline - Date.now()) / 1000),
        );
        const sandbox = await this.provider.create(job.run_id, lifetime * 1000);
        try {
            await sandbox.write('/tmp/source.zip', archive);
            const prepared = await sandbox.run(
                '/usr/local/bin/tor2build-tool prepare /tmp/source.zip',
                60_000,
            );
            if (prepared.exit_code !== 0)
                throw new Error('Sandbox rejected source archive.');
            this.runs.set(job.run_id, {
                sandboxId: sandbox.id,
                attemptId: job.attempt_id,
                leaseHash: this.hash(job.lease_token),
                deadline,
                outputBytes: Math.min(job.limits.output_bytes, 2_000_000),
            });
            this.persist();
            return { sandbox_id: sandbox.id, status: 'ready' };
        } catch (error) {
            await sandbox.kill();
            throw error;
        }
    }
    public async snapshot(
        job: SnapshotRunJob,
    ): Promise<{ archive_base64: string; sha256: string; bytes: number }> {
        if (job?.contract_version !== '1')
            throw new Error('Invalid snapshot contract.');
        validateId(job.run_id, 'run_id');
        validateId(job.attempt_id, 'attempt_id');
        validateLease(job.lease_token);
        const state = this.runs.get(job.run_id);
        if (
            !state ||
            state.attemptId !== job.attempt_id ||
            state.deadline <= Date.now() ||
            !this.matches(state.leaseHash, job.lease_token)
        )
            throw new Error('Stale, expired, or mismatched run lease.');
        const sandbox = await this.provider.connect(state.sandboxId);
        const path = `/tmp/tor2build-snapshot-${job.attempt_id}.zip`;
        const result = await sandbox.run(
            `/usr/local/bin/tor2build-tool snapshot '${path}'`,
            60_000,
        );
        if (result.exit_code !== 0)
            throw new Error('Sandbox source snapshot failed.');
        const archive = await sandbox.read(path, 50_000_000);
        return {
            archive_base64: Buffer.from(archive).toString('base64'),
            sha256: createHash('sha256').update(archive).digest('hex'),
            bytes: archive.byteLength,
        };
    }
    public async createPreview(
        job: CreatePreviewJob,
    ): Promise<{ sandbox_id: string; status: 'ready'; url: string }> {
        if (
            typeof job.preview_token !== 'string' ||
            !/^[A-Za-z0-9_-]{32,128}$/.test(job.preview_token) ||
            typeof job.preview_user?.email !== 'string' ||
            !/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$/.test(
                job.preview_user.email,
            ) ||
            typeof job.preview_user?.password !== 'string' ||
            !/^[A-Za-z0-9]{16,128}$/.test(job.preview_user.password)
        )
            throw new Error('Invalid preview token.');
        const created = await this.createRun(job);
        const state = this.runs.get(job.run_id);
        if (!state) throw new Error('Preview sandbox state is unavailable.');
        const sandbox = await this.provider.connect(state.sandboxId);
        try {
            await sandbox.setDependencyNetwork(true);
            try {
                for (const [stage, command] of [
                    [
                        'backend dependency installation',
                        'cd /workspace/backend && composer install --no-interaction --no-progress --prefer-dist',
                    ],
                    [
                        'frontend dependency installation',
                        'cd /workspace/web && npm ci --no-audit',
                    ],
                ] as const) {
                    const result = await sandbox.run(command, 300_000);
                    if (result.exit_code !== 0)
                        throw this.previewFailure(stage, result, job);
                }
            } finally {
                await sandbox.setDependencyNetwork(false);
            }
            await sandbox.setPreviewNetwork();
            for (const [stage, command] of [
                [
                    'database migration and seed',
                    'cd /workspace/backend && php artisan migrate:fresh --seed --force',
                ],
                [
                    'preview user provisioning',
                    `cd /workspace/backend && TOR2BUILD_PREVIEW_EMAIL='${job.preview_user.email}' TOR2BUILD_PREVIEW_PASSWORD='${job.preview_user.password}' php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $email=getenv("TOR2BUILD_PREVIEW_EMAIL"); $user=App\\Models\\User::query()->firstOrNew(["email"=>$email]); if (!$user->exists) { $user->forceFill(["name"=>"Preview Administrator", "email"=>$email]); if (Illuminate\\Support\\Facades\\Schema::hasColumn("users", "role")) { $user->setAttribute("role", "admin"); } if (Illuminate\\Support\\Facades\\Schema::hasColumn("users", "active")) { $user->setAttribute("active", true); } if (Illuminate\\Support\\Facades\\Schema::hasColumn("users", "province_id") && Illuminate\\Support\\Facades\\Schema::hasTable("provinces")) { $user->setAttribute("province_id", Illuminate\\Support\\Facades\\DB::table("provinces")->value("id")); } } $user->forceFill(["password"=>Illuminate\\Support\\Facades\\Hash::make(getenv("TOR2BUILD_PREVIEW_PASSWORD"))])->save();'`,
                ],
                [
                    'frontend production build',
                    'cd /workspace/web && npm run build',
                ],
            ] as const) {
                const result = await sandbox.run(command, 300_000);
                if (result.exit_code !== 0)
                    throw this.previewFailure(stage, result, job);
            }
            const token = job.preview_token.replaceAll("'", '');
            const started = await sandbox.run(
                `cd /workspace/backend && nohup php artisan serve --host=127.0.0.1 --port=8000 >/tmp/preview-backend.log 2>&1 & TOR2BUILD_PREVIEW_TOKEN='${token}' nohup /usr/local/bin/tor2build-preview >/tmp/preview-proxy.log 2>&1 & for attempt in $(seq 1 100); do curl -fsS 'http://127.0.0.1:8080/?preview_token=${token}' >/dev/null && exit 0; sleep 0.2; done; tail -c 4000 /tmp/preview-backend.log /tmp/preview-proxy.log >&2; exit 1`,
                30_000,
            );
            if (started.exit_code !== 0)
                throw this.previewFailure('service startup', started, job);
        } catch (error) {
            try {
                await sandbox.kill();
            } catch {
                // An expired or externally removed sandbox is already gone.
            }
            this.runs.delete(job.run_id);
            this.persist();
            throw error;
        }
        const url = new URL(
            process.env.PREVIEW_PUBLIC_BASE_URL ??
                'http://preview.localhost:8201',
        );
        url.hostname = `${job.run_id}.${url.hostname}`;
        url.pathname = '/';
        return {
            ...created,
            url: `${url.toString()}?preview_token=${encodeURIComponent(job.preview_token)}`,
        };
    }

    private previewFailure(
        stage: string,
        result: { stdout: string; stderr: string },
        job: CreatePreviewJob,
    ): Error {
        const detail = `${result.stderr}\n${result.stdout}`
            .replaceAll(job.preview_token, '[REDACTED]')
            .replaceAll(job.preview_user.password, '[REDACTED]')
            .replaceAll(job.preview_user.email, '[PREVIEW_EMAIL]')
            .replaceAll(/\s+/g, ' ')
            .trim()
            .slice(0, 1200);
        return new Error(
            `Preview ${stage} failed${detail ? `: ${detail}` : '.'}`,
        );
    }

    public previewTarget(runId: string): string {
        const state = this.runs.get(validateId(runId, 'preview_id'));
        if (!state || state.deadline <= Date.now())
            throw new Error('Preview is expired or unavailable.');
        return `http://tor2build-sandbox-${runId}:8080`;
    }
    public async execute(
        job: ToolJob,
    ): Promise<SandboxResult & { status: 'ok' | 'failed' }> {
        if (
            job?.contract_version !== '1' ||
            !job.request ||
            !['read_file', 'write_file', 'delete_file', 'run_command'].includes(
                job.request.tool,
            )
        )
            throw new Error('Invalid tool contract.');
        validateId(job.run_id, 'run_id');
        validateId(job.attempt_id, 'attempt_id');
        validateLease(job.lease_token);
        const state = this.runs.get(job.run_id);
        if (
            !state ||
            state.attemptId !== job.attempt_id ||
            state.deadline <= Date.now() ||
            !this.matches(state.leaseHash, job.lease_token)
        )
            throw new Error('Stale, expired, or mismatched run lease.');
        let payload: Record<string, unknown>;
        if (job.request.tool === 'run_command') {
            if (!commandIds.includes(job.request.command_id))
                throw new Error('Command is not allowlisted.');
            payload = {
                tool: job.request.tool,
                command_id: job.request.command_id,
            };
        } else {
            const path = validateRelativePath(job.request.path);
            if (
                job.request.tool === 'write_file' &&
                (typeof job.request.content !== 'string' ||
                    Buffer.byteLength(job.request.content) > 250_000)
            )
                throw new Error('Patch content is missing or oversized.');
            payload = {
                tool: job.request.tool,
                path,
                content:
                    job.request.tool === 'write_file'
                        ? job.request.content
                        : null,
                offset:
                    job.request.tool === 'read_file'
                        ? Math.max(
                              0,
                              Math.min(
                                  250_000,
                                  Number(job.request.offset ?? 0),
                              ),
                          )
                        : null,
                limit:
                    job.request.tool === 'read_file'
                        ? Math.max(
                              1,
                              Math.min(
                                  50_000,
                                  Number(job.request.limit ?? 16_000),
                              ),
                          )
                        : null,
            };
        }
        const encoded = Buffer.from(JSON.stringify(payload)).toString(
            'base64url',
        );
        const sandbox = await this.provider.connect(state.sandboxId);
        const dependencyInstall =
            job.request.tool === 'run_command' &&
            ['backend_install', 'frontend_install'].includes(
                job.request.command_id,
            );
        if (dependencyInstall) await sandbox.setDependencyNetwork(true);
        let result: SandboxResult;
        try {
            result = await sandbox.run(
                `/usr/local/bin/tor2build-tool execute '${encoded}'`,
                Math.min(300_000, state.deadline - Date.now()),
            );
        } finally {
            if (dependencyInstall) await sandbox.setDependencyNetwork(false);
        }
        if (job.request.tool === 'read_file' && result.exit_code === 0) {
            try {
                const decoded = JSON.parse(result.stdout) as {
                    content?: unknown;
                    offset?: unknown;
                };
                if (
                    typeof decoded.content === 'string' &&
                    typeof decoded.offset !== 'number'
                ) {
                    const offset = Math.max(
                        0,
                        Math.min(250_000, Number(job.request.offset ?? 0)),
                    );
                    const limit = Math.max(
                        1,
                        Math.min(50_000, Number(job.request.limit ?? 16_000)),
                    );
                    const chunk = decoded.content.slice(offset, offset + limit);
                    result.stdout = JSON.stringify({
                        content: chunk,
                        offset,
                        next_offset: offset + chunk.length,
                        eof: offset + chunk.length >= decoded.content.length,
                    });
                }
            } catch {
                throw new Error('Sandbox returned malformed read_file output.');
            }
        }
        result.stdout = this.cap(result.stdout, state.outputBytes);
        result.stderr = this.cap(result.stderr, state.outputBytes);
        return { ...result, status: result.exit_code === 0 ? 'ok' : 'failed' };
    }
    public async cancel(runId: string): Promise<void> {
        const state = this.runs.get(validateId(runId, 'run_id'));
        if (!state) return;
        try {
            await (await this.provider.connect(state.sandboxId)).kill();
        } catch {
            // Expired or externally removed sandboxes are already stopped.
        } finally {
            this.runs.delete(runId);
            this.persist();
        }
    }
    private hash(token: string): string {
        return createHash('sha256').update(token).digest('hex');
    }
    private matches(expected: string, token: string): boolean {
        return timingSafeEqual(
            Buffer.from(expected),
            Buffer.from(this.hash(token)),
        );
    }
    private cap(value: string, bytes: number): string {
        const buffer = Buffer.from(value);
        return buffer.length <= bytes
            ? value
            : `${buffer.subarray(0, bytes).toString()}\n[TRUNCATED]`;
    }
    private persist(): void {
        mkdirSync(dirname(this.statePath), { recursive: true });
        const temporary = `${this.statePath}.tmp`;
        writeFileSync(
            temporary,
            JSON.stringify(Object.fromEntries(this.runs)),
            { mode: 0o600 },
        );
        renameSync(temporary, this.statePath);
    }
}
