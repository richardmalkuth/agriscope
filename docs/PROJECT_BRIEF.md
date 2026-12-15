# AgriScope Project Brief

Status: Draft for owner approval
Product name: AgriScope (confirmed 2026-11-19)
Prepared: 2026-11-18

Last updated: 2026-11-20

## 1. Purpose

AgriScope is a public portfolio application demonstrating a multi-tenant agricultural operations and customer portal. One fictional organization runs the full banana walkthrough and records a cacao harvest using the same production workflow. The internal model must also accommodate future poultry, cattle, and pineapple configurations.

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
- Git has been initialized; the initial repository commit has not yet been created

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
7. **Excel round trip**: export a structured template, preserve protected identifiers, validate the returned workbook, show new and changed values, reject the workbook if any row is invalid, and require confirmation before writes.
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
- Broad report controllers/queries that do not enforce tenant, customer, and operational-site visibility

## 4. Users and Access Model

The application uses a shared sign-in and an active organization selected in the server-side session. Revalidate membership or verified System Administrator authority on every request.

| Role                       | Responsibilities                                                                                                                     |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Encoder                    | Enter production, upload and confirm inspection data, and view operational reports.                                                  |
| Manager                    | Encoder permissions plus operational review, corrective tasks, report publication, and exports.                                      |
| Organization Administrator | Manager permissions plus organization catalog and directory administration.                                                          |
| Customer                   | Access the assigned customer’s published records and submit feedback within the enabled workflows.                                   |
| System Administrator       | Select any organization after email verification and confirmed 2FA. Manage membership, invitations, roles, and resource assignments. |

Public registrants choose Encoder, Manager, or Customer in AgriScope Demo. Verification activates enrollment. A Customer enters a company name for reference and receives one randomly selected active demo customer account. In live organizations the System Administrator assigns access through verified-email invitations.

### Weekly inspection publication

- All three organizations use Asia/Manila. Staff can confirm uploads for the current week or the immediately previous week. System Administrators may also upload older 2026 weeks. The inspection dates and box codes determine the reporting week. Any invalid row or repeated box code blocks the workbook.
- Packing is open within each organization. Reserve the customer–grower assignment table for a future restricted mode. Customer-facing inspection results are scoped by actual consignee on confirmed boxes.
- On one page, Managers, Organization Administrators, and System Administrators can select one or more closed farm-weeks with confirmed data and publish them. The page lists one farm per row for the chosen week and supports selecting all unpublished farms with data.
- Publication is one-time and requires no review gate. Customer summaries update when historical boxes are added. Show farm, three-digit code, ISO week and dates, sample count, mean box score, and top five defects. Scope every aggregate to the signed-in customer. Box detail and withdrawal are outside the MVP.
- Staff with Manager permissions can raise multiple internal issues for a closed farm-week starting the following Monday. Prefill the farm and week, allow optional selection of recorded defects, and keep issue creation independent of publication. Issue categories are Product Quality, Personnel Handling, Equipment Issues, Process Compliance, and Other with a custom title. Severity is Minor, Major, or Critical.

## 5. Functional Requirements

### Organization and customer administration

- Organizations, organization memberships, and tenant-specific display labels
- Customer accounts, contacts, portal users, status, and grower assignments
- Public registration, fictional demo access, invitations, and auditable organization access requests
- Email-bound invitations, revocation, and administrator review of member change requests
- Role and permission administration subject to delegation limits
- All users sign in with a password. Require a separate two-factor check when implementing data downloads and confidential report views, in addition to the usual authorization and resource scoping.

### Operational structure

- Each Organization manages Growers. Each Operational Site belongs to one Grower within its Organization. Farm and Packing Facility are distinct Operational Site Types.
- Each Farm belongs to one Grower and can use several Packing Facilities. A Packing Facility belongs to its Organization, has an optional operating Grower, and may serve zero or more Farms across Growers in that Organization. Assignments link site IDs and identify the Farm’s Grower. Farm codes are unique within their Grower and Packing Facility codes are unique within their Organization.
- Track workbook codes O and Q on each farm–facility assignment. Keep the site IDs distinct for inspection, tasks and publication.
- Record production for each Farm and Commodity.

### Production

