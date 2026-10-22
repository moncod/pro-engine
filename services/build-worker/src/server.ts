import {
    createServer,
    type IncomingMessage,
    type ServerResponse,
} from 'node:http';
import { timingSafeEqual } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { BuildWorker } from './worker.js';
import { createSandboxProvider } from './provider.js';
import type {
    CreatePreviewJob,
    CreateRunJob,
    SnapshotRunJob,
    ToolJob,
} from './contracts.js';

for (const name of ['BUILD_WORKER_TOKEN', 'E2B_API_KEY']) {
    const path = process.env[`${name}_FILE`];
    if (!process.env[name] && path)
        process.env[name] = readFileSync(path, 'utf8')
            .split(/\r?\n/, 1)[0]
            ?.trim();
}

const worker = new BuildWorker(createSandboxProvider());
const port = Number(process.env.PORT ?? 8201);
const previewBaseHost = new URL(
    process.env.PREVIEW_PUBLIC_BASE_URL ?? 'http://preview.localhost:8201',
).hostname.toLowerCase();

function authenticated(request: IncomingMessage): boolean {
    const expected = process.env.BUILD_WORKER_TOKEN ?? '';
    const supplied =
        request.headers.authorization?.replace(/^Bearer /, '') ?? '';
    return (
        expected.length >= 32 &&
        supplied.length === expected.length &&
        timingSafeEqual(Buffer.from(expected), Buffer.from(supplied))
    );
}
async function body(request: IncomingMessage): Promise<unknown> {
    const chunks: Buffer[] = [];
    let size = 0;
    for await (const chunk of request) {
        const bytes = Buffer.from(chunk);
        size += bytes.length;
        if (size > 70_000_000) throw new Error('Request body is oversized.');
        chunks.push(bytes);
    }
    return JSON.parse(Buffer.concat(chunks).toString('utf8'));
}
function reply(response: ServerResponse, status: number, value: unknown): void {
    const payload = JSON.stringify(value);
    response.writeHead(status, {
        'Content-Type': 'application/json',
        'Content-Length': Buffer.byteLength(payload),
        'Cache-Control': 'no-store',
    });
    response.end(payload);
}

createServer(async (request, response) => {
    if (request.method === 'GET' && request.url === '/health/live')
        return reply(response, 200, { status: 'ok' });
    const requestHost = request.headers.host
        ?.replace(/:\d+$/, '')
        .toLowerCase();
    const previewSuffix = `.${previewBaseHost}`;
    const previewHostId = requestHost?.endsWith(previewSuffix)
        ? requestHost.slice(0, -previewSuffix.length)
        : undefined;
    const previewHost = previewHostId?.match(/^([0-9a-f-]{36})$/i);
    const previewPath = request.url?.match(
        /^\/preview\/([0-9a-f-]{36})(\/[^?]*)?(\?.*)?$/i,
    );
    const previewId = previewHost?.[1] ?? previewPath?.[1];
    if (previewId) {
        try {
            const relativeUrl = previewHost
                ? (request.url ?? '/')
                : `${previewPath?.[2] ?? '/'}${previewPath?.[3] ?? ''}`;
            const target = `${worker.previewTarget(previewId)}${relativeUrl}`;
            const chunks: Buffer[] = [];
            let size = 0;
            for await (const chunk of request) {
                const bytes = Buffer.from(chunk);
                size += bytes.length;
                if (size > 2_000_000)
                    throw new Error('Preview request is oversized.');
                chunks.push(bytes);
            }
            const headers = new Headers();
            for (const [key, value] of Object.entries(request.headers)) {
                if (
                    value &&
                    !['host', 'connection', 'content-length'].includes(key)
                )
                    headers.set(
                        key,
                        Array.isArray(value) ? value.join(', ') : value,
                    );
            }
            const requestInit: RequestInit = {
                method: request.method ?? 'GET',
                headers,
                redirect: 'manual',
            };
            if (!['GET', 'HEAD'].includes(request.method ?? 'GET'))
                requestInit.body = Uint8Array.from(Buffer.concat(chunks));
            const upstream = await fetch(target, requestInit);
            const payload = Buffer.from(await upstream.arrayBuffer());
            if (payload.length > 2_000_000)
                throw new Error('Preview response is oversized.');
            const outgoing: Record<string, string | string[]> = {
                'Content-Length': String(payload.length),
                'Cache-Control': 'no-store',
            };
            upstream.headers.forEach((value, key) => {
                if (
                    ![
                        'connection',
                        'transfer-encoding',
                        'content-length',
                        'set-cookie',
                    ].includes(key)
                )
                    outgoing[key] = value;
            });
            const setCookies = upstream.headers.getSetCookie();
            if (setCookies.length > 0) outgoing['set-cookie'] = setCookies;
            response.writeHead(upstream.status, outgoing);
            response.end(payload);
            return;
        } catch {
            return reply(response, 502, {
                error: {
                    code: 'preview_unavailable',
                    message: 'Preview is unavailable or expired.',
                },
            });
        }
    }
    if (!authenticated(request))
        return reply(response, 401, {
            error: {
                code: 'unauthorized',
                message: 'Worker authentication failed.',
            },
        });
    try {
        if (request.method === 'POST' && request.url === '/v1/runs')
            return reply(response, 201, {
                data: await worker.createRun(
                    (await body(request)) as CreateRunJob,
                ),
            });
        if (
            request.method === 'POST' &&
            request.url === '/v1/coding-tools/execute'
        )
            return reply(response, 200, {
                data: await worker.execute((await body(request)) as ToolJob),
            });
        if (request.method === 'POST' && request.url === '/v1/runs/snapshot')
            return reply(response, 200, {
                data: await worker.snapshot(
                    (await body(request)) as SnapshotRunJob,
                ),
            });
        if (request.method === 'POST' && request.url === '/v1/previews')
            return reply(response, 201, {
                data: await worker.createPreview(
                    (await body(request)) as CreatePreviewJob,
                ),
            });
        const previewMatch = request.url?.match(
            /^\/v1\/previews\/([0-9a-f-]{36})\/stop$/i,
        );
        if (request.method === 'POST' && previewMatch?.[1]) {
            await worker.cancel(previewMatch[1]);
            return reply(response, 200, { data: { status: 'stopped' } });
        }
        const match = request.url?.match(
            /^\/v1\/runs\/([0-9a-f-]{36})\/cancel$/i,
        );
        if (request.method === 'POST' && match?.[1]) {
            await worker.cancel(match[1]);
            return reply(response, 200, { data: { status: 'cancelled' } });
        }
        return reply(response, 404, {
            error: { code: 'not_found', message: 'Worker route not found.' },
        });
    } catch (error) {
        const message =
            error instanceof Error ? error.message : 'unknown_error';
        console.error('Build worker request failed:', message);
        const blocked = message === 'blocked_credentials';
        // Preview stage failures are already bounded and scrubbed by
        // BuildWorker.previewFailure(). Returning that diagnostic lets the
        // control plane persist an actionable failure instead of an opaque 422.
        const previewDiagnostic = message.startsWith('Preview ')
            ? message.slice(0, 1200)
            : null;
        return reply(response, blocked ? 503 : 422, {
            error: {
                code: blocked ? 'blocked_credentials' : 'invalid_job',
                message: blocked
                    ? 'Sandbox credentials or template are unavailable.'
                    : (previewDiagnostic ??
                      'Worker rejected the scoped request.'),
            },
        });
    }
}).listen(port, '0.0.0.0');
