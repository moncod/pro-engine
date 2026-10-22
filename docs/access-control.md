# Workspace access control

Builder roles are explicit and combinable. They are unrelated to roles generated inside
a customer's application.

| Capability                                     | Owner | Editor | Reviewer | Viewer |
| ---------------------------------------------- | :---: | :----: | :------: | :----: |
| Read workspace/project and permitted artifacts |   ✓   |   ✓    |    ✓     |   ✓    |
| Export/download permitted artifacts            |   ✓   |   ✓    |    ✓     |   ✓    |
| Upload sources and edit drafts                 |       |   ✓    |          |        |
| Request allowed generation                     |       |   ✓    |          |        |
| Review and approve/reject specifications       |       |        |    ✓     |        |
| Manage members and workspace settings          |   ✓   |        |          |        |

The creator receives Owner+Editor+Reviewer, explicitly, rather than Owner implicitly
granting every capability. The final Owner cannot be removed. A user may have different
role combinations in each workspace.

All authorization is enforced server-side through `WorkspaceAuthorizer`. Unknown or
cross-tenant resources return 404; known resources without the necessary capability
return 403. UI visibility is not an authorization boundary.

Private artifacts use server-generated storage keys on the `private` disk. Downloads
are streamed only after project/artifact scope and current membership are checked, with
`private, no-store` caching. Storage keys and reusable credentials are not returned as
download authority. Future signed URLs must be short-lived and may remain valid only
until their explicit expiry.

Queued operations persist workspace/project, initiator, requested capability, source or
snapshot binding, and idempotency context. Execution and publication must call the
authorization recheck; membership removal cancels stale queued work.
