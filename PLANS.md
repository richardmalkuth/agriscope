# FarmScope Delivery Plan

Status: Draft; implementation is blocked pending owner approval of `docs/PROJECT_BRIEF.md` and the foundation decisions below.

## Delivery Principles

- Build a small number of complete vertical slices rather than many disconnected screens.
- Treat tenant/customer/site isolation as a schema, query, policy, storage, queue, cache, export, and AI concern from the first migration.
- Use fictional data only.
- Keep the application a modular monolith until evidence supports another deployment boundary.
- Add dependencies only after owner approval and installed-version/documentation review.
- Every phase ends with automated checks and a demonstrable user outcome.

## Approval Gate 0 — Confirm the Foundation

Before scaffolding features:

- Approve the project brief and MVP/non-goals.
- Confirm product naming approach.
- Confirm organization selection and invitation model.
- Confirm customer/site and customer-publication semantics.
- Select RBAC approach and physical module layout.
- Approve the Excel and queue-monitoring dependency evaluation.
- Confirm the initial inspection score/task workflows.
- Confirm infrastructure and AI provider constraints.

Deliverable: an approved decision record or owner responses incorporated into the project brief.

## Phase 1 — Platform Foundation and Security Harness

Objective: establish the runtime and prove isolation before domain breadth.

Planned work:

- Configure PostgreSQL, Redis, private S3/R2-compatible storage, Docker services if approved, queue workers, and scheduler.
- Preserve and harden Fortify email verification and two-factor authentication; switch to invitation-only onboarding if approved.
- Add organization, membership, role/permission, tenant settings, and audit foundations.
- Establish active-organization resolution, tenant context propagation, scoped route binding, policy conventions, cache/object-key conventions, and platform-admin escape hatches.
- Add fictional organization/user factories and a role/access matrix.
- Add baseline denial tests for HTTP, policies, jobs, caches, downloads, and platform administration.
- Configure CI checks for Pest, Larastan, Pint, frontend checks, and dependency audits.

Exit criteria:

- Two fictional organizations can coexist.
- Internal and customer memberships resolve only authorized organizations.
- Cross-tenant model, route, job, cache, and file probes fail in tests.
- The security conventions are documented in code/tests rather than relying only on developer memory.

## Phase 2 — Customers and Operational Structure

Objective: create the smallest useful agricultural hierarchy and customer portal boundary.

Planned work:

- Customers, contacts, customer portal memberships, and invitation workflow.
- Sites, production units, production cycles, status/history, and tenant display labels.
- Customer/site association and customer-site user allow-lists.
- Policy-scoped list/detail/create/update/archive workflows.
- Fictional banana/tropical-fruit demo factories and seed scenario.

Exit criteria:

- An organization administrator can manage the hierarchy.
- Customer administrators and site users see only their approved scope.
- Shared-site/customer-publication behavior matches the approved decision and has denial tests.

## Phase 3 — Weekly Production and Governed Excel Imports

Objective: deliver the first complete operational data slice.

Planned work:

- Production metric definitions, production records, values, units, and stable natural keys.
- Manual weekly entry for the three approved banana metrics.
- One versioned Excel template and export.
- Private upload, schema validation, protected context, row normalization, preview, confirmation, and queued chunk processing.
- `import_runs`, attempts, row results, checkpoints, checksums, idempotency keys, and source linkage.
- Integration Monitor with queued/processing/completed/partial/failed states, progress, reasons, duration, and retry history.
- Rejection workbook and authorized import artifact downloads.

Exit criteria:

- Re-uploading or retrying the same logical import does not duplicate production data.
- Invalid identifiers, changed protected context, cross-tenant references, malformed values, and duplicate business keys are rejected safely.
- An interrupted import resumes/retries from recorded state.
- Import monitor and artifacts cannot be accessed across organization/customer/site boundaries.

## Phase 4 — Configurable Inspections, Findings, and Tasks

Objective: demonstrate field-quality workflow from template to verified correction.

Planned work:

- Versioned templates, sections, items, response types, weights, thresholds, and publish lifecycle.
- Inspection execution for a farm/block/cycle with immutable template-version history.
- Finding creation, severity/status, responsible party, due dates, and customer visibility.
- Corrective task assignment, completion evidence, verification, reopening, and audit history.
- Private fictional photographs/documents with authorized upload/download.
- Notifications or queued reminders only where they add visible MVP value.

