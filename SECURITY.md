# Security policy

## Supported versions

TOR2Build is under active development. Security fixes are applied to the current `main`
branch; older commits and generated exports are not supported releases.

## Report a vulnerability

Do not open a public issue for a suspected vulnerability, exposed credential, tenant-data
boundary failure, sandbox escape, or authentication weakness. Use the repository's
[private vulnerability reporting](https://github.com/moncod/pro-engine/security/advisories/new)
to provide:

- the affected commit and component;
- reproduction steps or a minimal proof of concept;
- the expected and observed security boundary; and
- any known impact or exposed data, without including live secrets.

If private reporting is unavailable, contact the repository owner through their GitHub
profile and request a private channel before sharing details.

## Credential and data handling

- Never commit `.env`, OAuth tokens, API keys, private TOR documents, customer data, or
  generated production credentials.
- Use synthetic data for development, tests, screenshots, previews, and public bug reports.
- Treat AI output, uploaded documents, generated archives, worker logs, and imported ZIPs as
  untrusted input.
- Rotate a credential immediately if it appears in any commit; deleting it from the latest
  tree is not sufficient because Git history and forks may retain it.
- Review both the current tree and the complete Git history with a reputable secret scanner
  before publishing a fork or release.

## Security boundaries

The local Docker provider is a development containment mechanism, not a production security
boundary equivalent to a hardened microVM service. A local test pass is not evidence of
staging or production security. See `docs/architecture.md`, `docs/operations.md`, and
`docs/deployment-runbook.md` for the recorded controls and remaining production gates.
