# SprintFlow

SprintFlow is an Agile project management web application built with Laravel. It is designed to help development teams organize projects, manage backlogs, run Kanban boards, plan sprints, track bugs, monitor attention warnings, and log working time.

> Current status: Task 1 completed (`10/10`, `SF-101` through `SF-110` merged into `main`) and Task 2 underway (`9/10` completed, overall `19/40`: `SF-201` merged at `5748b95`, `SF-202` merged at `2eef259`, `SF-203` merged at `1c7adb8` via PR #13, `SF-204` merged at `b40e3fb`, `SF-205` merged at `d0f1970` via PR #15, `SF-206` merged at `8e1a30c` via PR #16, `SF-207` merged at `c9d8ab1` via PR #17, `SF-208` merged at `7d13db1` via PR #18, `SF-209` merged at `a171455`, `SF-210` Task 2 Testing and Review ready for review). Implemented modules include Laravel 12 setup, configuration, user foundation and demo accounts, session authentication, roles and permissions, application layout and dashboard (now including real Task 2 work item statistics: Total Items, Completion Rate, Blocked Items, Open Bugs, status breakdown bars, and Backlog/Board quick links), project management CRUD, profile recommendations and overrides, project activation, project member management, work item foundation, project-scoped work item management (create, view, edit, assign, and soft delete), the Backlog interface with drag-and-drop and keyboard ordering (SortableJS, persistent `backlog_position`, Epic grouping, search and filters, and accessible work item detail drawer with focus trapping and inline same-project Parent Epic linking), and the interactive responsive Kanban Board (`To Do`, `In Progress`, `Review`, and `Done` columns with `board_columns` defaults, All Accessible Projects and single-project views, Epic/Story/Task/Bug cards, blocked work item management with required reason, active project-member responsible owner, preserved `blocked_at` timestamp, working-day blocked duration with strict `> 3` working-day critical threshold, and live client-side synchronization across board cards, board summary, backlog rows/Epic headers, detail drawer, and work item detail page, search and filters, drag-and-drop and keyboard card transitions with rollback, persistent `board_position`, `status_histories` recording, lifecycle timestamps, reopen counter, shared detail drawer history, configurable non-blocking WIP limits with neutral/amber/red column highlights, inline notices, and alert banners, and working-day card age indicators using `Asia/Phnom_Penh` Monday to Friday rules with neutral/amber/red active thresholds, neutral `Done` cards, live synchronization across board cards, detail drawer, and work item detail page). Remaining Tasks 3 and 4 modules listed below are planned according to `docs/PROJECT-PLAN.md` and are not yet implemented.

## Technology Stack

### Backend

- Laravel 12 (`laravel/framework: ^12.0`)
- PHP 8.2+
- MySQL / MariaDB (`utf8mb4` / `utf8mb4_unicode_ci`)
- Laravel Eloquent ORM
- Laravel Policies, Form Requests, and Notifications
- PHP Enums, Factories, and Seeders

### Frontend

- Laravel Blade
- Tailwind CSS v4 (`@tailwindcss/vite`)
- Alpine.js
- Lucide Icons
- SortableJS
- Vite
- Inter Font (`@fontsource/inter`)

## Prerequisites

- PHP 8.2 or newer (with standard Laravel extensions enabled)
- Composer
- Node.js and npm
- MySQL or MariaDB (for local development database `sprintflow`)

Before running migrations, create an empty `sprintflow` database (`utf8mb4` / `utf8mb4_unicode_ci`) and set matching `DB_*` values in `.env`.

## Installation

Install and run the project locally using five commands:

1. Install PHP and JavaScript dependencies:

```bash
composer install && npm install
```

2. Create the environment file and generate the application key:

```bash
cp .env.example .env && php artisan key:generate
```

3. Run database migrations and optional local demo seeding (configure `DB_*` in `.env` first):

```bash
php artisan migrate && php artisan db:seed
```

4. Build frontend assets:

```bash
npm run build
```

5. Start the local development server:

```bash
php artisan serve
```

> Note: When using MariaDB 10.4 with Laravel's `mysql` driver, `php artisan db:show` may fail due to a missing `performance_schema.session_status` table. Normal migrations and application queries work as expected.

## Development Commands

Run automated tests (uses an isolated SQLite `:memory:` database configured in `phpunit.xml`):

```bash
php artisan test
```

Check or fix PHP code formatting using Laravel Pint (`pint.json`, `laravel` preset):

```bash
php vendor/bin/pint --test
php vendor/bin/pint
```

Run the Vite development server or compile production assets:

```bash
npm run dev
npm run build
```

## Demonstration Accounts (Development Only)

The following five development-only accounts using the `sprintflow.test` domain are seeded by `DemoDataSeeder` when running `php artisan db:seed` in `local` or `testing` environments. `DemoDataSeeder` skips seeding in production and does not overwrite existing user records. Local-only demo account helper hints on the login page are hidden outside the `local` environment.

| Name | Role | Email |
|------|------|-------|
| Alex Morgan | Admin | admin@sprintflow.test |
| Daniel Wilson | Project Manager | pm@sprintflow.test |
| Sophia Carter | Product Owner | po@sprintflow.test |
| Ethan Parker | Developer | dev@sprintflow.test |
| Olivia Davis | QA | qa@sprintflow.test |

Local development-only password for all five demonstration accounts:

```text
SprintFlow@123
```

Never enable or use predictable demonstration credentials in production.

## Planned Application Modules

The following modules are specified in `docs/REQUIREMENTS.md` and `docs/PROJECT-PLAN.md` and will be built progressively across Tasks 1 through 4:

- Dashboard
- Projects (including Formal, Standard, and Lite profile recommendations)
- Backlog
- Board (Kanban with WIP limits, status history, card age, and blocked items)
- Sprints (hidden for Lite projects)
- Bug Reports (severity routing and Laravel database notifications)
- Attention Feed
- Time Tracking
- Members
- Settings

## Documentation

- [Agent Instructions](AGENTS.md)
- [Requirements](docs/REQUIREMENTS.md)
- [Database Design](docs/DATABASE-DESIGN.md)
- [UI Design](docs/UI-DESIGN.md)
- [Project Plan](docs/PROJECT-PLAN.md)
- [AI Development Log](docs/AI-LOG.md)
- [Documentation Index](docs/README.md)

## Git Workflow

Development uses one branch per task with individual commits per ticket:

- `task-1`: SF-102 through SF-110
- `task-2`: SF-201 through SF-210
- `task-3`: SF-301 through SF-310
- `task-4`: SF-401 through SF-410

Note: SF-101 was implemented, manually tested, and merged into `main` prior to this task-branch workflow update.

Every commit message starts with the ticket ID (for example, `SF-102 docs: configure project documentation`). Direct pushes to `main` are not permitted, and every pull request requires teammate review before merging into `main`.