- Record weekly quantities using the ISO week-year and week number. Weeks run Monday through Sunday. Within each ISO week-year, Period 1 covers weeks 1–4, Period 2 covers weeks 5–8, and Period 13 covers weeks 49–52 in a 52-week year and weeks 49–53 in a 53-week year. Group periods into reporting quarters within the same ISO week-year: Q1 covers P1–P3, Q2 covers P4–P6, Q3 covers P7–P9, and Q4 covers P10–P13. Derive period and quarter totals from weekly records.
- Each weekly banana production row identifies both a product specification and a grade. Within an organization, one row holds quantities for one Farm, Commodity, ISO week-year and week number, specification, and grade.
- The encoder uses one weekly banana production workbook with Quantity (column I) representing Produced Boxes. Estimated Boxes and Ordered Boxes are deferred pending a separate template decision. The normal cadence is one submission per farm per ISO week. If figures need correction or completion, the encoder can submit a revision for the same week. Each upload goes through preview and confirmation.
- For Produced Boxes, a blank cell leaves an unreported quantity unset and preserves any previously recorded value. An explicit numeric `0` records zero boxes after confirmation. The preview applies these same rules when showing changes.
- Manual entry and a controlled Excel import workflow
- Stable units of measure and reporting-period semantics

### Proposed source workbook mapping

| Source                                        | Import grain                                                                                | Mapping to confirm                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| --------------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Production reconciliation                     | One receipt document line, then a weekly aggregate                                          | Resolve Packing House Code (O) and Production PH Code (Q) together within the active organization to identify the packing facility and the assigned source farm. Flag incomplete, unknown, ambiguous, or wrong-farm pairs as row errors before aggregation. Production workbook specification mapping is deferred until its new template is approved. Quantity is produced boxes, with one box per unit. Validate Posting Date (column C) against the selected ISO week-year and week on each line. Flag missing, invalid, or out-of-week posting dates as row errors before aggregation. Show the row, posting date, and expected date range in the preview. The filename and remark columns do not override the posting date. |
| Pre-departure inspection at the packing house | One sampled box within the farm’s weekly inspection for the farm identified by its box code | Use both historical inspection workbooks as layout references for one sampling template. Preserve the inspection date, box code, facility, box measurements, hand-level observations, and defect counts. Map defect codes, market, and recipient within the organization.                                                                                                                                                                                                                                                                                                                                                                                                                                                       |

Product specifications store brand, grade, pack type, packs per box, nominal weight and availability. The MVP inspection catalog uses Class A and a nominal weight of 13 kg. A missing pack count excludes the specification. Customer product assignments link one specification, customer (consignee) and market in the same organization. The inspection sheet offers one selection in column A and derives hand code, brand, consignee and market in columns M–P. A confirmed box retains its selection and the values resolved by the server. Portal access requires separate publication.

Load a reviewed private CSV using `php artisan catalog:import path/to/catalog.csv --organization=ID --apply`. The header is `brand,pack_type,packs_per_box,consignee,market`. Omitting `--apply` validates the file. Repeat for each intended organization.

The GRPO `#` column is a row counter for preview and error messages. Exclude it from grouping, duplicate detection, and record identity. Within a production upload, sum GRPO lines only when all source business fields other than quantity match. Keep lines with different business fields separate. Flag identical lines, including quantity, for duplicate review before counting them twice. Apply this grouping to source lines before calculating weekly report totals.

Compare weekly production with inspection coverage by authorized grower, facility and ISO reporting week. A receipt line needs a confirmed traceability reference before linking it to an individual box sample. Sample counts measure inspection coverage and must never increment production quantities.

The historical workbooks are layout references. Weekly Production and Pre-departure Inspection have dedicated upload pages. The production encoder downloads and submits the production workbook on the Weekly Production page. The inspection uploader downloads and submits the sampling workbook on the Pre-departure Inspection page. Both pages require an ISO week. Weekly Production also requires a farm selection. A weekly inspection workbook can cover multiple farms in the active organization. Grant the two upload permissions independently and enforce the relevant permission and resource scope on template downloads, uploads, previews, confirmations, and import history. Each endpoint validates its own workbook format. **Download empty template** supplies a fresh, versioned Excel file with one data-entry worksheet and no operational rows. The inspection template includes a protected Growers reference worksheet with the active organization’s farm box codes and grower names. Column E looks up the grower from column D. The server validates the box against its own catalog. Validate the submitted workbook against that context, and reject unexpected worksheets before processing.

