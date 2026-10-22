# TOR2Build build worker

Trusted Node/TypeScript adapter for isolated coding sandboxes. Local development defaults
to short-lived Docker containers; E2B remains an optional cloud provider. Generated
programs never receive control-plane, OAuth, or object-storage credentials. The worker
exposes authenticated, lease-scoped JSON operations only.

For free local use, build the runtime and start the adapter:

```sh
docker build -f services/build-worker/template/e2b.Dockerfile \
  -t tor2build-sandbox:local services/build-worker/template
docker compose up -d --build build-worker
```

Set `SANDBOX_PROVIDER=local_docker`. The adapter receives the Docker socket and can create
or remove host containers, so run it only on a trusted development machine. Sandboxes
start with no network, a read-only root filesystem, dropped Linux capabilities, resource
limits, and writable ephemeral `tmpfs` mounts only for the workspace, runner home, and `/tmp`.
The dependency-install commands temporarily attach a Docker bridge with general outbound
access; unlike the E2B provider, Docker alone does not enforce a hostname allowlist.

For optional E2B use, set `SANDBOX_PROVIDER=e2b`, `E2B_API_KEY`, and `E2B_TEMPLATE`.
The checked-in fake provider is test-only and cannot be selected by configuration.

Commands: `npm ci`, `npm run check`, `npm test`, and `npm run build`.

The custom template is built from `template/e2b.Dockerfile`. It pins the intended PHP,
Node, Composer, PostgreSQL and helper contract, but the template is not a verified live
artifact until P10 credentials are authorized and its runtime-version evidence passes.
