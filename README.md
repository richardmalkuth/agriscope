# AgriScope

AgriScope is a multi-tenant agricultural operations and customer reporting application. It demonstrates how producers can manage weekly production, inspect packed fruit, follow up on quality issues, and share authorized operational summaries with customers.

The initial demonstration focuses on banana operations and uses fictional organizations, growers, customers, product specifications, and operational records.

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

## Public demo deployment

The planned public deployment uses Laravel Cloud with environment-specific configuration, managed PostgreSQL and cache resources, Brevo, and Cloudflare Turnstile.

Configure the deployment's secrets through the hosting platform. Select `MAIL_MAILER=brevo`, set `BREVO_SMTP_LOGIN` and `BREVO_SMTP_KEY`, and configure `MAIL_FROM_ADDRESS` using a verified Brevo sender. Resend remains available by selecting `MAIL_MAILER=resend` and configuring `RESEND_API_KEY` and a valid sender address.

The public demo seeder requires `PUBLIC_DEMO_OWNER_EMAIL` and a working Brevo or Resend configuration. It creates the initial fictional organization and private test accounts, then emails the randomly generated account credentials to the configured owner.

The production seeder can be run after migrations:

```bash
php artisan db:seed --class=PublicDemoUserSeeder --force
```

The seeder preserves existing accounts on subsequent runs. Public demo visitors register their own accounts.

## Roadmap

The MVP concentrates on banana production, inspections, corrective actions, and customer reporting. Broader crop configurations, production units, advanced production planning, box-code lookup, and a context-aware AI help assistant are future work.

The [project brief](docs/PROJECT_BRIEF.md) and [delivery plan](PLANS.md) record the application's design decisions and original implementation roadmap.

## License

AgriScope is available under the [MIT License](LICENSE).
