# AgriScope Delivery Plan

The public banana MVP is deployed. Phases 1–5 describe delivered workflows and follow-up checks. The backlog covers future expansion.

## Delivery Principles

- Build a small number of complete vertical slices rather than many disconnected screens.
- Treat tenant/customer/operational-site isolation as a schema, query, policy, storage, queue, cache, export, and AI concern from the first migration.
- Use fictional data only.
- Keep the application a modular monolith until evidence supports another deployment boundary.
- Add dependencies only after owner approval and installed-version/documentation review.
- Every phase ends with automated checks and a demonstrable user outcome.

## Release checks

Run the test suite, PostgreSQL confirmation race and isolated browser smoke test before release. Verify the demo configuration and review scheduled activity after deployment. Use only fictional data for public walkthroughs.

## Phase 1 — Platform Foundation and Security Harness

Objective: establish the runtime and prove isolation before domain breadth.

Planned work:

- Serve the local web app with Laravel Herd. Configure Docker Compose services for PostgreSQL and Redis, and connect the app to both.
- Make the private S3-compatible storage provider configurable per deployment. Configure queue workers and the scheduler. Use Laravel Horizon for Redis queue monitoring and restrict access to authorized platform operators.
- Preserve and harden Fortify registration, email verification, password recovery, and two-factor authentication.
- Set up `internachi/modular` for local workflow packages, include module tests in CI, and add backend checks for each organization’s enabled workflows.
- Provide verified registration into AgriScope Demo as an Encoder, Manager, or Customer, invitations, and auditable organization access requests.
- Restrict first-time live organization membership to System Administrator invitations addressed to verified recipients. Members describe needed access changes inside their active organization.
- Add organizations, memberships, tenant settings, and audit history. Retain audit events for one year from the event date. Configure Spatie Laravel Permission 8.x with teams enabled and `organization_id` as the team key before running the package migrations.
- Establish active-organization resolution, tenant context propagation, scoped route binding, policy conventions, cache/object-key conventions, and explicit system administration permissions.
- Add fictional organization/user factories and a role/access matrix.
- Add baseline denial tests for HTTP, policies, jobs, caches, downloads, and system administration.
- Configure CI checks for Pest, Larastan, Pint, frontend checks, and dependency audits.

Exit criteria:

- Two fictional organizations can coexist.
- Internal and customer memberships resolve only authorized organizations.
- Verify that a user who can edit production in Organization A receives a denial for that action immediately after switching to their viewer membership in Organization B.
- Cross-tenant model, route, job, cache, and file probes fail in tests.
- The security conventions are documented in code/tests rather than relying only on developer memory.

## Phase 2 — Customers and Operational Structure

Objective: create the smallest useful agricultural hierarchy and customer portal boundary.

Planned work:

- Customers, contacts, customer portal memberships, and invitation workflow.
- Extend the Operational Site directory with grower ownership and text codes. Classify each site as a Farm or Packing Facility.
- Support shared packing facilities and multiple facilities per farm. Test independent text codes, exact workbook lookups, and grower and organization boundaries.
- Reserve Customer–Grower assignments for a later restricted mode. Keep individual customer users’ Operational Site restrictions. Defer Production Units (Farm Blocks) and Production Cycles beyond the MVP.
- Policy-scoped list/detail/create/update/archive workflows.
- Keep the demo focused on banana boxes.

Exit criteria:

- An organization administrator can manage the hierarchy.
- Customers see only their own authorized records.

## Phase 3 — Production and imports

Actual production uses additive farm receipts and estimates use a sparse farm-by-product matrix. Confirm valid workbooks atomically. Reject duplicate receipts for a farm and preserve current-week correction history. Exercise simultaneous confirmations on PostgreSQL and verify year boundaries, rejected retries and daily limits.

## Phase 4 — Inspections and follow-up

Validate the complete pre-departure workbook, including duplicate box codes, catalog selections and farm codes. Review the weekly inspection score and defect counts, raise operational issues and track corrective tasks. In the public demo, close and publish eligible farm-weeks after the late week. Verify that customers see only their own published summaries.

## Phase 5 — Reporting and demonstration

Keep weekly dashboard trends, farm reports, CSV downloads and customer views scoped to authorized records. Provide role guidance and monitor the demo automation. Generate estimates on Friday, add actuals and inspection samples on weekdays and complete missing production at Monday closure. Use the demo backfill command for historical examples.

## Phase 6 — Context-aware Help Assistant (post-MVP)

The MVP uses the published help library. Assistant responses and explanations of inspection workbook rejections are scheduled after the MVP release.

