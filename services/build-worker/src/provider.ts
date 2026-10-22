import { Sandbox } from 'e2b';
import { execFile, spawn } from 'node:child_process';
import { promisify } from 'node:util';
import type { SandboxResult } from './contracts.js';

const execFileAsync = promisify(execFile);
export interface SandboxHandle {
    readonly id: string;
    run(command: string, timeoutMs: number): Promise<SandboxResult>;
    write(path: string, bytes: Uint8Array): Promise<void>;
    read(path: string, maxBytes: number): Promise<Uint8Array>;
    setDependencyNetwork(enabled: boolean): Promise<void>;
    setPreviewNetwork(): Promise<void>;
    publicUrl(port: number): Promise<string>;
    kill(): Promise<void>;
}
export interface SandboxProvider {
    create(runId: string, lifetimeMs: number): Promise<SandboxHandle>;
    connect(sandboxId: string): Promise<SandboxHandle>;
}

class LocalDockerHandle implements SandboxHandle {
    public constructor(
        public readonly id: string,
        private readonly dependencyNetwork: string,
        private readonly previewNetwork: string,
    ) {}
    public async run(
        command: string,
        timeoutMs: number,
    ): Promise<SandboxResult> {
        const started = Date.now();
        try {
            const result = await execFileAsync(
                'docker',
                ['exec', this.id, 'sh', '-lc', command],
                { timeout: timeoutMs, maxBuffer: 2_500_000 },
            );
            return {
                exit_code: 0,
                stdout: result.stdout,
                stderr: result.stderr,
                duration_ms: Date.now() - started,
            };
        } catch (error) {
            const failure = error as {
                code?: number | string;
                stdout?: string;
                stderr?: string;
            };
            return {
                exit_code:
                    typeof failure.code === 'number' ? failure.code : 124,
                stdout: failure.stdout ?? '',
                stderr: failure.stderr ?? 'Local Docker command failed.',
                duration_ms: Date.now() - started,
            };
        }
    }
    public async write(path: string, bytes: Uint8Array): Promise<void> {
        await new Promise<void>((resolve, reject) => {
            const child = spawn(
                'docker',
                [
                    'exec',
                    '-i',
                    this.id,
                    'sh',
                    '-c',
                    'umask 077; cat > "$1"',
                    'sh',
                    path,
                ],
                {
                    stdio: ['pipe', 'ignore', 'pipe'],
                },
            );
            let error = '';
            child.stderr.setEncoding('utf8');
            child.stderr.on('data', (chunk: string) => {
                error += chunk;
            });
            child.once('error', reject);
            child.once('close', (code) =>
                code === 0
                    ? resolve()
                    : reject(new Error(error || 'Docker file copy failed.')),
            );
            child.stdin.end(bytes);
        });
    }
    public async read(path: string, maxBytes: number): Promise<Uint8Array> {
        return await new Promise<Uint8Array>((resolve, reject) => {
            const child = spawn(
                'docker',
                ['exec', this.id, 'sh', '-c', 'cat "$1"', 'sh', path],
                { stdio: ['ignore', 'pipe', 'pipe'] },
            );
            const chunks: Buffer[] = [];
            let total = 0;
            let error = '';
            child.stdout.on('data', (chunk: Buffer) => {
                total += chunk.length;
                if (total > maxBytes) child.kill('SIGKILL');
                else chunks.push(chunk);
            });
            child.stderr.setEncoding('utf8');
            child.stderr.on('data', (chunk: string) => {
                error += chunk;
            });
            child.once('error', reject);
            child.once('close', (code) =>
                code === 0 && total <= maxBytes
                    ? resolve(Buffer.concat(chunks))
                    : reject(
                          new Error(
                              total > maxBytes
                                  ? 'Sandbox file exceeds snapshot limit.'
                                  : error || 'Docker file read failed.',
                          ),
                      ),
            );
        });
    }
    public async setDependencyNetwork(enabled: boolean): Promise<void> {
        if (enabled) {
            // Docker's special `none` network is exclusive: it must be removed
            // before the short-lived dependency-egress bridge can be attached.
            await execFileAsync(
                'docker',
                ['network', 'disconnect', 'none', this.id],
                { timeout: 15_000 },
            );
            try {
                await execFileAsync(
                    'docker',
                    ['network', 'connect', this.dependencyNetwork, this.id],
                    { timeout: 15_000 },
                );
            } catch (error) {
                // Restore the deny-all network if opening dependency egress fails.
                await execFileAsync(
                    'docker',
                    ['network', 'connect', 'none', this.id],
                    { timeout: 15_000 },
                );
                throw error;
            }

            return;
        }

        await execFileAsync(
            'docker',
            ['network', 'disconnect', '-f', this.dependencyNetwork, this.id],
            { timeout: 15_000 },
        );
        await execFileAsync('docker', ['network', 'connect', 'none', this.id], {
            timeout: 15_000,
        });
    }
    public async publicUrl(port: number): Promise<string> {
        const { stdout } = await execFileAsync(
            'docker',
            ['port', this.id, `${port}/tcp`],
            { timeout: 10_000 },
        );
        const match = stdout
            .trim()
            .match(/(?:127\.0\.0\.1|0\.0\.0\.0|\[::\]):(\d+)$/);
        if (!match?.[1]) throw new Error('Docker preview port is unavailable.');
        return `http://preview.localhost:${match[1]}`;
    }
    public async setPreviewNetwork(): Promise<void> {
        await execFileAsync(
            'docker',
            ['network', 'disconnect', '-f', 'none', this.id],
            {
                timeout: 15_000,
            },
        );
        await execFileAsync(
            'docker',
            ['network', 'connect', this.previewNetwork, this.id],
            {
                timeout: 15_000,
            },
        );
    }
    public async kill(): Promise<void> {
        try {
            await execFileAsync('docker', ['rm', '-f', this.id], {
                timeout: 20_000,
            });
        } catch {
            // An already removed sandbox is safely considered stopped.
        }
    }
}