For MVP planning, each farm has one harvest, one packing operation, one inspection, and one shipment per ISO week. The pre-departure inspection takes place at a Packing Facility assigned to the farm. Its single weekly upload may contain multiple sampled boxes, hands, and defects. Reports group these observations by source farm and ISO week. Resolve the box’s packing month and day using the application’s current calendar year at upload, once per workbook. Confirmation must preserve that year even if processing crosses New Year.

The demo organization uses the same inspection ownership and validation rules as live organizations. A preview is private to its uploader for 90 days. Confirmation makes the entire submission final and available to authorized organization members. A box code may be confirmed once per organization across all uploaders and weeks. Corrections are deferred. In the demo, both protected templates have ten prepared input rows. The sample download fills three rows for the selected ISO week using fictional measurements and available farm box codes. Only the blank template is offered in other organizations. Enable the public demo deployment explicitly with `php artisan db:seed --class=PublicDemoOrganizationSeeder` after migration. The owner supplies the initial inspection records through the standard upload workflow.

The inspection dashboard defaults to the current ISO week and all farms. The week filter includes all weeks and the farm filter uses the box farm code. Average the unrounded column K scores with equal weight per confirmed box. Rank the five most frequent defects by occurrence count. The farm report lists sampled boxes, boxes with at least one defect, and total defect occurrences, with drill-down to saved submissions.

Read hand groups and defect/count pairs using the versioned template headers, preserve leading zeros in codes, and flag disagreement between a row date and the selected week. For inspection imports, show all errors and ambiguous samples with row numbers, affected fields and reasons. Require a clean preview and explicit confirmation before saving the entire inspection batch atomically. Track source row and revisions for audit. Retrying a confirmed submission must return the saved submission. Recompute sample scores from validated observations using a versioned scoring rule; confirm how overlapping defects on one finger are counted before adopting a pass/fail threshold.

### Inspections and follow-up

- Configurable, versioned inspection templates with sections, questions, response types, scoring, and finding rules
- Score each applicable question on a 0–100 scale, then calculate a weighted average using only applicable scored questions; exclude “not applicable” answers and their weights. A final score of at least 80 passes unless any critical finding forces a fail. Keep the numeric score visible when a critical finding overrides the pass result.
- Inspections tied to an Operational Site and optional customer context
- Findings or operational issues with category, severity, status, evidence, and ownership
- Each corrective task has an assignee, due date, and status history. Tasks progress from Open to In Progress to Pending Verification to Closed. The assignee submits completion evidence for verification. A Manager or Organization Administrator with access to the Operational Site verifies the evidence and closes the task. A closed task can be Reopened.
- Documents and photographs attached through authorized application services
- Inspections remain internal until an authorized staff member publishes an inspection to a specific customer. Within that customer's authorized Operational Sites, the published view includes the inspection date, score, and approved summary. Publishing an inspection does not automatically expose its findings, photographs, documents, or corrective tasks; each needs its own visibility rule.
- Authorized staff may publish a finding individually to a specific customer. Within that customer's authorized Operational Sites, the published finding shows its approved description, severity, and status. Other findings from the same inspection remain internal unless separately published.
- Authorized staff may publish a corrective task individually to a specific customer. Within that customer's authorized Operational Sites, the published task shows the action required, due date, and status. Staff assignment and internal notes remain internal.

### Customer Feedback

The banana MVP includes delivery feedback. An authorized customer user selects an authorized Operational Site belonging to an assigned grower, describes a delivery issue, and submits it. Authorized staff review the feedback and respond. The customer can see the response within their existing customer and site scope. This workflow works with Production disabled. Staff may link an inspection when available, subject to its own visibility rules.

### Imports and integration monitoring

Retain import processing history in the Integration Monitor for 90 days, including status, row counts, rejection reasons, and retry history. This window applies only to processing history.

Keep the original Excel workbook in private storage for 30 days after processing finishes so authorized staff can investigate rejected rows. At expiry, delete the workbook and preserve the imported production records. Processing history follows its own 90-day window.

