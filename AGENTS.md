# Taqaddomi development instructions

@C:\Users\Orange\.codex\RTK.md

Preserve the existing local RTK requirement: prefix shell commands with `rtk`; use `rtk proxy` when raw output is needed.

## 1. Project architecture

- Laravel 12 backend, Laravel Blade for Guest, User, and Creator pages, and React for Admin and Super Admin.
- PHP 8.4-compatible code.
- MySQL/MariaDB application database; SQLite for isolated automated testing only.
- REST APIs follow the existing API conventions.
- Preserve the fixed Admin and Super Admin permission catalog.
- Preserve approved product specifications and architectural decisions.

## 2. Context efficiency

- Read `implementation-progress.md` before starting a task.
- Read only files and documentation sections directly relevant to the current task.
- Use targeted searches instead of repeatedly scanning the repository.
- Reuse existing services, models, policies, middleware, validators, and test helpers.
- Do not scan `vendor`, `node_modules`, generated files, or unrelated modules.
- Do not rebuild completed functionality.
- Avoid unnecessary agents and duplicated research.
- Keep reasoning summaries and implementation explanations concise.
- Do not repeatedly print unchanged code or complete file contents.

## 3. Implementation rules

- Follow existing repository conventions.
- Keep controllers thin and business logic in appropriate services.
- Prefer simple Laravel solutions over unnecessary abstractions.
- Briefly explain the objective and benefit of major implementation steps.
- Implement only the requested feature.
- Do not modify frontend files during administrative backend development.
- Preserve existing API contracts.
- Use additive migrations when necessary; never modify previously applied migrations.
- Do not silently change approved business rules.

### Administrative management table UI

- Reuse `frontend/src/components/shared/data-table-controls.tsx`, `filter-menus.tsx` and `date-range-filter.tsx` for current and future management lists: compact toolbar, faceted quick filters, contextual Add Filter, editable chips, Sort menu and pagination footer.
- Use the existing shadcn/Base UI Popover, DropdownMenu and styled Select primitives; do not use visible native selects in management list filters/sorting/page size. Quick filters use dashed faceted buttons with semantic option icons and single selected-state checks. Add secondary filters on demand; do not restore always-visible forms or desktop advanced-filter sheets.
- Show removable chips for applied non-default filters and a clear-all action. Keep page size, displayed range, total and navigation in the footer. Preserve every supported backend filter, sort, page size and permission gate.
- Debounce search, cancel obsolete reads, and reset pagination when effective filters, sorting or page size change. Preserve single-value server parameters. Keep date ranges staged until applied, with calendar keyboard navigation and unchanged YYYY-MM-DD semantics; closing discards unsubmitted dates.
- Keep controls compact, bilingual, keyboard accessible and responsive in RTL/LTR and all themes. Use viewport-bounded popovers without background blur. Wrap management table content/actions on mobile where practical. See [the shared table convention](docs/frontend/admin/04.2-modern-filters.md).

## 4. Security rules

### User Platform visual source of truth

- Follow [USER-DESIGN.md](USER-DESIGN.md). The original User Platform reference UI is mandatory visual source of truth: replicate existing reference screens accurately; do not redesign, reinterpret or substitute default component styling.
- Before each user feature, inspect and reuse its original HTML, CSS, shared components and assets. Convert presentation to Blade while retaining production APIs and security; never copy prototype authentication or localStorage business data.
- Only design screens absent from the reference, using its exact visual language. Resolve fonts/icons/styles locally and compare original and implemented pages at identical viewport sizes. Document necessary security/business additions and unavoidable differences.

- Preserve authentication, authorization, CSRF, mandatory administrative TOTP, and session isolation.
- Reuse the existing permission catalog and enforce resource-level authorization.
- Preserve minor-account protections and private-content boundaries.
- Use exact-target report authorization where required.
- Preserve atomic single-use reauthentication.
- Use transactions for security-sensitive mutations and row locking where concurrency requires it.
- Preserve audit and notification consistency.
- Never expose credentials, private content, tokens, storage paths, or authentication secrets.
- Fail closed when a security requirement cannot be satisfied.

## 5. Token-efficient testing strategy

### Baseline verification

Do not rerun the entire previous test suite before every feature. Instead:

- Verify the expected previous commit and working tree.
- Read the recorded previous test results.
- Run a targeted baseline test only if the relevant implementation changed or the previous result is unreliable.

### Feature-level testing