Exit criteria:

- A published template can be completed without later edits changing old inspections.
- Scoring and critical-finding rules match the approved design.
- Findings and tasks have a complete, attributable state history.
- Customer users see only explicitly visible inspection/task/file material.

## Phase 5 — Dashboards, Farm Report, and Customer Portal Polish

Objective: turn the operational slices into a coherent portfolio demonstration.

Planned work:

- Tenant dashboard with production plan-versus-actual, inspection trend, and open finding/task indicators.
- One site/farm report with authorized filters and asynchronous export.
- Customer-focused dashboard/report projection that excludes internal-only fields.
- Stable pagination/query objects, measured indexes, eager loading, and tenant-aware caching.
- Empty, loading, partial-data, and stale-export states.

Exit criteria:

- Aggregate totals reconcile with source records.
- Every filter and export applies identical policy/resource scope.
- Cross-tenant and cross-customer data does not affect counts, charts, caches, or exported files.
- Representative PostgreSQL query plans are reviewed for key dashboard/report queries.

## Phase 6 — Context-aware Help Assistant

Objective: answer how-to questions safely from approved evidence.

Planned work:

- Help article drafting, versioning, review, publication, and audience metadata.
- Chunking/indexing pipeline with organization-aware source identifiers.
- Safe current-page context contract and documented import-error source adapter.
- Retrieval authorization before ranking, citation construction, insufficient-evidence response, and allow-listed named-route navigation links.
- Provider abstraction, latency/token accounting, interaction/source logs, feedback, rate limits, and retention controls.
- Adversarial tests for prompt injection, unpublished sources, cross-tenant/customer/site retrieval, forged page context, unauthorized import errors, and unsafe links.

Exit criteria:

- The confirmed example questions are answerable with citations when documentation exists.
- The assistant clearly declines unsupported questions.
- It has no SQL or write capability.
- Retrieval and logs pass the same boundary matrix as the main application.

## Phase 7 — Portfolio Hardening and Release

Objective: make the demonstration credible, maintainable, and safe to publish.

Planned work:

- Accessibility, responsive behavior, performance budgets, error/empty states, and final visual consistency.
- Queue/scheduler supervision, import alerts, log context, backup/restore rehearsal, object lifecycle rules, and export cleanup schedules.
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

Only reconsider after the MVP is complete:

- Additional commodity/industry configuration packs
- Offline/mobile field capture
- GIS, IoT, weather, or sensor integrations
- External APIs and ERP/CRM integrations
- Custom report builder and advanced analytics
- PostgreSQL row-level security proof of concept
- Multi-language help and tenant content
- More import definitions and automated scheduled integrations

## Cross-phase Test Matrix

Each protected resource should be exercised as applicable against:

1. unauthenticated user;
2. unverified user;
3. authenticated user without permission;
4. correct permission in the wrong organization;
5. correct organization but wrong customer;
6. correct customer but unassigned site;
7. read-only role attempting mutation;
8. authorized internal user;
9. authorized customer administrator;
10. explicitly authorized platform administrator.

The matrix applies to normal pages, route binding, API endpoints, aggregate queries, imports, jobs, cached results, exports, file downloads, signed URLs, help retrieval, and AI logs/sources.

## Principal Risks and Mitigations

- **Scope expansion**: hold the MVP to one production import, one inspection workflow, and one farm report.
- **Tenant leaks through indirect paths**: require organization keys, scoped queries, policies, database constraints, and denial tests across non-HTTP paths.
- **Customer access ambiguity**: resolve publication semantics before schema work.
- **Import duplication/partial writes**: combine run and row idempotency, database uniqueness, transactions, checkpoints, and retry history.
- **Over-generic agricultural schema**: configure only demonstrated banana metrics and labels; defer other industries until real requirements exist.
- **AI retrieval leakage or hallucination**: pre-filter sources, require citations, provide an insufficiency response, remove mutation/SQL tools, and retain auditable source logs.
- **Legacy contamination**: use the legacy repository only for workflow understanding and review all demo fixtures for fictionalization.

Implementation must stop at this planning gate until the owner approves proceeding.