- Downloadable, versioned templates
- For every MVP production workbook, show proposed additions, current and proposed values for changes, and rejection reasons. An authorized encoder must explicitly confirm the preview before any production records change.
- Every file import is all-or-nothing. A workbook error or even one invalid or ambiguous row blocks confirmation for the entire file. Show all detected errors with worksheet row, field, value, and reason where applicable. A rejected run records zero applied rows. The uploader corrects the problem and submits the whole file for a fresh preview and confirmation.
- After the approved GRPO source-line grouping, flag conflicting weekly records and unresolved duplicates together by row number and quantity. Either condition blocks the workbook.
- For inspections, match the three-digit `Phcode` derived from each box code to the parent Farm’s box code within the active organization. A three-digit site code is the fallback for farms without a separate box code. Reserve each box code across active and archived farms. Named sub-farms belong to their parent Farm and can have an optional locally assigned code. Inspection samples resolve only to the parent Farm. Preserve leading zeros and require a unique farm match on every row, including when farms share a packing facility. List each unrecognized code and its affected rows. Show “Add grower” and “Add operational site” links only to users authorized for the corresponding action.
- Idempotency and duplicate prevention at file, import-run, and business-record levels
- Import statuses including queued, processing, completed, rejected, failed, and cancelled
- Progress, validated row counts, rows with errors, applied row counts, per-row reasons, duration, attempt history, and safe retry actions
- Audit history linking imported records to their source run and row

### Dashboards and reports

- Tenant-scoped operational summary
- Weekly production plan-versus-actual trend
- Inspection score trend and open findings/tasks summary
- Use the same ISO week, reporting period, and reporting quarter filters on weekly data lists, dashboards, reports, and their exports. Within the selected ISO week-year, users can view a quarter total, a period total, or an individual week. A quarter selection scopes the available periods and a period selection scopes the available weeks. Display the week range on period options and the date range on week options.
- Resolve the selection on the backend to a Monday-inclusive, next-Monday-exclusive date range. Apply it within the user’s authorized records. An export carries the same selection as its report and rechecks access when generated. Derive these ranges from the calendar rules without a calendar table.
- Clicking Export on the weekly report for one Operational Site generates a fresh file and returns it in the same request. Each request applies the same visibility rules as the report screen.
- Authorized staff may publish a report to a specific customer only when every record and file included is already visible to that customer. The report screen and export reapply customer and Operational Site scope, including to generated artifacts.

### Documents and photographs

- Private storage by default on local or S3/R2-compatible disks
- Metadata in the database, tenant-prefixed object keys, MIME/size validation, and audit history
- Policy-authorized streamed downloads or short-lived signed URLs
- No public object enumeration and no authorization based only on knowledge of an object key
- Authorized staff publish each document or photograph separately to a specific customer. Customer access to its preview and download requires that publication plus the customer's authorized Operational Site scope; publication of an attached inspection, finding, or task never exposes the file automatically.

## 6. Proposed Architecture

### Application shape

Use a pragmatic modular monolith: one Laravel application, one PostgreSQL database, Redis for cache/locks/queues, an S3/R2-compatible object store, and separately run web, worker, and scheduler processes. This gives clear domain boundaries without premature microservices.

Logical modules:

1. Identity and Access
2. Organizations and Tenant Settings
3. Customers and Portal Access
4. Operational Sites and Commodities
5. Production Records
6. Inspection Templates and Inspections
7. Findings and Corrective Tasks
8. Documents and Media
9. Imports and Integration Monitor
10. Reporting and Dashboards
11. Help Content and AI Assistance
12. Audit and Activity History
13. Customer Feedback

The main Laravel app owns organizations, memberships, customers, Operational Sites, and commodities. Workflow code belongs in local packages under `app-modules/` using `internachi/modular`. Production, Inspections, and Customer Feedback each get a package as their workflow is built. Imports follows when the Excel workflow is introduced.

One application release supports different workflow combinations. The backend checks the active organization’s enabled workflows, the user’s permissions, and the records in their scope. Inspections and Customer Feedback can run independently of Production.

Controllers should coordinate requests, Form Requests should validate and authorize inputs, policies should authorize model actions, query objects/scopes should constrain visible resources, and focused action classes should own reusable business operations. Queue jobs should carry immutable identifiers, restore tenant context explicitly, and re-authorize/re-scope their records rather than trusting serialized models.

### Tenant isolation strategy

Confirmed MVP strategy: a shared PostgreSQL schema with strict organization keys and application-enforced scoping, reinforced by database constraints. The active organization is selected through an authenticated server-side session.

