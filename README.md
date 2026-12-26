# AgriScope

[![Tests](https://github.com/richardmalkuth/agriscope/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/richardmalkuth/agriscope/actions/workflows/tests.yml) ![Laravel 13](https://img.shields.io/badge/Laravel-13-c83d35) ![PostgreSQL 17](https://img.shields.io/badge/PostgreSQL-17-326690)

AgriScope is a multi-tenant agricultural operations and customer reporting application. It demonstrates how producers can manage weekly production, inspect packed fruit, follow up on quality issues, and share authorized operational summaries with customers.

The initial demonstration focuses on banana operations and uses fictional organizations, growers, customers, product specifications, and operational records.

![Weekly production targets and inspection scores for fictional farms](public/demo-dashboard.jpg)

## Try the demo

Register and verify your email. The public organization uses shared fictional data. The screenshots show an administrator’s view. Navigation varies by role.

1. **Encoder** — Open Actual Production Upload, download a sample and upload it unchanged. Check the dates, receipts and quantities before confirming. Open a farm in the report to see its receipt lines.
2. **Manager** — Compare estimated and produced boxes, then choose a completed week in the inspection report. Review the leading defects and raise an operational issue for a farm.
3. **Customer** — Open published summaries for the assigned customer. The current week may still be collecting samples.

![Preview of a fictional delivery receipt workbook](public/demo-preview.jpg)

## Features

| Area                    | Capabilities                                                                                                           |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Organization management | Tenant switching, user access management, role-based permissions, and audit history                                    |
| Agricultural directory  | Growers, farms, packing facilities, sub-farms, customers, and product specifications                                   |
| Production              | Weekly actual and estimate Excel imports, farm production reports, target comparisons, and controlled quantity updates |
| Quality inspections     | Pre-departure box sampling, defect counts, inspection scores, weekly farm reports, and inspection trends               |
| Corrective actions      | Farm-week operational issues, corrective tasks, and task progress                                                      |
| Customer reporting      | Customer-specific published inspection summaries and authorized reports                                                |
| Import monitoring       | Workbook previews, validation errors, duplicate detection, confirmation, and processing history                        |
| Help and feedback       | Published workflow guides and a separate customer feedback module                                                      |

Agricultural reporting follows ISO week-years, with four-week reporting periods and quarterly summaries. Week 53 is included in the final period and quarter of its week-year.

## Technical stack

- **Backend:** Laravel 13, PHP 8.4, Laravel Fortify, Spatie Laravel Permission
- **Frontend:** Inertia.js 3, React 19, TypeScript, Tailwind CSS 4
- **Data:** PostgreSQL 17, Redis 7, Docker Compose for local services
- **Excel:** Laravel Excel (Maatwebsite) and PhpSpreadsheet
- **Architecture:** Modular Laravel application using `internachi/modular`
- **Quality:** Pest, Larastan, Laravel Pint, TypeScript checks, and GitHub Actions
- **Authentication and email:** Cloudflare Turnstile, Brevo, and Resend support

## Architecture

```mermaid
flowchart TD
    Browser[React and Inertia] --> Laravel[Laravel session and active organization]
    Laravel --> Policy[Role, workflow and resource checks]
    Policy --> Production[Production receipts and estimates]
    Policy --> Inspection[Inspections and corrective tasks]
    Policy --> Portal[Customer summaries and feedback]
    Production --> DB[(PostgreSQL)]
    Inspection --> DB
    Portal --> DB
    Laravel --> Cache[(Redis-compatible cache and locks)]
    Schedule[Demo scheduler] --> Demo[Designated fictional organization]
    Demo --> Production
    Demo --> Inspection
```

AgriScope is a modular monolith with shared identity, tenant, and directory models. Organizations can enable workflow modules independently.

```text
app/                         Shared identity, tenancy, policies, and domain services
app-modules/production/       Production imports and reports
app-modules/inspections/      Inspections, issues, and corrective tasks
app-modules/customer-feedback/ Customer feedback workflows
resources/js/                 Inertia pages and shared React components
database/                     Migrations, factories, and fictional seed data
tests/Feature/                Workflow and authorization regression tests
```

### Authorization and data isolation

Each agricultural organization is a tenant. The server validates membership and permissions when accessing tenant resources. The application's five roles are System Administrator, Organization Administrator, Manager, Encoder, and Customer.

Customer visibility is further restricted by customer-specific records and publication rules. Feature tests cover tenant and customer access boundaries, workbook validation, duplicate prevention, and publication workflows.

### Workbook workflows

Production and inspection imports use dedicated Excel templates. The application validates submitted workbooks, presents a preview, and requires explicit confirmation before saving records. A workbook with validation errors is rejected as a whole.

The public demo provides generated fictional sample workbooks so visitors can explore these workflows without preparing operational data of their own. Verified public registrants can join the demo organization as an Encoder, Manager, or Customer.

The shared public allowance is one successful workbook preview every 24 hours. A rejected preview can be retried immediately. Estimates replace the supplied farm targets for this week or next week. Actuals and inspections accept this week and the previous week in Asia/Manila. Each distinct farm receipt adds boxes. Repeating a receipt for the same farm rejects the entire workbook.

## Local development

### Prerequisites

- PHP 8.4 with PostgreSQL, Redis, and the extensions required by the Composer dependencies
- Composer 2
- Node.js 22 and npm
- Docker with Docker Compose

### Setup

From a fresh clone, create a local environment file:

```bash
cp .env.example .env
```

Set `APP_NAME=AgriScope` and `APP_URL` for your local development URL. Configure a private `DB_PASSWORD` in `.env` before starting the database. The example configuration uses PostgreSQL on port `55432` and Redis on port `56379`.

```bash
docker compose up -d --wait
composer setup
```

`composer setup` installs dependencies, generates the application key, applies migrations, and builds the frontend assets. Use it for initial setup.

### Load fictional demo data

```bash
php artisan db:seed --class=PublicDemoInitialDataSeeder
php artisan db:seed
```

The first command loads the fictional public-demo catalog and operational directory. The second creates local development accounts with randomly generated passwords under `storage/app/private/demo-logins/`. These files are ignored by Git and are intended for local development only.

Using Laravel Herd, open the project's local Herd site and run `npm run dev` when working on frontend assets. The project also provides the `composer dev` development command.

### Run checks

```bash
composer ci:check
```

This runs the frontend checks, TypeScript validation, PHP formatting checks, static analysis, and automated tests. GitHub Actions runs the same checks with PostgreSQL and Redis on pushes to `main` and pull requests.

For a focused test run:

```bash
php artisan test --compact tests/Feature/WeeklyProductionImportTest.php
```

### Browser and database checks

After building assets, run `node tests/demo-browser.cjs` with Chrome and Playwright available to Node. The optional runner uses a fresh SQLite database, a simulated date, an in-memory mailer and intercepted Laravel requests. It checks registration up to verification, then signs in as a separate verified fictional administrator and exercises workbook confirmation, a mobile report and customer publication. Set `CAPTURE_DEMO=1` only to regenerate the two public screenshots. It does not test live mail, Turnstile or network infrastructure.

CI also creates an isolated PostgreSQL database for production imports, publication, demo generation and simultaneous confirmations. The race test requires `CI_RECEIPT_RACE=1` and the disposable `agriscope_test` database.

## Public demo deployment

The public deployment uses Laravel Cloud with environment-specific configuration, managed PostgreSQL and cache resources, Brevo, and Cloudflare Turnstile.

Configure the deployment's secrets through the hosting platform. Select `MAIL_MAILER=brevo`, set `BREVO_SMTP_LOGIN` and `BREVO_SMTP_KEY`, and configure `MAIL_FROM_ADDRESS` using a verified Brevo sender. Resend remains available by selecting `MAIL_MAILER=resend` and configuring `RESEND_API_KEY` and a valid sender address.

The public demo seeder requires `PUBLIC_DEMO_OWNER_EMAIL` and a working Brevo or Resend configuration. It creates the initial fictional organization and private test accounts, then emails the randomly generated account credentials to the configured owner.

The production seeder can be run after migrations:

```bash
php artisan db:seed --class=PublicDemoUserSeeder --force
```

The seeder preserves existing accounts on subsequent runs. Public demo visitors register their own accounts.

After migrations and initial seeding, run `php artisan demo:check` in the deployed environment to validate application settings, mail and Turnstile configuration, demo database access and schedule registration. The optional `--send-test` flag sends one message to the configured owner. Verify receipt separately.

Enable the scheduler and check Integration Monitor for actual execution. Manila schedules generate next week’s estimates on Friday at 16:00, receipts on weekdays at 17:00 and inspections at 18:00. Monday at 00:15 fills missing production and publishes eligible summaries after the late week. Cached outcomes cover the latest 30 days. A missing outcome can mean the cache was cleared or no scheduled run has finished.

## Roadmap

The MVP concentrates on banana production, inspections, corrective actions, and customer reporting. Broader crop configurations, production units, advanced production planning, box-code lookup, and a context-aware AI help assistant are future work.

The [project brief](docs/PROJECT_BRIEF.md) and [delivery plan](PLANS.md) record the application's design decisions and original implementation roadmap.

## License

AgriScope is available under the [MIT License](LICENSE).
