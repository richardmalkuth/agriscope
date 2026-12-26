# AgriScope Project Brief

The banana demo is live. This brief distinguishes the current release from proposed extensions. Updated 26 December 2026.

## 1. Purpose

AgriScope is a public portfolio application demonstrating a multi-tenant agricultural operations and customer portal. One fictional organization runs the full banana walkthrough. The internal model must also accommodate future poultry, cattle, and pineapple configurations.

Manufacturing workflows are outside the product boundary.

## 2. Repository Baseline

AgriScope runs on Laravel 13, PHP 8.4, PostgreSQL and Redis-compatible cache infrastructure. The React 19 interface uses Inertia 3, TypeScript, Tailwind CSS 4 and Wayfinder. Workflow modules share organization and access controls. Local development uses Herd and Docker Compose. Pest runs on SQLite with a dedicated PostgreSQL CI pass for imports and publication.

## 3. Legacy Reference Review

The owner provided a private agricultural application as a read-only domain reference.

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

| Role                       | Responsibilities                                                                                                                                    |
| -------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Encoder                    | Enter production, upload and confirm inspection data, and view operational reports.                                                                 |
| Manager                    | Encoder permissions plus operational review, corrective tasks, report publication, and exports.                                                     |
| Organization Administrator | Manager permissions plus organization catalog and directory administration.                                                                         |
| Customer                   | Access the assigned customer’s published records and submit feedback within the enabled workflows.                                                  |
| System Administrator       | Select any organization after email verification and any configured 2FA challenge. Manage membership, invitations, roles, and resource assignments. |

Public registrants choose Encoder, Manager, or Customer in AgriScope Demo. Verification activates enrollment. A Customer enters a company name for reference and receives one randomly selected active demo customer account. In live organizations the System Administrator assigns access through verified-email invitations.

### Weekly inspection publication

- In Asia/Manila, actual receipts and inspections accept this week and last week. Estimates accept this week and next week. The same window applies to administrators. Historical demo generation is a console operation.

- Packing is open within each organization. Reserve the customer–grower assignment table for a future restricted mode. Customer-facing inspection results are scoped by actual consignee on confirmed boxes.
- On one page, Managers, Organization Administrators, and System Administrators can select one or more closed farm-weeks with confirmed data and publish them. The page lists one farm per row for the chosen week and supports selecting all unpublished farms with data.
- In the public demo, Monday closure publishes eligible farm summaries after the late week expires. A published farm-week rejects additional demo boxes. Customers see summaries of their own confirmed boxes only. No withdrawal or separate approval step is required.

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

- Each Organization manages Growers. Farm and Packing Facility are distinct Operational Site Types.
- Each Farm belongs to one Grower and can use several Packing Facilities. A Packing Facility belongs to its Organization, has an optional operating Grower, and may serve zero or more Farms across Growers in that Organization. Assignments link site IDs and identify the Farm’s Grower. Farm codes are unique within their Grower and Packing Facility codes are unique within their Organization.
- Store the three-digit box farm code as text and enforce uniqueness within the organization. Keep the site IDs distinct for inspection, tasks and publication.
- Record production for each Farm and Commodity.

### Production

- The actual workbook records production date, full year-prefixed batch delivery receipt number, three-digit farm code, packing facility, product selection and whole boxes. Product and farm reference sheets support lookup. The receipt is unique per organization and farm. A receipt has one production date and one assigned facility. The same number can occur at another farm. Consolidate repeated customer-product selections within each receipt.
- Distinct receipts accumulate into the weekly farm and product total. Reconfirming a receipt fails the workbook. Current-week corrections apply the change to one receipt line and retain its previous quantity, new quantity, editor and time.
- Estimates use farms down the rows and products across the columns. A blank leaves a target unchanged. A number replaces that target. Public sample files select up to ten farms and three missing targets per farm. When a farm has every target, the sample proposes one adjustment.
- Reporting follows ISO week-years. Week 53 belongs to period 13 and quarter 4. Period ranges for quarters are 1–3, 4–6, 7–9 and 10–13. Weekly reports compare estimates and actuals in banana boxes.

### Inspections and follow-up

- A pre-departure workbook can cover several farms. The box code identifies the farm, packing date, hour and packer. The workbook supports up to twelve sampled hands per box. Report the average score with equal weight for each box. Configurable scoring templates remain future work.