export class LocalDockerSandboxProvider implements SandboxProvider {
    private readonly image =
        process.env.LOCAL_DOCKER_IMAGE ?? 'tor2build-sandbox:local';
    private readonly dependencyNetwork =
        process.env.LOCAL_DOCKER_DEPENDENCY_NETWORK ??
        'tor2build-dependency-egress';
    private readonly previewNetwork =
        process.env.LOCAL_DOCKER_PREVIEW_NETWORK ??
        'tor2build-preview-isolated';
    public constructor() {
        const janitor = setInterval(() => {
            void this.removeExpired();
        }, 60_000);
        janitor.unref();
        void this.removeExpired();
    }
    public async create(
        runId: string,
        lifetimeMs: number,
    ): Promise<SandboxHandle> {
        await this.ensurePreviewNetwork();
        const name = `tor2build-sandbox-${runId}`;
        const expiresAt = Date.now() + lifetimeMs;
        const { stdout } = await execFileAsync(
            'docker',
            [
                'run',
                '--detach',
                '--rm',
                '--name',
                name,
                '--label',
                'tor2build.sandbox=true',
                '--label',
                `tor2build.run_id=${runId}`,
                '--label',
                `tor2build.expires_at=${expiresAt}`,
                '--network',
                'none',
                '--publish',
                '127.0.0.1::8080',
                '--cap-drop',
                'ALL',
                '--security-opt',
                'no-new-privileges',
                '--read-only',
                '--pids-limit',
                '512',
                '--memory',
                '4g',
                '--cpus',
                '2',
                '--shm-size',
                '256m',
                '--tmpfs',
                '/workspace:rw,nosuid,nodev,exec,size=768m,uid=10001,gid=10001,mode=0750',
                '--tmpfs',
                '/home/runner:rw,nosuid,nodev,exec,size=512m,uid=10001,gid=10001,mode=0700',
                '--tmpfs',
                '/tmp:rw,nosuid,nodev,exec,size=512m,uid=10001,gid=10001,mode=1777',
                this.image,
            ],
            { timeout: 30_000 },
        );
        const id = stdout.trim();
        if (!/^[0-9a-f]{12,64}$/i.test(id))
            throw new Error('Local Docker returned an invalid container ID.');
        const handle = new LocalDockerHandle(
            id,
            this.dependencyNetwork,
            this.previewNetwork,
        );
        const ready = await handle.run(
            'for attempt in $(seq 1 100); do pg_isready -h 127.0.0.1 -p 5432 >/dev/null 2>&1 && exit 0; sleep 0.2; done; exit 1',
            25_000,
        );
        if (ready.exit_code !== 0) {
            await handle.kill();
            throw new Error('Local Docker sandbox did not become ready.');
        }
        const timer = setTimeout(() => {
            void handle.kill();
        }, lifetimeMs);
        timer.unref();
        return handle;
    }
    public async connect(sandboxId: string): Promise<SandboxHandle> {
        if (!/^[0-9a-f]{12,64}$/i.test(sandboxId))
            throw new Error('Invalid local Docker sandbox ID.');
        const { stdout } = await execFileAsync(
            'docker',
            [
                'inspect',
                '--type',
                'container',
                '--format',
                '{{index .Config.Labels "tor2build.sandbox"}} {{index .Config.Labels "tor2build.expires_at"}}',
                sandboxId,
            ],
            { timeout: 10_000 },
        );
        const [owned, expiration] = stdout.trim().split(/\s+/, 2);
        if (
            owned !== 'true' ||
            !expiration ||
            Number(expiration) <= Date.now()
        ) {
            if (owned === 'true')
                await new LocalDockerHandle(
                    sandboxId,
                    this.dependencyNetwork,
                    this.previewNetwork,
                ).kill();
            throw new Error(
                'Local Docker sandbox is expired or is not owned by TOR2Build.',
            );
        }
        return new LocalDockerHandle(
            sandboxId,
            this.dependencyNetwork,
            this.previewNetwork,
        );
    }
    private async removeExpired(): Promise<void> {
        try {
            const { stdout } = await execFileAsync(
                'docker',
                [
                    'ps',
                    '--filter',
                    'label=tor2build.sandbox=true',
                    '--format',
                    '{{.ID}} {{.Label "tor2build.expires_at"}}',
                ],
                { timeout: 10_000 },
            );
            for (const line of stdout.trim().split(/\r?\n/)) {
                if (!line) continue;
                const [id, expiration] = line.split(/\s+/, 2);
                if (
                    id &&
                    /^[0-9a-f]{12,64}$/i.test(id) &&
                    expiration &&
                    Number(expiration) <= Date.now()
                ) {
                    await new LocalDockerHandle(
                        id,
                        this.dependencyNetwork,
                        this.previewNetwork,
                    ).kill();
                }
            }
        } catch {
            // A temporary daemon outage is retried by the next janitor pass.
        }
    }
    private async ensurePreviewNetwork(): Promise<void> {
        try {
            await execFileAsync(
                'docker',
                ['network', 'inspect', this.previewNetwork],
                {
                    timeout: 10_000,
                },
            );
        } catch {
            await execFileAsync(
                'docker',
                ['network', 'create', '--internal', this.previewNetwork],
                {
                    timeout: 15_000,
                },
            );
        }
    }
}
class E2BHandle implements SandboxHandle {
    public constructor(private readonly sandbox: Sandbox) {}
    public get id(): string {
        return this.sandbox.sandboxId;
    }
    public async run(
        command: string,
        timeoutMs: number,
    ): Promise<SandboxResult> {
        const started = Date.now();
        const result = await this.sandbox.commands.run(command, { timeoutMs });
        return {
            exit_code: result.exitCode,
            stdout: result.stdout,
            stderr: result.stderr,
            duration_ms: Date.now() - started,
        };
    }
    public async write(path: string, bytes: Uint8Array): Promise<void> {
        await this.sandbox.files.write(path, Uint8Array.from(bytes).buffer);
    }
    public async read(path: string, maxBytes: number): Promise<Uint8Array> {
        const bytes = new Uint8Array(
            await this.sandbox.files.read(path, { format: 'bytes' }),
        );
        if (bytes.byteLength > maxBytes)
            throw new Error('Sandbox file exceeds snapshot limit.');
        return bytes;
    }
    public async setDependencyNetwork(enabled: boolean): Promise<void> {
        await this.sandbox.updateNetwork(
            enabled
                ? {
                      allowOut: [
                          'repo.packagist.org',
                          'github.com',
                          'api.github.com',
                          'codeload.github.com',
                          'objects.githubusercontent.com',
                          'registry.npmjs.org',
                      ],
                      denyOut: ['0.0.0.0/0', '::/0'],
                  }
                : { denyOut: ['0.0.0.0/0', '::/0'] },
        );
    }
    public async publicUrl(port: number): Promise<string> {
        return `https://${this.sandbox.getHost(port)}`;
    }
    public async setPreviewNetwork(): Promise<void> {
        await this.setDependencyNetwork(false);
    }
    public async kill(): Promise<void> {
        await this.sandbox.kill();
    }
}
export class E2BSandboxProvider implements SandboxProvider {
    public async create(
        runId: string,
        lifetimeMs: number,
    ): Promise<SandboxHandle> {
        if (!process.env.E2B_API_KEY || !process.env.E2B_TEMPLATE)
            throw new Error('blocked_credentials');
        const sandbox = await Sandbox.create(process.env.E2B_TEMPLATE, {
            timeoutMs: lifetimeMs,
            secure: true,
            network: { denyOut: ['0.0.0.0/0', '::/0'] },
            metadata: { tor2build_run_id: runId, owner: 'tor2build' },
        });
        return new E2BHandle(sandbox);
    }
    public async connect(sandboxId: string): Promise<SandboxHandle> {
        return new E2BHandle(await Sandbox.connect(sandboxId));
    }
}

export function createSandboxProvider(): SandboxProvider {
    const provider = process.env.SANDBOX_PROVIDER ?? 'local_docker';
    if (provider === 'local_docker') return new LocalDockerSandboxProvider();
    if (provider === 'e2b') return new E2BSandboxProvider();
    throw new Error(`Unsupported sandbox provider: ${provider}`);
}