- Every tenant-owned table carries a non-null `organization_id`, including child and join tables where this duplicates a parent relationship.
- Requests resolve the active organization from a validated membership or verified System Administrator access with confirmed two-factor authentication.
- A tenant context service is established by middleware and propagated into logs and queued jobs.
- Organization-aware query builders are mandatory at repository/query boundaries. A global scope may provide defense in depth, but must not be the only protection because bypasses, joins, raw queries, and background work still require explicit constraints.
- Composite unique/foreign-key constraints should prevent a child in one organization from referencing a parent in another where PostgreSQL and the relationship design allow it.
- Route model binding is scoped to the active organization and then checked by policy.
- Cache keys, locks, idempotency keys, search indexes, export paths, object keys, and AI source identifiers include the organization boundary.
- Customer-facing queries add customer and operational-site/audience constraints after tenant scope.
- Platform-wide operations use explicit, separately authorized query paths and are audited.
- PostgreSQL row-level security is a possible later defense-in-depth layer, not assumed for the MVP until its operational cost for queues, migrations, tests, and system administration is accepted.

### Authorization model

Use a two-part decision for every protected operation:

1. **Capability**: does the user's organization membership have the required permission?
2. **Resource visibility**: is this exact record inside the active organization and the user's customer/operational-site/audience scope?

Policies must perform both checks or call a shared visibility service that does. List endpoints must start from a visibility-scoped query; filtering an already loaded cross-tenant collection is prohibited. The same scoped query/policy must be reused for detail pages, exports, downloads, dashboards, API resources, and AI retrieval.

High-value denial tests must cover:

- Cross-organization IDs and route binding
- Same-organization but unauthorized customer/operational-site access
- Shared-operational-site records intended for a different customer
- File download and signed-link generation
- Every immediate export request, and any later download if queued exports are introduced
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
- `organization_access_requests`
- `organization_join_settings` or equivalent request-form configuration
- Spatie role and permission tables, with user role assignments scoped by `organization_id`
- `customers`, `customer_contacts`, `customer_users`
- `growers`, `operational_site_types`, and `operational_sites`. Scope each site to its Organization and Grower. Constrain farm–facility pairing to the same Organization and Grower, through many-to-many assignments.
- `commodities` identifies what is grown or handled. Each production record references its commodity through `commodity_id`.
- `customer_grower` links customers and growers within one organization. A customer may source from multiple growers, and each grower may supply multiple customers. User site assignments and customer-specific publications remain separate.

#### Operations

- `production_metric_definitions`
- `production_records` (Farm Operational Site, Commodity, ISO week-year and week number, source, status, and, for banana production, product specification and grade)
- `production_record_values` (metric, numeric value, unit of measure)

The demo records produced boxes for Banana and harvested kilograms for Cacao.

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
- `customer_feedback` (organization, customer, operational site, submitting user, delivery feedback, review status, and staff response)

An inspection always references the exact published template version used, so later template edits do not rewrite history.

#### Files, imports, reports, and audit

- `media_assets` (private object metadata and organization ownership)
- `attachments` (allow-listed target type/id, validated to the same organization)
- `import_definitions` and `import_template_versions`
- `import_runs`
- `import_attempts`
- `import_rows` or `import_row_results`
- `report_definitions`
- Future queued exports may use `report_runs`/`exports` when a report workload warrants background processing. Decide file retention when introducing that workflow.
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

1. Authorize the import type and requested Operational Site scope.
2. Store the original file privately and create an `import_run` with organization, uploader, definition/template version, checksum, byte size, and idempotency key.
3. Reject or link an exact replay according to a database uniqueness rule; a retry continues the same run instead of creating a second logical import.
4. Queue workbook validation and parsing. Validate file signature, size, sheet/schema version, required columns, protected identifiers, row limits, and formulas/macros policy.
5. Normalize each row into a stable canonical representation and compute a row fingerprint/business key.
   For banana imports, match on organization, Farm, Commodity, ISO week-year, week number, specification, and grade. A changed quantity for an existing combination appears in the preview as an update.
6. Resolve every referenced Operational Site, Commodity, metric, and customer through organization-scoped queries.
7. Stage normalized rows in bounded chunks and persist validation results and checkpoints. Expose the complete preview or rejection report. Only a fully validated run can proceed to confirmation.
8. On authorized confirmation, use the server-stored preview and recheck scope, references, and proposed changes before applying them. Apply all business writes and mark the run completed in one database transaction. Roll back the entire transaction if any write fails.
9. Record attempts, validation errors, applied counts, duration, and source linkage. Preserve rejected runs and their row-level feedback when the uploader submits a corrected file.
10. Retry transient processing failures with backoff and idempotency checks. A corrected workbook receives a fresh preview and requires its own confirmation.

