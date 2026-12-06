# Development workflow

The root [AGENTS.md](../AGENTS.md) contains the persistent development instructions. It preserves approved specifications and existing security requirements while reducing repeated exploration, testing, and documentation. Task-specific requirements may require additional verification.

Start with [implementation-progress.md](../implementation-progress.md), verify the expected Git checkpoint and working tree, fetch the remote, and create or safely reuse the requested branch. Read only the relevant implementation guide and source files. Reuse existing services and test helpers; do not scan dependencies or rebuild completed work.

## Verification selection

| Change or milestone | Required verification |
|---|---|
| Reliable, unchanged previous checkpoint | Verify commit, working tree, and recorded results; no automatic full baseline rerun |
| New or modified functionality | Meaningful new/modified tests and directly affected existing tests |
| Security, permissions, credentials, sessions, account restrictions, privacy, shared moderation, financial integrity, or constraints | Relevant security and database integration tests immediately |
| MariaDB locks, transactions, concurrency, SQL compatibility, or constraints | MariaDB-specific tests on an isolated database |
| Prompts 24–26 | Targeted verification, including mandatory security and database checks |
| Prompt 27 | Integration verification |
| Prompt 28 | Postman validation |
| Prompt 29 | Essential coverage gaps |
| Prompt 30 | OpenAPI contract validation |
| Prompt 31 | Complete SQLite and isolated MariaDB regression suites |
| Other prompts | Targeted tests, with broader regression when justified by the change or task requirements |
| Documentation-only workflow changes | Review documentation, links, scope, and whitespace; no application regression unless required by the task |

After a failure, rerun affected tests first. Keep output compact, inspect details when needed, and do not repeat unchanged passing tests. Report exactly what ran; targeted verification must never be presented as a full regression.

Use the existing isolated testing configuration. Verify the effective test database before destructive setup. Never use development/production databases, modify real administrator credentials, or stop XAMPP. Track an isolated MariaDB instance's port and PID and clean up only that instance.

Update the feature guide, progress record, and existing Postman collection for feature changes. Reference shared documentation instead of copying it, retain unresolved limitations, and record migration/deployment requirements. Review only related staged changes, check formatting and whitespace, commit and push the feature branch, and compare the remote hash with the local commit. Do not merge or force push automatically.

Finish with a concise factual report and stop before the next prompt. The documentation-only adoption of this workflow does not change application behavior, API contracts, migrations, or the recorded Prompt 18 test results.
