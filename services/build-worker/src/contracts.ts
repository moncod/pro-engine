export const commandIds = [
    'environment_versions',
    'network_isolation',
    'backend_install',
    'backend_migrate',
    'backend_test',
    'frontend_install',
    'frontend_typecheck',
    'frontend_test',
    'frontend_build',
] as const;
export type CommandId = (typeof commandIds)[number];
export type ToolRequest =
    | {
          tool: 'read_file';
          path: string;
          content?: null;
          offset?: number;
          limit?: number;
      }
    | { tool: 'write_file'; path: string; content: string }
    | { tool: 'delete_file'; path: string; content?: null }
    | { tool: 'run_command'; command_id: CommandId };
export interface ToolJob {
    contract_version: '1';
    run_id: string;
    attempt_id: string;
    lease_token: string;
    request: ToolRequest;
}
export interface CreateRunJob {
    contract_version: '1';
    run_id: string;
    workspace_id: string;
    project_id: string;
    attempt_id: string;
    lease_token: string;
    lease_expires_at: string;
    deadline_at: string;
    source_sha256: string;
    source_archive_base64: string;
    force_recreate?: boolean;
    limits: {
        lifetime_seconds: number;
        output_bytes: number;
        source_bytes: number;
    };
}
export interface SnapshotRunJob {
    contract_version: '1';
    run_id: string;
    attempt_id: string;
    lease_token: string;
}
export interface CreatePreviewJob extends CreateRunJob {
    preview_token: string;
    preview_user: { email: string; password: string };
}
export interface SandboxResult {
    exit_code: number;
    stdout: string;
    stderr: string;
    duration_ms: number;
}
export function validateId(value: unknown, field: string): string {
    if (typeof value !== 'string' || !/^[0-9a-f-]{36}$/i.test(value))
        throw new Error(`Invalid ${field}.`);
    return value;
}
export function validateLease(value: unknown): string {
    if (typeof value !== 'string' || value.length < 32 || value.length > 256)
        throw new Error('Invalid lease token.');
    return value;
}
export function validateRelativePath(value: unknown): string {
    if (
        typeof value !== 'string' ||
        value.length === 0 ||
        value.length > 240 ||
        value.includes('\0') ||
        value.startsWith('/') ||
        value.split('/').includes('..')
    )
        throw new Error('Malformed or escaping tool path.');
    return value.replaceAll('\\', '/');
}
