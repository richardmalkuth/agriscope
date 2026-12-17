# AgriScope Delivery Plan

Status: Draft; implementation is blocked pending owner approval of `docs/PROJECT_BRIEF.md` and the foundation decisions below.

## Delivery Principles

- Build a small number of complete vertical slices rather than many disconnected screens.
- Treat tenant/customer/operational-site isolation as a schema, query, policy, storage, queue, cache, export, and AI concern from the first migration.
- Use fictional data only.
- Keep the application a modular monolith until evidence supports another deployment boundary.
- Add dependencies only after owner approval and installed-version/documentation review.
- Every phase ends with automated checks and a demonstrable user outcome.

## Approval Gate 0 — Confirm the Foundation

Before scaffolding features:

- Approve the project brief and MVP/non-goals.
- Approve the Excel dependency evaluation.
- Confirm deployment constraints. Choose the public demo’s storage provider when selecting its host.

Deliverable: an approved decision record or owner responses incorporated into the project brief.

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
- Manage many-to-many Customer–Grower assignments within each organization. Keep individual customer users’ Operational Site restrictions. Defer Production Units (Farm Blocks) and Production Cycles beyond the MVP.
- Policy-scoped list/detail/create/update/archive workflows.
- Give the fictional banana demo organization a Farm that reports cacao harvests in kilograms.

Exit criteria:

- An organization administrator can manage the hierarchy.
- Customer administrators and operational-site users see only their approved scope.

## Phase 3 — Weekly Production and Governed Excel Imports

Objective: deliver the first complete operational data slice.

Planned work:

- Support week, period, and quarter filters within an ISO week-year. Aggregate weeks 1–52 into 13 consecutive four-week periods. Test the week 4/5 period boundary, the W12/13, W24/25, and W36/37 quarter boundaries, and ISO weeks that cross calendar years. Verify that a valid week 53 contributes once to Period 13 and Q4 of its ISO week-year and that the following week starts Period 1 and Q1 of the next ISO week-year.
- Production metric definitions, production records, values, units, and stable natural keys.
- Support Excel import for produced boxes per Farm, Commodity, ISO week-year and week number, specification, and grade. Keep manual weekly production entry out of MVP navigation.
- Use the same production entry workflow to record one weekly cacao harvest in kilograms.
- Provide a dedicated Weekly Production upload page with its own permission. The single-sheet workbook covers the selected ISO week in the active organization. List eligible farms in column A starting at row 2. List enabled banana product specifications, including grade, across row 1 starting at column B. Each intersecting cell contains the weekly Produced Boxes total for that farm and product. Ordered Boxes are deferred.
- Add a separate Estimated Boxes workbook with the same farm and product layout. Staff can import targets for the current or any future ISO week in Asia/Manila. System Administrators can use any valid week. A target locks once its matching actual is confirmed. A reupload replaces the supplied quantities. Blank cells preserve saved quantities.
- Offer only a fully protected sample workbook with random fictional quantities in AgriScope Demo. Other organizations can download a blank workbook with editable quantity cells. Bind each workbook to its organization, reporting week, and catalog identifiers. Apply the same validation and confirmation rules to sample and blank workbooks.
- Apply the inspection upload window in Asia/Manila at preview and confirmation. Authorized users can submit for the current or immediately previous week. System Administrators can also backfill older 2026 reporting weeks. Reject future reporting weeks.
- Private upload, schema validation, protected context, row normalization, preview, confirmation, queued validation in chunks, and a single transaction for the confirmed workbook.
- `import_runs`, attempts, row results, checkpoints, checksums, idempotency keys, and source linkage.
- Give authorized organization users an Integration Monitor scoped to their permitted imports, with queued/processing/completed/rejected/failed states, progress, reasons, duration, and retry history. Retain processing history, including row counts, for 90 days.
- Restrict access to original Excel uploads to authorized staff. Schedule deletion of each private workbook 30 days after processing finishes, preserving imported production records and the 90-day processing history.
- Rejection workbook and authorized import artifact downloads.

Exit criteria:

- Re-uploading or retrying the same logical import does not duplicate production data.
- Verify the same authorized records contribute to a weekly data list, dashboard, report, and export for the same filter as each workflow is introduced. For 2026 Q4, include W37–W53. Narrow to Period 13 and include W49–W53. Narrow to W53 and include December 28 through January 3. Exclude January 4 from all three selections.
- Given a weekly farm record with 400 boxes, a workbook proposing 440 shows both values and any rejected rows with their reasons. Uploading, previewing, or cancelling leaves the record at 400. Confirming the valid change lets the worker update it to 440.
- Invalid identifiers, changed protected context, cross-tenant references, malformed values, and duplicate business keys are rejected safely.
- Start with 420 produced boxes recorded. In a workbook with a repeated farm row or product column, verify the preview flags both cells for the same farm and product whether the quantities match or conflict. Verify the server rejects confirmation, the existing record stays at 420, and no other cell is applied.
- Preview 100 new weekly rows with two unknown grades. Verify the monitor reports both errors and zero applied rows. Correct the grades and submit the full workbook again. Confirm the clean preview and verify exactly 100 records, including after a worker retry.
- For one Farm, Banana commodity, and ISO reporting week, import three rows: specification X/grade A, X/B, and Y/A. Verify all three contribute once to the weekly total in boxes. A repeated X/A row in the workbook is flagged as a duplicate. A later confirmed correction to X/A updates only that row.
- Check blank and zero handling for Produced Boxes. A blank on first import stays unset. After recording 40 boxes, a blank on re-upload preserves 40. Entering `0` previews a change from 40 to 0 and records zero only after confirmation.
- Simulate a failure during the final write. Verify that all changes roll back and a retry applies the workbook exactly once.
- Exercise preview, confirmation, and queued processing with fictional weekly workbooks at a realistic farm and product count. Record the number of farm rows, product columns, populated quantity cells, workbook size, peak worker memory, and elapsed time to inform upload limits.
- Import monitor and artifacts cannot be accessed across organization/customer/operational-site boundaries.

## Phase 4 — Configurable Inspections, Findings, and Tasks

Objective: demonstrate field-quality workflow from template to verified correction.

Planned work:

- Allow uploads and confirmations for the current or previous week in Asia/Manila, with System Administrator access to older 2026 weeks. Derive the reporting week from the workbook dates and box codes. Test the Monday rollover and year boundaries.
- Deliver single and bulk farm-week publication on one weekly list. Show customer-only live summaries by recorded consignee. Keep packing open within the organization and defer restricted customer–grower rules.
- Link internal issues to a closed farm-week with an optional defect and allow publication independently of issue creation.
- Upload an inspection workbook with samples from multiple farms and one unknown farm code. Verify zero samples are saved, the preview identifies the code and affected rows, and catalog creation links follow the uploader’s permissions. A code found only in another organization produces the same unknown-code error.
- Provide a dedicated Pre-departure Inspection upload page with its own permission and v2 sampling template with one inspection worksheet and a Growers lookup worksheet. Test with separate production and inspection uploaders: each can complete their assigned workflow, and direct requests to the other workflow are denied. Verify that each upload rejects the other workflow’s template. Use both historical inspection layouts as references for the same pre-departure inspection at the paired Packing Facility. Test fresh empty template downloads, extra-sheet rejection, repeated box codes, unknown or ambiguous farm codes, mismatched weeks, and all-or-nothing confirmation. Test that retries and corrections preserve one weekly inspection with multiple sample rows. Reconcile weekly sample coverage alongside the production import while keeping receipt and inspection quantities separate.
- Versioned templates, sections, items, response types, weights, thresholds, and publish lifecycle.
- Calculate a 0–100 weighted average from applicable scored questions, excluding “not applicable” answers and their weights. Pass at 80 or above unless any critical finding forces a fail; retain the numeric score.
- Inspection execution at an Operational Site with immutable template-version history.
- Allow authorized staff to publish an inspection's date, score, and approved summary to a specific customer within its authorized Operational Sites.
- Finding creation, severity/status, responsible party, due dates, and customer visibility.
- Allow authorized staff to publish an individual finding's approved description, severity, and status to a specific customer within its authorized Operational Sites.
- Track corrective tasks through Open, In Progress, Pending Verification, and Closed, with a Reopened path. Record each transition in the audit history.
- Allow authorized staff to publish a corrective task's required action, due date, and status individually to a specific customer within its authorized Operational Sites; keep staff assignment and internal notes private.
- Private fictional photographs/documents with authorized upload/download.
- Allow authorized staff to publish each document or photograph separately to a specific customer; check customer and Operational Site scope for previews and downloads.
- Customer Feedback for a banana delivery, from customer submission to staff review and a customer-visible response.
- Notifications or queued reminders only where they add visible MVP value.

