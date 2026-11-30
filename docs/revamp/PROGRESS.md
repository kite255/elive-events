# Revamp progress
2026-11-26: revamp branch created by user from staging 86185e6; clean working tree and remote tracking confirmed by user terminal output. Fresh user-run suite: 704 passed, 4 skipped, 2814 assertions, 43.39s. Repository inventory complete at baseline; selected navigation and branding inspected. Full source audit remains pending.
## Open items
- Compare origin/main and baseline staging in both directions; connector compare endpoint rejected. Obtain local git rev-list and diff.
- Identify skipped tests and reasons, run required PostgreSQL/concurrency coverage in isolated test environment.
- Audit scanner page access and controller/service event authorization; broad page guards observed, exploitability not established.
- Review fee-write authorization, admission persistence transaction boundaries, paid registration validation and organization selection.
- Verify payment/webhook reconciliation, worker/scheduler health and backups/restores in staging; no live verification yet.
- Complete detailed feature-level audit, architecture, design-system, security, testing and deployment documents.
## Safety
Documentation-only initial phase. No business logic, migrations, deployments or production changes authorized by this phase.

## 2026-11-27 — Integration security checkpoint
- Working branch: `integration/revamp-baseline`; user confirmed a clean checkout at 8106fee before the latest resource hardening.
- User-run SQLite suite: 813 passed, 4 skipped, 3477 assertions, 43.60s. PostgreSQL payout concurrency: 1 passed, 4 assertions. Three PostgreSQL merchandise concurrency tests remain unverified. These are separate runs, not a single 817-test successful run.
- Security changes cover event/organization access, gate role restrictions, finance authorization, ticket upgrades and access recovery, campaign authorization and duplicate prevention, uncertain provider-send handling, template asset isolation, rendering limits, canvas validation and explicit unsaved layout recovery.
- Local asset audit: 2 pages, 2 legacy background references, no missing or foreign paths, no unreferenced candidates, no invalid image headers or sizes; one Regular ticket page remains invalid because its elements are outside the canvas. Recovery must be reviewed and saved explicitly. No asset deletion authorized.
- Latest resource hardening: gate staff excluded from both ticket template resource queries and navigation, including accounts also marked super administrator (b8e5e16, 922c26a). Regression test added at 8f485f0; execution pending.
- Existing active membership and event assignment checks verified in User model and event ticket template policy. This is targeted inspection, not a complete authorization audit.

### Remaining release gates
- Run the new resource access test and full regression; confirm all three merchandise PostgreSQL concurrency tests against the isolated database.
- Finish background-job, payment, public endpoint and cross-organization authorization review; verify worker/scheduler and production-like PostgreSQL/Redis behavior in staging.
- Browser-test designer recovery and resolve the invalid local Regular template; audit staging template assets separately.
- Record staging acceptance results and rollback/backup readiness before any production deployment.
- Phase 3 remains open. No staging or production deployment performed as part of this checkpoint.

## 2026-11-27 — Registration fulfillment and local PostgreSQL checkpoint
- Original EVENT_WORKSPACE.md restored byte-for-byte in 9191116.
- Registration fulfillment now checks event organization and approval (2761141), serializes attempts by attendee using a 300-second cache lock and reuses an existing badge (85d00c2). Local security tests passed; shared-cache multi-worker and lock expiry behavior remain unverified. This is not a durable database claim.
- Read-only completed-unfulfilled audit added (97fdb28); explicit single-registration recovery with historical provider evidence, conflict checks and independent operator verification added (0f7ee06). No automatic retries or live provider verification by recovery command.
- User confirmed 30 local PostgreSQL migrations applied, no pending migrations reported, three background containers restarted, and default 15-minute audit returned zero matching completed unfulfilled payments. Worker execution and backup restoration not yet verified.
- User-run suite at 644da31: 832 passed, 4 skipped, 3561 assertions, 46.08s; targeted recovery tests 4 passed, 14 assertions. New confirmed recovery execution/replay test at 3ecff17 remains unexecuted.
- Main/staging divergence was inspected locally: at earlier c4ffffd checkpoint main-only 201 and integration-only 460 commits; staging-only 0 and integration-only 160. Recheck before release; do not merge blindly.
- Remaining gates: isolated PostgreSQL merchandise concurrency tests, shared Redis locking, durable recovery and dispatch gaps, worker/scheduler and backup restore validation, designer browser checks and staging acceptance. Original Phase 3 design foundation remains pending; no production or staging deployment performed here.