- Findings or operational issues with category, severity, status, evidence, and ownership
- Each corrective task has an assignee, due date, and status history. Tasks progress from Open to In Progress to Pending Verification to Closed. The assignee submits completion evidence for verification. A Manager or Organization Administrator with access to the Operational Site verifies the evidence and closes the task. A closed task can be Reopened.
- Documents and photographs attached through authorized application services
- Inspections remain internal until an authorized staff member publishes an inspection to a specific customer. Within that customer's authorized Operational Sites, the published view includes the inspection date, score, and approved summary. Publishing an inspection does not automatically expose its findings, photographs, documents, or corrective tasks; each needs its own visibility rule.
- Authorized staff may publish a finding individually to a specific customer. Within that customer's authorized Operational Sites, the published finding shows its approved description, severity, and status. Other findings from the same inspection remain internal unless separately published.
- Authorized staff may publish a corrective task individually to a specific customer. Within that customer's authorized Operational Sites, the published task shows the action required, due date, and status. Staff assignment and internal notes remain internal.

### Customer Feedback

The banana MVP includes delivery feedback. An authorized customer user selects an authorized Operational Site belonging to an assigned grower, describes a delivery issue, and submits it. Authorized staff review the feedback and respond. The customer can see the response within their existing customer and site scope. This workflow works with Production disabled. Staff may link an inspection when available, subject to its own visibility rules.

### Imports and integration monitoring

Validate small workbooks synchronously and save only after explicit confirmation. A rejected or failed preview leaves the daily allowance available. Public participants share one successful preview per rolling 24 hours across workflows and may upload only eligible samples issued to their account. The monitor retains validation and confirmation history for 90 days. Demo administrators can review recent scheduled command outcomes and upcoming runs. Scheduled results are cached separately for 30 days.

### Dashboards and reports

- Tenant-scoped operational summary
- Weekly production plan-versus-actual trend
- Inspection score trend and open findings/tasks summary
- Use the same ISO week, reporting period, and reporting quarter filters on weekly data lists, dashboards, reports, and their exports. Within the selected ISO week-year, users can view a quarter total, a period total, or an individual week. A quarter selection scopes the available periods and a period selection scopes the available weeks. Display the week range on period options and the date range on week options.
- Resolve the selection on the backend to a Monday-inclusive, next-Monday-exclusive date range. Apply it within the user’s authorized records. An export carries the same selection as its report and rechecks access when generated. Derive these ranges from the calendar rules without a calendar table.
- Clicking Export on the weekly report for one Operational Site generates a fresh file and returns it in the same request. Each request applies the same visibility rules as the report screen.
- Authorized staff may publish a report to a specific customer only when every record and file included is already visible to that customer. The report screen and export reapply customer and Operational Site scope, including to generated artifacts.

### Documents and photographs (future public-demo scope)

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
- Requests resolve the active organization from a validated membership or verified System Administrator access with any configured two-factor challenge.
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

- `weekly_production_records` stores weekly estimated and actual boxes by farm and product.
- `production_batches`, `production_batch_items` and `production_batch_edits` preserve receipt identity, quantities and correction history.
- `customer_product_specifications` links a product, customer and market within one organization.

#### Inspections and work management (target schema for configurable templates)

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

A configurable inspection will reference the exact published template version used, so later template edits do not rewrite history.

#### Files, imports, reports, and audit (future extensions)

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

Authorize the active organization and workflow, validate the workbook and preview the proposed changes. Recheck permissions, date window and current records during confirmation. Commit the entire valid workbook in one transaction and retain the import outcome. Larger queued imports, resumable processing and private original-file retention require a separate design.

### AI retrieval and response design (post-MVP)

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

1. Verify an email and join the fictional demo as Encoder, Manager or Customer.
2. Preview and confirm a generated workbook. Check the resulting farm report and inspect receipt history.
3. Compare production against targets, review inspection trends, and raise an issue for a closed farm-week.
4. Assign and follow up on a corrective task. Review customer feedback.
5. Publish eligible inspection summaries and verify customer isolation across shared farms.

## 8. MVP Non-goals