For every implementation prompt:

- Add meaningful tests for the new functionality.
- Reuse existing fixtures and authentication helpers.
- Run newly created or modified test files and existing tests directly affected by the changes.
- Cover successful operations, important validation failures, authorization failures, and critical edge cases.
- Avoid redundant tests covering identical behavior.
- Do not weaken or delete existing meaningful tests.

### Full regression schedule

Run targeted verification for Prompts 24–26, integration verification at Prompt 27, Postman validation at Prompt 28, essential coverage gaps at Prompt 29, OpenAPI contract validation at Prompt 30, and complete SQLite and isolated MariaDB regression at Prompt 31. Prompt 21 remains the latest completed full-regression checkpoint.

For other prompts, use targeted testing unless the changes justify broader regression verification.

### Mandatory exceptions

Run relevant security and database integration tests immediately when modifying:

- Authentication or authorization.
- Administrative permissions.
- Credential invalidation or session security.
- Account restrictions.
- Private-content authorization.
- Financial or subscription integrity.
- Shared moderation services.
- Database constraints.

Run MariaDB-specific tests whenever new behavior depends on database locks, transactions, concurrency, SQL compatibility, or database-specific constraints. Do not defer critical security verification merely to save tokens.

### Efficient test execution

- Prefer focused PHPUnit or Laravel test filters.
- Avoid verbose output unless debugging a failure.
- Capture lengthy output into temporary local logs when appropriate; inspect failure details only when needed.
- Do not repeatedly rerun unchanged passing tests.
- After fixing a failure, rerun the affected tests first.
- Report actual tests executed.
- Never describe targeted testing as a complete regression suite or claim unexecuted tests passed.

## 6. Database safety

- D01 demo generation uses `demo:generate` only with uncached `APP_ENV=demo`, explicit `taqaddomi_demo` confirmation and a dedicated demo DB account. Never reset an existing demo database or reuse development credentials. Keep `.env.demo` private; use the documented trusted Super Admin bootstrap and never enqueue historical broadcasts. See `docs/demo/01-realistic-demo-data.md`.

- MySQL/MariaDB remains the normal application database.
- Never perform destructive testing against development or production databases.
- Verify the effective testing database before executing destructive test setup.
- Use isolated databases and temporary data directories.
- When starting isolated MariaDB, use a dedicated port and track its exact process ID.
- Shut down only the isolated testing instance; never terminate all `mysqld` or `mariadbd` processes by name.
- Never stop the XAMPP development database service or delete the XAMPP `mysql/data` directory.
- Never modify real administrator credentials.
- Do not change the normal application `.env` database configuration for testing.

## 7. Documentation

For each feature:

- Create or update its relevant implementation guide.
- Update `implementation-progress.md` and the existing Postman collection.
- Document new migrations and deployment requirements.
- Preserve unresolved limitations.

Document new behavior and changes only. Reference existing shared documentation instead of duplicating it. Keep documentation concise but sufficient for frontend integration.

## 8. Git workflow

Starting with U07, automatically create a local Git commit after each successfully completed milestone. No additional user approval is required for these local commits.

1. Before implementation, verify the current branch and working-tree status, including staged and untracked changes. Inspect the remote and recent commits.
2. Fetch the remote.
3. Verify the expected previous checkpoint.
4. Create or safely reuse the requested feature branch.
5. Implement the milestone and update its documentation and `implementation-progress.md`.
6. Run the required tests before committing. If any mandatory acceptance test fails or cannot be run, report the blocker and leave the milestone without a completion commit.
7. Review the diff and stage only changes that belong to the milestone, including its documentation and progress updates. Keep unrelated changes, credentials, environment files, and temporary artifacts out of the commit. Stage individual hunks when a file contains mixed changes.
8. Review the staged diff and verify formatting and whitespace. If unrelated staged changes cannot be kept out while preserving the user's index, report the blocker before committing.
9. Create the local commit using a descriptive Conventional Commit message that names the work completed.
10. Report the commit hash, message, and verification results. Push or merge only with explicit authorization. If a push is authorized and completed, verify the remote commit hash.

Do not automatically merge, force push, discard unrelated changes, or commit secrets. Do not push unresolved critical security failures.

## 9. Completion report

Keep the final implementation report concise. Include only:

- Implementation status, endpoints, and major features implemented.
- Important security or business decisions.
- Migrations and deployment requirements.
- Tests actually executed, passed, failed, and skipped.
- Whether full regression was executed or deferred.
- Known limitations and documentation updates.
- Git branch, milestone commit hash and message, and verified push result if applicable.
- If the milestone could not be committed, list the affected files and explain the blocker.
- Readiness for the next prompt.

Avoid long file-by-file explanations unless necessary.

## 10. Execution rules

- Do not automatically proceed to the next implementation prompt.
- Avoid unrelated refactoring.
- Do not silently ignore failed tests; report blockers accurately.
- Prioritize correctness and security over satisfying endpoint counts.
- Task-specific requirements may require additional verification beyond this default strategy.

## 11. Code structure and readability

- For User Platform work, follow [USER-DESIGN.md](USER-DESIGN.md) and [U00 reference architecture](docs/frontend/user/00-reference-design-and-architecture.md); preserve the reference identity and keep user routes, sessions, layouts and scoped styles separate from Admin.

- Before deleting apparently unused code, check framework discovery, route/lazy imports, providers, policies, events, jobs, factories and generator configuration. Defer non-critical cleanup when usage cannot be established safely.

- Keep reusable formatting independent of feature modules; retain decimal money strings and their API precision rather than converting them to floating-point numbers.

- Prefer explicit control flow, descriptive domain names and focused functions over compact expressions.
- Keep frontend feature state local; put reusable transport hooks in the administrative API folder and visual components in shared components. Do not add generic frameworks for one caller.
- Keep controllers focused on HTTP concerns. Preserve transactional workflows, locks, policies, idempotency and privacy projections even when they add complexity.
- Introduce interfaces or patterns only for a demonstrated need; do not add repository layers over Eloquent by default.
- Preserve behavior when moving code; use existing affected tests and explain non-obvious security decisions rather than obvious syntax.
- Follow [code structure and conventions](docs/architecture/code-structure-and-conventions.md) for future Admin and User Platform work.

## User MVC migration

- Maintain [the migration inventory](docs/migration/react-to-blade-inventory.md) and [migration progress](docs/migration/react-to-blade-progress.md) as the source of truth for migrated pages and remaining work.
- Preserve [USER-DESIGN.md](USER-DESIGN.md) and the existing React visual references. Keep approved layouts and behavior; do not redesign pages.
- Use conventional Laravel MVC for user-facing pages. Reuse existing business logic, services, models, validation, middleware, and authorization. Preserve existing API contracts.
- Build Guest, User, and Creator pages with Laravel Blade, reusable Blade Components, and native forms. Use Alpine.js or vanilla JavaScript when interaction requires it.
- Avoid unnecessary dependencies. Keep Admin and Super Admin React functionality unchanged during the User MVC migration.
- Run targeted tests for changed behavior. Reuse recorded passing results for unaffected tests unless section 5 requires a rerun.
- Do not automatically start the next migration milestone.
- Follow Section 8 for automatic local milestone commits starting with U07. Push or merge only with explicit authorization.
- At completion, briefly list changed files, verification results, unresolved issues, and the local commit hash and message if created.

## User theme consistency (U02)

All new User Platform components must support light, dark and system themes from their first implementation. Use the semantic --user-* variables in frontend/src/features/user/user-theme.css, with --color-* compatibility aliases for reference components. Keep selectors within User roots; never alter Admin styling. Preserve reference geometry, typography, spacing, radii, tactile depth and primary green #58CC02. Exact reference fidelity allows necessary accessibility and theme-consistency corrections: do not copy known defects. Cover hover, focus, active, selected, disabled, empty, loading and error states, with non-color state cues. Verify actual rendered contrast (AA text 4.5:1; large text and relevant indicators 3:1) and both themes in desktop/mobile and Arabic RTL. Document any retained contrast exceptions explicitly. See docs/frontend/user/02.1-theme-consistency.md.

## Commit attribution and history safety

Preserve the configured human author and committer. Do not add Claude, Codex,
ChatGPT, Copilot or other AI author/co-author trailers or generated-by bylines.
Retain legitimate human contributors and required third-party copyright/license
notices. Enable the repository-local guard with `git config --local core.hooksPath
.githooks`; see [.githooks/README.md](.githooks/README.md). Do not alter global Git
identity. Published-history rewriting or force-pushing requires explicit owner
approval, verified backups, a complete commit mapping and synchronized handling
of all affected branches/PRs. Never merge outdated pre-cleanup history back into
cleaned branches.
