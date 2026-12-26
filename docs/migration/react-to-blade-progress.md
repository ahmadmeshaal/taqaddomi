# Migration checkpoint

- Isolated branch `feature/user-blade` starts at `618bacd84267c8b334729e8c1dd80be38d4e629a`. Uncommitted U06.2 changes were copied here for migration. Original worktrees retain their changes.
- The U06.2 frontend production build and TypeScript completed successfully before migration, with the existing chunk-size warning.
- Admin uses the shared React entry point, a dedicated `/admin/*` router, administrative cookie, and two-factor verification endpoint. Preserve existing behavior.
- User and Admin require separate asset entry points. User remember cookies are currently scoped to the API path. Test restoration across page and API requests before cutover.
- The inventory identifies the authenticated shell’s four unavailable destinations separately from working features. No creator workspace was discovered.
- Release gate remains open. Page parity, isolated workflow tests, responsive browser checks and React cleanup are pending.
