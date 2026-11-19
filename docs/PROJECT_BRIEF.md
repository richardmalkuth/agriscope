# FarmScope Project Brief

Status: Draft for owner approval
Working name: FarmScope (final name not confirmed)
Prepared: 2026-11-18

## 1. Purpose

FarmScope is a public portfolio application demonstrating a credible multi-tenant agricultural operations and customer portal. The first demonstration will use fictional banana and tropical-fruit operations informed by the owner's professional background. The internal model must remain generic enough to support poultry, cattle, cacao, pineapple, and other agricultural configurations later, without pretending those industries are covered by the first release.

Manufacturing workflows are outside the product boundary.

## 2. Repository Baseline

The current repository is a lightly customized starter rather than an existing agricultural product:

- Laravel 13.43 on PHP 8.4 locally, with a Composer requirement of PHP 8.3 or later
- Inertia Laravel 3.7 and Inertia React 3 with TypeScript
- React 19, Tailwind CSS 4, Wayfinder, and Vite+
- Fortify authentication with registration, password reset, email verification, login throttling, and two-factor authentication
- Pest 5, Larastan, and Pint
- SQLite, database queues, database cache, and local private storage are the current development defaults
- PostgreSQL, Redis, and S3-compatible configuration stubs exist, but the requested production infrastructure and Docker setup are not yet implemented
- The database currently contains only framework/authentication, passkey, session, cache, and queue tables
- The directory is not currently a Git working tree, so change history and branch state are unavailable

No agricultural features have been implemented in this repository.

## 3. Legacy Reference Review

Resolved read-only reference: `../banana-portal-laravel-app`

Inspection was deliberately limited to application source, migrations, tests, imports/exports, and project notes. Environment files, database dumps, uploaded files, logs, credentials, and production data were not inspected or copied.

### Useful workflows and domain lessons

The following concepts are worth re-expressing in the new application:

1. **Agricultural master data**: growers, operational facilities, customers, markets, product specifications, brands, and defect catalogs.
2. **Agricultural reporting calendar**: weekly data grouped into named reporting periods, including a rolling last-four-weeks view.
3. **Production planning and actuals**: estimated, ordered, and produced quantities by week, operational location, and product specification.
4. **Customer allocation**: produced quantities allocated to customers/markets with validation that allocation does not exceed production.
5. **Quality inspection reporting**: inspections associated with a date/week, operational facility, customer, product specification, rating type, and overall score.
6. **Filtering and rollups**: overall and location-specific views, customer filters, weekly trends, averages, production totals, and customer/market distributions.
7. **Excel round trip**: export a structured template, preserve protected identifiers, validate the returned workbook, show new and changed values, reject invalid rows, and require confirmation before writes.
8. **Operational reference lists**: active/inactive status and stable codes for facilities, specifications, customers, and defect types.
9. **Tested business rules**: invalid template structure, changed protected cells, invalid periods, duplicate matches, over-allocation, and confirmation-before-import are meaningful regression cases.

These are domain observations, not code or schema to copy.

### Obsolete, unsafe, or confidential material that must not be copied

- Any SQL snapshots, workbook contents, uploads, seed datasets, names, codes, customer/market identities, employee/user details, or other real operational information
- Credentials, local demo passwords, environment settings, deployment tokens, URLs, or storage contents
- Proprietary branding, company-specific labels, confidential terminology, or presentation assets
- Single-tenant tables and globally unscoped queries
- Authentication-only route protection where resource policies and scoped queries are required
- Livewire/Blade implementation choices; this repository has already selected Inertia React
- Synchronous request-bound Excel parsing and importing for operational-size files
- Hidden workbook identifiers as the only integrity or authorization control
- Hard-coded years, weeks, facilities, product classes, pack types, or report periods
- Destructive presentation deployment practices such as rebuilding and reseeding the production database on each deploy
- Placeholder or synthetic calculations presented as real operational rankings
- Employee KPI/scorecard modules, which do not belong to the confirmed MVP
- Broad report controllers/queries that do not enforce tenant, customer, and site visibility

## 4. Users and Access Model

Confirmed role vocabulary:

- Platform Administrator
- Organization Administrator
- Operations Manager
- Site Manager
- Inspector
- Data Encoder
- Customer Administrator
- Customer Site User
- Customer Viewer

Roles grant permissions; they must not directly imply record visibility. Backend policies and resource scopes determine which organization, customer, site, production, inspection, finding, task, file, export, dashboard, report, and AI source a user may access.

Proposed access model:

- A user can belong to one or more organizations through an organization membership.
- A platform administrator is a separately controlled platform-level capability; normal organization queries do not silently become cross-tenant.
- Internal memberships receive organization-scoped roles and permissions.
- A customer-facing membership is linked to one or more customers inside the organization.
- A Customer Administrator can access approved customer-facing records for all sites associated with that customer.
- A Customer Site User receives an explicit site allow-list in addition to the customer constraint.
- A Customer Viewer receives read-only permissions and the same customer/site resource constraints.
- Customer visibility never means all internal records at a shared site are visible. Customer-facing records or publications need an explicit customer audience.

Public self-registration is not assumed for the MVP. Invitation-based onboarding is the recommended default.

## 5. Functional Requirements

### Organization and customer administration

- Organizations, organization memberships, and tenant-specific display labels
- Customer accounts, contacts, portal users, status, and site associations
- Role and permission administration subject to delegation limits
- Verified users and optional/required two-factor authentication policies

### Operational structure

- Sites representing farms, facilities, and other operational locations
- Production units within a site, such as a farm block
- Production cycles with dates, status, crop/commodity context, and optional variety
- Tenant-specific labels, such as Site = Farm and Production Unit = Farm Block

### Production

- Period-based production records associated with a production unit and optionally a production cycle
- Configured metrics suitable for the banana demonstration, initially including estimated, ordered, and produced quantity
- Manual entry and a controlled Excel import workflow
- Stable units of measure and reporting-period semantics

### Inspections and follow-up

- Configurable, versioned inspection templates with sections, questions, response types, scoring, and finding rules
- Inspections tied to a site/unit and optional production cycle/customer context
- Findings or operational issues with category, severity, status, evidence, and ownership
- Corrective tasks with assignee, due date, status, verification, and history
- Documents and photographs attached through authorized application services

### Imports and integration monitoring

- Downloadable, versioned templates
- Upload validation, preview, explicit confirmation where appropriate, queued processing, checkpoints, and retries
- Idempotency and duplicate prevention at file, import-run, and business-record levels
- Import statuses including queued, processing, completed, partially completed/rejected, failed, and cancelled
- Progress, accepted/rejected row counts, per-row reasons, duration, attempt history, and safe retry actions
- Audit history linking imported records to their source run and row

### Dashboards and reports

- Tenant-scoped operational summary
- Weekly production plan-versus-actual trend
- Inspection score trend and open findings/tasks summary
- Filters for period, customer, site, and production unit as authorized
- A focused report for one farm/site with export subject to the same resource policy as the screen

### Documents and photographs

- Private storage by default on local or S3/R2-compatible disks
- Metadata in the database, tenant-prefixed object keys, MIME/size validation, and audit history
- Policy-authorized streamed downloads or short-lived signed URLs
- No public object enumeration and no authorization based only on knowledge of an object key

## 6. Proposed Architecture

### Application shape

Use a pragmatic modular monolith: one Laravel application, one PostgreSQL database, Redis for cache/locks/queues, an S3/R2-compatible object store, and separately run web, worker, and scheduler processes. This gives clear domain boundaries without premature microservices.

Logical modules:

1. Identity and Access
2. Organizations and Tenant Settings
3. Customers and Portal Access
4. Sites, Production Units, and Cycles
5. Production Records
6. Inspection Templates and Inspections
7. Findings and Corrective Tasks
8. Documents and Media
9. Imports and Integration Monitor
10. Reporting and Dashboards
11. Help Content and AI Assistance
12. Audit and Activity History

The first implementation should use domain-oriented namespaces inside conventional Laravel folders. A new `app/Domain` or package-module structure should not be introduced without explicit approval.

Controllers should coordinate requests, Form Requests should validate and authorize inputs, policies should authorize model actions, query objects/scopes should constrain visible resources, and focused action classes should own reusable business operations. Queue jobs should carry immutable identifiers, restore tenant context explicitly, and re-authorize/re-scope their records rather than trusting serialized models.

### Tenant isolation strategy

Recommended MVP strategy: a shared PostgreSQL schema with strict organization keys and application-enforced scoping, reinforced by database constraints.

- Every tenant-owned table carries a non-null `organization_id`, including child and join tables where this duplicates a parent relationship.
- Requests resolve the active organization only from an authenticated membership, never directly from an untrusted organization identifier.
- A tenant context service is established by middleware and propagated into logs and queued jobs.
- Organization-aware query builders are mandatory at repository/query boundaries. A global scope may provide defense in depth, but must not be the only protection because bypasses, joins, raw queries, and background work still require explicit constraints.
- Composite unique/foreign-key constraints should prevent a child in one organization from referencing a parent in another where PostgreSQL and the relationship design allow it.
- Route model binding is scoped to the active organization and then checked by policy.
- Cache keys, locks, idempotency keys, search indexes, export paths, object keys, and AI source identifiers include the organization boundary.
- Customer-facing queries add customer and site/audience constraints after tenant scope.
- Platform-wide operations use explicit, separately authorized query paths and are audited.
- PostgreSQL row-level security is a possible later defense-in-depth layer, not assumed for the MVP until its operational cost for queues, migrations, tests, and platform administration is accepted.