### 2026-11-30 — Badge Designer empty-canvas correction

- Corrected empty-canvas detection when Badge Type or logo is visible.
- Preserved existing designer layout and rendering architecture.
- Targeted badge tests: 32 passed, 1 skipped, 541 assertions.
- Full regression suite: 970 passed, 7 skipped, 4585 assertions.
- Frontend build completed successfully.
- Creato Display runtime font availability requires verification.
- Pending: visual rendering parity, QR scanning and physical print validation.

### 2026-11-30 — Badge Designer recovery and cloud validation
- Recovery branch `recovery/badge-designer-local` contains the compact designer, Livewire/Alpine synchronization, numeric positioning, typography, sample name fitting, QR controls and Element Library/Logo Properties changes. Recovery commit 514627bf974845d192eb68d98699327f2a4697a2; draft PR #216 targets `feature/platform-ui-redesign`.
- GitHub Actions Platform validation #118 (46458912459) passed for the recovery commit: full Laravel suite 970 passed, 7 skipped, 4585 assertions; PostgreSQL targeted suite 15 passed, 39 assertions; PostgreSQL concurrency suite 2 passed, 15 assertions. PHP syntax, Vite build and Blade compilation passed. These are separate test runs; skipped tests remain open.
- User-reported local frontend state tests: 12 passed before the latest library changes. CI commit a205a750cbcc637db1d7cbb4b168dd5c8513d9f9 adds the explicit Node frontend regression step. Run #119 started; final results not yet verified at this checkpoint.
- No new migrations or changes to badge generation service in the recovery diff. Browser verification of selection, field synchronization, dragging, artwork, logo, QR resizing, saved templates, new-template defaults, light/dark modes and actual rendered/printed output remains required. Do not treat isolated JavaScript tests as browser integration coverage.
- Phase 3 remains open. Custom Text and Participant Photo are approved follow-up scope, not implemented. Do not merge PR #216 until latest CI and browser acceptance are reviewed. No staging or production deployment performed.

### 2026-11-30 — Browser acceptance infrastructure (separate test branch)
- Recovery PR #216 head fdc652ff passed Platform validation #120: 12 Node tests, 970 Laravel tests (7 skipped, 4585 assertions), 15 PostgreSQL targeted tests (39 assertions), 2 PostgreSQL concurrency tests (15 assertions); build and Blade compilation passed.
- Separate `test/badge-designer-browser` branch adds a synthetic CI-only fixture and Playwright smoke script for actual login, element selection, text coordinates and size, QR resize, drag, save and reload. No application routes, migrations or production data are modified. Browser execution not yet verified; artwork, logo, theme/mobile, QR decoding and print parity remain outside initial smoke coverage.
- Browser workflow uses loopback HTTP, temporary SQLite database and ephemeral credentials. Preserve PR #216 until acceptance; no deployment or merge authorized by this checkpoint.

### 2026-11-30 — Live Badge Preview workspace refinement
- User approved preview-only refinement. Commit 7d9cee17 increases the responsive stage height, fits against its measured content area rather than viewport position, moves sample-name controls below the canvas, and adds native fullscreen controls when supported. Existing sticky desktop layout, manual zoom, aspect ratio, theme styles, artwork and rendering remain unchanged.
- Change is on `test/badge-designer-browser` for local review and browser acceptance; no merge or deployment. Earlier Playwright jobs failed before acceptance; latest preview code requires frontend regression, Laravel regression/build and browser validation. Physical print parity remains pending.