Exit criteria:

- A published template can be completed without later edits changing old inspections.
- Scoring and critical-finding rules match the approved design.
- An inspection with a score of 80 and no critical finding passes; the same score with a critical finding fails. A “not applicable” answer does not dilute the weighted average.
- The assignee submits completion evidence for Pending Verification. A Manager, Organization Administrator, or System Administrator within scope can verify and close the task. Reopening preserves the prior closure and evidence in the task history.
- Customer users see only explicitly visible inspection/task/file material.
- A published inspection does not reveal unpublished findings, files, or corrective tasks; customer-scoped requests for those records are denied.
- Publishing one finding does not reveal other findings from the same inspection.
- A published corrective task does not expose staff assignment or internal notes.
- Publishing an inspection, finding, or task does not expose its attached files; an unpublished file cannot be previewed or downloaded by a customer.
- With Production disabled, an authorized user can complete an inspection and an authorized customer can submit delivery feedback. A direct production-entry request is denied even for a user with production-entry permission. Only users within the approved customer and Operational Site scope can read the feedback and response.

## Phase 5 — Dashboards, Farm Report, and Customer Portal Polish

Objective: turn the operational slices into a coherent portfolio demonstration.

Planned work:

- Tenant dashboard with production plan-versus-actual, inspection trend, and open finding/task indicators.
- Generate the weekly report for one Operational Site on demand and return it as an immediate download using the authorized filters.
- Customer-focused dashboard/report projection that excludes internal-only fields.
- Allow authorized staff to publish a report to a specific customer only when every included record and file is already visible to that customer; enforce customer and Operational Site scope on the report screen and generated export.
- Stable pagination/query objects, measured indexes, eager loading, and tenant-aware caching.
- Empty, loading, and partial-data states for the report.

Exit criteria:

- Aggregate totals reconcile with source records.
- For the two-commodity demo farm, verify that the report shows separate totals for banana boxes and cacao kilograms. Each total must reconcile with its own source records.
- At a shared Operational Site producing 1,000 boxes, publishing 400 boxes to one customer yields 400 on that customer’s dashboard and export. Test the same views with a second customer and an internal-only balance.
- Every filter and export applies identical policy/resource scope.
- Cross-tenant and cross-customer data does not affect counts, charts, caches, or exported files.
- Representative PostgreSQL query plans are reviewed for key dashboard/report queries.

## Phase 6 — Context-aware Help Assistant (post-MVP)

The MVP uses the published help library. Assistant responses and explanations of inspection workbook rejections are scheduled after the MVP release.

Objective: answer how-to questions safely from approved evidence.

Planned work:

- Allow Managers, Organization Administrators, and System Administrators to draft versioned articles for one shared AgriScope help library. Reserve approval and publication for System Administrators. Record the audience for each publication.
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

Only reconsider after the MVP is complete:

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
- **Agricultural scope** stays focused on the banana walkthrough and one cacao harvest using the shared production workflow.
- **AI retrieval leakage or hallucination**: pre-filter sources, require citations, provide an insufficiency response, remove mutation/SQL tools, and retain auditable source logs.
- **Legacy contamination**: use the legacy repository only for workflow understanding and review all demo fixtures for fictionalization.

Implementation must stop at this planning gate until the owner approves proceeding.