### Authorization model

Use a two-part decision for every protected operation:

1. **Capability**: does the user's organization membership have the required permission?
2. **Resource visibility**: is this exact record inside the active organization and the user's customer/site/audience scope?

Policies must perform both checks or call a shared visibility service that does. List endpoints must start from a visibility-scoped query; filtering an already loaded cross-tenant collection is prohibited. The same scoped query/policy must be reused for detail pages, exports, downloads, dashboards, API resources, and AI retrieval.

High-value denial tests must cover:

- Cross-organization IDs and route binding
- Same-organization but unauthorized customer/site access
- Shared-site records intended for a different customer
- File download and signed-link generation
- Export creation and later export download
- Dashboard aggregates and report filters
- Import run/status/retry access
- Queued jobs supplied with mismatched organization/resource IDs
- Help sources, validation errors, and AI conversation/source logs
- Cache keys and generated artifacts that could otherwise collide across tenants

### Proposed database model

The names below are conceptual and may be refined before migrations.

#### Identity and tenancy

- `organizations`
- `organization_settings` (display labels, locale/timezone, feature settings)
- `users`
- `organization_memberships`
- `roles`, `permissions`, and membership role/permission pivots
- `customers`, `customer_contacts`, `customer_users`
- `sites`, `customer_site`
- `site_user_access` for customer-site restrictions

#### Operations

- `production_units`
- `production_cycles`
- `production_metric_definitions`
- `production_records` (unit/cycle/reporting period/source/status)
- `production_record_values` (metric, numeric value, unit of measure)

Metric definitions keep the record generic while the MVP seeds only the few banana production metrics it actually demonstrates.

#### Inspections and work management

- `inspection_templates`
- `inspection_template_versions` (published versions immutable)
- `inspection_template_sections`
- `inspection_template_items`
- `inspections`
- `inspection_responses`
- `findings`
- `corrective_tasks`
- `task_activity`

An inspection always references the exact published template version used, so later template edits do not rewrite history.

#### Files, imports, reports, and audit

- `media_assets` (private object metadata and organization ownership)
- `attachments` (allow-listed target type/id, validated to the same organization)
- `import_definitions` and `import_template_versions`
- `import_runs`
- `import_attempts`
- `import_rows` or `import_row_results`
- `report_definitions`
- `report_runs`/`exports` for asynchronous generated artifacts
- `audit_events`

#### Help and AI

- `help_articles`
- `help_article_versions` with approval/publish state and audience metadata
- `help_chunks` or equivalent retrieval units
- `assistant_interactions`
- `assistant_sources`
- `assistant_feedback`

All tenant-owned rows include `organization_id`. Global help content uses an explicit global scope marker rather than a null organization being treated as universally accessible by accident.

### Import pipeline

1. Authorize the import type and requested site/unit scope.
2. Store the original file privately and create an `import_run` with organization, uploader, definition/template version, checksum, byte size, and idempotency key.
3. Reject or link an exact replay according to a database uniqueness rule; a retry continues the same run instead of creating a second logical import.
4. Queue workbook validation and parsing. Validate file signature, size, sheet/schema version, required columns, protected identifiers, row limits, and formulas/macros policy.
5. Normalize each row into a stable canonical representation and compute a row fingerprint/business key.
6. Resolve every referenced site, unit, cycle, metric, and customer through organization-scoped queries.
7. Persist row-level results and expose a preview/rejection report. Do not trust client-returned preview data during confirmation.
8. On confirmation, queue bounded chunks. Each chunk uses database transactions and upserts guarded by natural-key/organization uniqueness constraints.
9. Record checkpoints, attempts, accepted/rejected counts, failure class, duration, and created/updated record identifiers.
10. Retry transient failures with backoff. Permanent validation failures remain rejected and are not retried blindly.
11. Mark the run complete only after all chunks reconcile. Generate a downloadable rejection workbook if needed.

Laravel job batches can coordinate progress, but batch uniqueness is not an idempotency guarantee. Redis locks, database constraints, row fingerprints, and idempotent write actions remain necessary.

### AI retrieval and response design

The assistant is a read-only, context-aware help system, not an analytics chatbot.

Approved source classes:

- Published global help articles and guides
- Published organization-specific help overrides
- Safe, allow-listed current-page context such as page name, authorized route, and form/import definition
- Documented validation messages and row errors from an import run the user is authorized to view

Retrieval sequence:

1. Resolve the active organization, membership, permissions, customer scope, and site allow-list.
2. Build an allow-list of eligible source IDs before semantic or keyword ranking.
3. Retrieve only from that allow-list; never retrieve broadly and filter after generation.
4. Treat retrieved content as untrusted text and separate it from system instructions.
5. Generate a concise answer with source links and only allow-listed named-route navigation actions.
6. If evidence is weak or missing, say that documentation is insufficient and provide a safe escalation path.
7. Log the question, answer, source IDs/versions, model/provider, latency, token usage, authorization context identifiers, and feedback without copying secrets or unnecessary record content.

The assistant receives no general SQL tool, no write tools, and no ability to dispatch record-mutating actions. Operational charts and broad record retrieval are outside its purpose. AI retrieval and logs must have the same tenant/customer/site denial tests as normal application endpoints.

## 7. Focused MVP

The portfolio MVP should demonstrate one complete banana/tropical-fruit operating loop:

1. An organization administrator invites internal and customer users and assigns constrained roles.
2. The organization configures customers, farms (sites), farm blocks (production units), and one production cycle.
3. A data encoder downloads and uploads one versioned weekly-production workbook.
4. The Integration Monitor shows validation, preview, confirmation, progress, rejected rows, completion, and safe retry history.
5. An inspector performs one configurable quality/operations inspection, records findings, and attaches fictional photos.
6. A manager assigns and closes a corrective task with an audit trail.
7. Internal users view a tenant dashboard and one farm report.
8. A customer administrator sees only explicitly customer-visible records for associated farms; a site user sees only assigned farms.
9. The help assistant answers documented how-to and import-error questions with citations and safe navigation links.
10. Feature tests prove the critical cross-tenant, customer, site, file, export, dashboard, import, and AI boundaries.

This is deliberately a narrow demonstration dataset and workflow, not a complete farm-management suite.

## 8. MVP Non-goals

- Manufacturing, packhouse manufacturing execution, inventory valuation, procurement, payroll, HR, or accounting
- Cryptocurrency, wallets, USDT, commissions, affiliate payouts, or account crediting
- Poultry, cattle, cacao, pineapple, or other industry-specific workflows beyond proving that display labels and configuration are extensible
- Native mobile applications, offline-first field synchronization, IoT/telemetry, GIS mapping, or drone integrations
- Public marketplace, public customer signup, subscriptions, billing, or complex organization provisioning
- Arbitrary tenant-defined database schemas or no-code workflow builders
- A general-purpose report builder or enterprise BI replacement
- Unrestricted spreadsheet formats; the MVP supports one governed weekly-production template
- Automatic AI actions, SQL generation, record changes, dashboard narration, or cross-record operational analysis
- External ERP/CRM integrations or a public API unless separately approved
- PostgreSQL row-level security in the initial implementation unless explicitly selected after a proof of concept
- Production-scale multi-region/high-availability infrastructure

## 9. Decisions Requiring Owner Confirmation

Recommended defaults are shown first.

1. **Product name**: keep FarmScope as a temporary working name, or choose the final public name now?
2. **Organization selection**: session-based organization switcher for multi-organization users (recommended) or organization subdomains?
3. **Onboarding**: invitation-only accounts (recommended) or retain public registration?
4. **Customer/site relationship**: allow many-to-many customer/site associations with explicit per-record customer publication (recommended), or require each site to belong to one customer?
5. **Customer-visible production**: should customers see only records/exports explicitly published to them (recommended), or all production at an associated site?
6. **RBAC implementation**: approve adding a maintained permissions package after version review (recommended), or build a small first-party permission schema?
7. **Module layout**: conventional Laravel folders with domain subfolders (recommended initially), or approve a new `app/Domain` structure?
8. **Excel library**: approve adding a streaming-capable Excel dependency after a short package evaluation; what is the expected maximum file size and row count?
9. **Import behavior**: require preview and confirmation for all writes (recommended for MVP), or permit pre-approved automatic imports?
10. **Inspection scoring**: confirm the initial scoring scale, weighting rules, pass threshold, and whether critical findings force failure.
11. **Corrective-task workflow**: confirm statuses and whether inspectors, managers, or both may verify closure.
12. **Customer portal scope**: confirm which production, inspection, finding, task, file, and report details are customer-visible by default.
13. **Infrastructure**: confirm local Docker is required from phase one and choose the initial S3/R2-compatible provider for deployment.
14. **Queues**: approve Redis queue monitoring/Horizon as an operational dependency, separate from the user-facing Integration Monitor.
15. **AI provider and embeddings**: choose provider, regional/data-retention requirements, monthly budget, and whether organization-specific help articles are included in the MVP.
16. **Help publishing**: who can draft, approve, and publish help content?
17. **Audit retention**: required retention period for audit, imports, AI interactions, and generated exports.
18. **Portfolio deployment**: target platform, expected public demo access, and whether reviewers receive pre-created role-specific fictional accounts.

No application feature scaffolding should begin until this brief, `PLANS.md`, and the decisions that affect the foundation are approved.