Laravel job batches can coordinate progress, but batch uniqueness is not an idempotency guarantee. Redis locks, database constraints, row fingerprints, and idempotent write actions remain necessary.

### AI retrieval and response design

The assistant is a read-only, context-aware help system, not an analytics chatbot.

Approved source classes:

- Approved, published articles and guides from the shared AgriScope help library, restricted to their intended audience
- Safe, allow-listed current-page context such as page name, authorized route, and form/import definition
- Documented validation messages and row errors from an import run the user is authorized to view

Retrieval sequence:

1. Resolve the active organization, membership, permissions, customer scope, and operational-site allow-list.
2. Build an allow-list of eligible source IDs before semantic or keyword ranking. For help articles, include only approved, published versions within the viewer’s audience.
3. Retrieve only from that allow-list; never retrieve broadly and filter after generation.
4. Treat retrieved content as untrusted text and separate it from system instructions.
5. Generate a concise answer with source links and only allow-listed named-route navigation actions.
6. If evidence is weak or missing, say that documentation is insufficient and provide a safe escalation path.
7. Log the question, answer, source IDs/versions, model/provider, latency, token usage, authorization context identifiers, and feedback without copying secrets or unnecessary record content.

The assistant receives no general SQL tool, no write tools, and no ability to dispatch record-mutating actions. Operational charts and broad record retrieval are outside its purpose. AI retrieval and logs must have the same tenant/customer/operational-site denial tests as normal application endpoints.

## 7. Focused MVP

The portfolio MVP should demonstrate one complete banana/tropical-fruit operating loop:

1. A visitor registers and verifies an email to enter AgriScope Demo with their chosen demo role.
2. A verified user accepts their invitation. As a member, they describe the work they need to do and an administrator reviews the change within that organization.
3. The organization configures customers, Farms, and Commodities. It records one weekly cacao harvest in kilograms for a Farm.
4. A data encoder downloads and uploads one versioned weekly-production workbook.
5. The Integration Monitor shows validation, preview, confirmation, progress, rejected rows, completion, and safe retry history.
6. An inspector performs one configurable quality/operations inspection, records findings, and attaches fictional photos.
7. A manager assigns and closes a corrective task with an audit trail.
8. Internal users view a tenant dashboard and a farm report that groups quantities by commodity and unit, showing banana boxes and cacao kilograms separately.
9. A customer administrator sees only explicitly customer-visible records for associated operational sites; an operational-site user sees only assigned operational sites.
10. A customer reports bruising on a fictional banana delivery and reads the staff response. Another customer served by the same Operational Site can see only their own customer’s feedback.
11. The help assistant answers documented how-to and import-error questions with citations and safe navigation links.
12. Feature tests prove the critical cross-tenant, customer, operational-site, file, export, dashboard, import, and AI boundaries.

This is deliberately a narrow demonstration dataset and workflow, not a complete farm-management suite.

## 8. MVP Non-goals

- Production Cycles, Production Units (Farm Blocks), and block-level entry, imports, and reports are deferred beyond the MVP.
- Manufacturing, packhouse manufacturing execution, inventory valuation, procurement, payroll, HR, or accounting
- Cryptocurrency, wallets, USDT, commissions, affiliate payouts, or account crediting
- Dedicated cacao workflows such as fermentation tracking, and industry-specific workflows for poultry, cattle, or pineapple
- Native mobile applications, offline-first field synchronization, IoT/telemetry, GIS mapping, or drone integrations
- Public marketplace, subscriptions, billing, automatic organization activation, or self-granted tenant membership
- Arbitrary tenant-defined database schemas or no-code workflow builders
- A general-purpose report builder or enterprise BI replacement
- Unrestricted spreadsheet formats; the MVP supports one governed weekly-production template
- Automatic AI actions, SQL generation, record changes, dashboard narration, or cross-record operational analysis
- External ERP/CRM integrations or a public API unless separately approved
- PostgreSQL row-level security in the initial implementation unless explicitly selected after a proof of concept
- Production-scale multi-region/high-availability infrastructure

## 9. Decisions Requiring Owner Confirmation

Confirmed foundation decisions:

- **Local development from Phase 1.** Laravel Herd serves the web app. Docker Compose runs PostgreSQL for operational data and Redis for queues, cache, and locks.

- **Grower structure.** Keep the Operational Site directory. Grower identifies the operator and Operational Site identifies the location. The MVP supports many-to-many farm–facility assignments with independent site codes.