Objective: answer how-to questions safely from approved evidence.

Planned work:

- Allow Organization Administrators, and System Administrators to draft versioned articles for one shared AgriScope help library. Reserve approval and publication for System Administrators. Record the audience for each publication.
- Chunking/indexing pipeline with organization-aware source identifiers.
- Safe current-page context contract and documented import-error source adapter.
- Once approved articles, the import-error guide, and source permissions are ready, compare providers using the same fictional import rejection. Check explanation accuracy, citations, behavior for a user without access, and cost per answer before selecting a provider.
- Retrieval authorization before ranking, citation construction, insufficient-evidence response, and allow-listed named-route navigation links.
- Provider abstraction, latency/token accounting, interaction/source logs, feedback, and rate limits. Retain each interaction log and its associated feedback for 90 days from the interaction date.
- Adversarial tests for prompt injection, unpublished sources, cross-tenant/customer/operational-site retrieval, forged page context, unauthorized import errors, and unsafe links.

Exit criteria:

- The confirmed example questions are answerable with citations when documentation exists. A draft revision stays out of retrieval and citations until a System Administrator approves and publishes it.
- The assistant clearly declines unsupported questions.
- It has no SQL or write capability.
- Retrieval and logs pass the same boundary matrix as the main application.

## Phase 7 — Portfolio Hardening and Release

Objective: make the demonstration credible, maintainable, and safe to publish.

Planned work:

- Accessibility, responsive behavior, performance budgets, error/empty states, and final visual consistency.
- Queue/scheduler supervision, import alerts, log context, backup/restore rehearsal, and object lifecycle rules.
- Security review of authorization, upload handling, signed URLs, secrets, rate limits, dependency advisories, and demo account controls.
- Production-like fictional dataset and role-based walkthrough.
- Deployment configuration for the approved platform; no destructive database rebuilds on deploy.
- Final test suite, static analysis, frontend checks, build, and smoke tests.

Exit criteria:

- A reviewer can complete the end-to-end MVP workflow using fictional accounts.
- Operational failures are visible and recoverable.
- No real legacy data, names, branding, or credentials appear in the repository or deployment.
- Release checklist and rollback path are verified.

## Deferred Backlog

- Cacao, configurable inspection templates, approval flows, PDF exports and larger queued workbook imports.

- Customer portal Box Code Lookup for published source-farm details. Cover assigned growers, authorized sites, shared growers, repeated codes, leading zeros, unpublished details, and cross-organization lookups.
- Context-aware Help Assistant, including explanations of inspection workbook rejections. See Phase 6.
- Production Cycles, Production Units (Farm Blocks), and block-level entry, imports, and reports.
- Polish and reintroduce manual Weekly Production Entry.
- Additional commodity/industry configuration packs
- Offline/mobile field capture
- GIS, IoT, weather, or sensor integrations
- External APIs and ERP/CRM integrations
- Queued exports for workloads such as a detailed year-end report across multiple Operational Sites. Decide the download window when the first such workload is introduced.
- Custom report builder and advanced analytics
- PostgreSQL row-level security proof of concept
- Organization-specific help articles and multilingual help content
- More import definitions and automated scheduled integrations

## Cross-phase Test Matrix

Each protected resource should be exercised as applicable against:

1. unauthenticated user;
2. unverified user;
3. authenticated user without permission;
4. correct permission in the wrong organization;
5. correct organization but wrong customer;
6. correct customer but unassigned operational site;
7. read-only role attempting mutation;
8. authorized internal user;
9. authorized customer administrator;
10. explicitly authorized system administrator.

The matrix applies to normal pages, route binding, API endpoints, aggregate queries, imports, jobs, cached results, exports, file downloads, signed URLs, help retrieval, and AI logs/sources.

## Principal Risks and Mitigations

- **Scope expansion**: hold the MVP to one production import, one inspection workflow, one delivery feedback workflow, and one farm report.
- **Tenant leaks through indirect paths**: require organization keys, scoped queries, policies, database constraints, and denial tests across non-HTTP paths.
- **Customer access ambiguity**: resolve publication semantics before schema work.
- **Import duplication/partial writes**: combine run and row idempotency, database uniqueness, transactions, checkpoints, and retry history.
- **Agricultural scope** stays focused on the banana walkthrough.
- **AI retrieval leakage or hallucination**: pre-filter sources, require citations, provide an insufficiency response, remove mutation/SQL tools, and retain auditable source logs.
- **Legacy contamination**: use the legacy repository only for workflow understanding and review all demo fixtures for fictionalization.

Implementation must stop at this planning gate until the owner approves proceeding.