- Customer portal Box Code Lookup for published source-farm details is deferred beyond the MVP.
- The Context-aware Help Assistant, including explanations of inspection workbook rejections, is deferred beyond the MVP.
- Manual Weekly Production Entry is hidden from MVP navigation and will be polished after the release.
- Production Cycles, Production Units (Farm Blocks), and block-level entry, imports, and reports are deferred beyond the MVP.
- Manufacturing, packhouse manufacturing execution, inventory valuation, procurement, payroll, HR, or accounting
- Cryptocurrency, wallets, USDT, commissions, affiliate payouts, or account crediting
- Dedicated cacao workflows such as fermentation tracking, and industry-specific workflows for poultry, cattle, or pineapple
- Native mobile applications, offline-first field synchronization, IoT/telemetry, GIS mapping, or drone integrations
- Public marketplace, subscriptions, billing, automatic organization activation, or self-granted tenant membership
- Arbitrary tenant-defined database schemas or no-code workflow builders
- A general-purpose report builder or enterprise BI replacement
- Automatic AI actions, SQL generation, record changes, dashboard narration, or cross-record operational analysis
- External ERP/CRM integrations or a public API unless separately approved
- PostgreSQL row-level security in the initial implementation unless explicitly selected after a proof of concept
- Production-scale multi-region/high-availability infrastructure

## 9. Decisions and future options

Confirmed foundation decisions:

- **Local development from Phase 1.** Laravel Herd serves the web app. Docker Compose runs PostgreSQL for operational data and Redis for queues, cache, and locks.

- **Grower structure.** Keep the Operational Site directory. Grower identifies the operator and Operational Site identifies the location. The MVP supports many-to-many farm–facility assignments with independent site codes.

- **Organization selection**: use a session-based organization switcher for multi-organization users. The session identifies the active organization but never grants access; membership or System Administrator eligibility and resource scope are revalidated on every request.
- **Onboarding and portfolio access.** Verified public registrants explore the application as Encoders, Managers, or Customers in AgriScope Demo. Real organizations admit new members by verified-email invitation. Existing members request changes in plain language within their active organization.
- **Box origin lookup (post-MVP).** A customer can enter the text code printed on a banana or cacao box to find published source-farm details. Resolve the code in the active organization, for an assigned grower, within the user’s site scope. If multiple authorized growers use the code, require the customer to select the grower. Preserve leading zeros. The shared site code identifies the farm and its paired packing facility. Shipment or lot identification would require a separate reference.

- **Customer-visible production** stays internal until an authorized user publishes a record or report to a specific customer. Customer dashboards, totals, reports, and exports include only production published to that customer within the viewer’s authorized Operational Sites.

- **Customer-visible findings** require individual publication to a specific customer. A published finding shows its approved description, severity, and status within the customer's authorized Operational Sites. Its sibling findings remain internal unless separately published.

- **Customer-visible corrective tasks** require individual publication to a specific customer. A published task shows the action required, due date, and status within the customer's authorized Operational Sites; staff assignment and internal notes remain internal.

- **Customer-visible files** require individual publication to a specific customer. An attached inspection, finding, or task does not publish its documents or photographs. Preview and download enforce the customer publication and Operational Site scope.

- **Customer-visible reports** require authorized staff to publish the report to a specific customer. Every included record and file must already be visible to that customer. Both the report screen and export enforce customer and Operational Site scope.

- **Role-based access control** will use Spatie Laravel Permission 8.x (`spatie/laravel-permission`) in Phase 1. Its teams feature uses `organization_id` for the active, validated organization membership. AgriScope policies and queries enforce customer, Operational Site, and publication boundaries.

- **Module layout.** Use `internachi/modular` for workflow packages and per-organization settings for feature access.

- **AI interaction history.** Retain each help-assistant interaction log, including its source references and associated feedback, for 90 days from the interaction date.

- **Audit retention.** Retain each audit event for one year from the event date in the portfolio MVP. Examples include access grants, report publication, and changes to production records.

- **Queue monitoring.** Only authorized platform operators may access Laravel Horizon to monitor Redis queues and failed background jobs. Organization users track imports, rejected rows, and retry history through the Integration Monitor within their permitted organization, customer, and Operational Site scope.

- **Private file storage.** Each deployment configures its own S3-compatible storage provider. Choose the public demo’s provider when selecting its host.

- **Help article publishing.** The MVP uses one shared library for AgriScope workflows. Organization-specific procedures are deferred. Organization Administrators and System Administrators can draft articles. Only System Administrators can approve and publish them.

- **AI provider selection** takes place in Phase 6 once approved help articles, the import-error guide, and source-access rules are ready. Compare candidates on answer accuracy, citations, access boundaries, and cost using the same AgriScope questions.

The remaining decisions concern the region, provider data retention, monthly budget and embedding needs for future AI features. Revisit private media storage before enabling public uploads of photos.