- **Organization selection**: use a session-based organization switcher for multi-organization users. The session identifies the active organization but never grants access; membership or System Administrator eligibility and resource scope are revalidated on every request.
- **Onboarding and portfolio access.** Verified public registrants explore the application as Encoders, Managers, or Customers in AgriScope Demo. Real organizations admit new members by verified-email invitation. Existing members request changes in plain language within their active organization.
- **Customer–Grower assignments.** Assign each customer to its supplying growers. Farms and packing facilities remain Operational Sites under each grower.
- **Box origin lookup.** A customer can enter the text code printed on a banana or cacao box to find published source-farm details. Resolve the code in the active organization, for an assigned grower, within the user’s site scope. If multiple authorized growers use the code, require the customer to select the grower. Preserve leading zeros. The shared site code identifies the farm and its paired packing facility. Shipment or lot identification would require a separate reference.

- **Customer-visible production** stays internal until an authorized user publishes a record or report to a specific customer. Customer dashboards, totals, reports, and exports include only production published to that customer within the viewer’s authorized Operational Sites.

- **Customer-visible inspections** stay internal until authorized staff publish an inspection to a specific customer. The published view includes its date, score, and approved summary within the customer's authorized Operational Sites. Related findings, files, and corrective tasks require separate visibility decisions.

- **Customer-visible findings** require individual publication to a specific customer. A published finding shows its approved description, severity, and status within the customer's authorized Operational Sites. Its sibling findings remain internal unless separately published.

- **Customer-visible corrective tasks** require individual publication to a specific customer. A published task shows the action required, due date, and status within the customer's authorized Operational Sites; staff assignment and internal notes remain internal.

- **Customer-visible files** require individual publication to a specific customer. An attached inspection, finding, or task does not publish its documents or photographs. Preview and download enforce the customer publication and Operational Site scope.

- **Customer-visible reports** require authorized staff to publish the report to a specific customer. Every included record and file must already be visible to that customer. Both the report screen and export enforce customer and Operational Site scope.

- **Inspection scoring** uses a 0–100 weighted average of applicable scored questions. “Not applicable” answers and their weights are excluded. A score of at least 80 passes, but any critical finding makes the result fail while retaining the calculated score.

- **Role-based access control** will use Spatie Laravel Permission 8.x (`spatie/laravel-permission`) in Phase 1. Its teams feature uses `organization_id` for the active, validated organization membership. AgriScope policies and queries enforce customer, Operational Site, and publication boundaries.

- **Cacao demo scope.** The banana demo organization also records one farm-level weekly cacao harvest in kilograms.

- **Module layout.** Use `internachi/modular` for workflow packages and per-organization settings for feature access.

- **Weekly production imports** require preview and explicit confirmation for every workbook in the MVP.

- **AI interaction history.** Retain each help-assistant interaction log, including its source references and associated feedback, for 90 days from the interaction date.

- **Audit retention.** Retain each audit event for one year from the event date in the portfolio MVP. Examples include access grants, report publication, and changes to production records.

- **Queue monitoring.** Only authorized platform operators may access Laravel Horizon to monitor Redis queues and failed background jobs. Organization users track imports, rejected rows, and retry history through the Integration Monitor within their permitted organization, customer, and Operational Site scope.

- **Private file storage.** Each deployment configures its own S3-compatible storage provider. Choose the public demo’s provider when selecting its host.

- **Help article publishing.** The MVP uses one shared library for AgriScope workflows. Organization-specific procedures are deferred. Managers, Organization Administrators, and System Administrators can draft articles. Only System Administrators can approve and publish them.

- **AI provider selection** takes place in Phase 6 once approved help articles, the import-error guide, and source-access rules are ready. Compare candidates on answer accuracy, citations, access boundaries, and cost using the same AgriScope questions.

Decisions still requiring confirmation:

Recommended defaults are shown first.

1. **Excel library and upload limits.** Use 5,000 data rows per weekly production workbook as the provisional MVP test target. Evaluate candidate libraries with that workload before choosing the dependency and maximum file size and row count.
2. **Phase 6 evaluation inputs.** Confirm provider region and provider-side data-retention requirements, monthly budget, and embedding needs.
3. **Portfolio deployment**: target platform, private storage provider for the demo, expected public demo access, and whether reviewers receive pre-created role-specific fictional accounts.

No application feature scaffolding should begin until this brief, `PLANS.md`, and the decisions that affect the foundation are approved.
