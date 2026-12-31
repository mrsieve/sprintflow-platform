# SprintFlow AI Log

## 1. Overview

- Project: SprintFlow
- AI Tool: Google Antigravity CLI (agy)
- Repository: sprintflow-platform
- Purpose: Record actual AI-assisted development activities.

## 2. Logging Rules

- Record every actual AI development session.
- Include the correct date and ticket ID.
- Include the actual prompt provided to the AI.
- Summarize the changes made by the AI.
- Record manual reviews, corrections, and rejected changes.
- Record actual testing results.
- Never fabricate AI sessions, contributions, or test results.
- Never include passwords, API keys, or personal information.
- Do not use em dashes or en dashes.

For group assignment submission, each actual member must
record at least three AI sessions per week.

## 3. Log Template

### YYYY-MM-DD: Ticket SF-XXX

- Contributor:
- Ticket:
- AI Tool: Google Antigravity CLI
- AI Model:
- Goal:
- Prompt:
- AI Actions:
- Files Changed:
- Manual Review:
- Corrections or Rejected Changes:
- Testing Results:
- Status:

## 4. Development Logs

Record actual development sessions below this section.

### 2026-12-31: Ticket SF-101

- Contributor: mrsieve
- Ticket: SF-101
- AI Tool: Google Antigravity CLI
- AI Model: Gemini Helium (High)
- Goal: Initialize Laravel 12 at the repository root without overwriting existing documentation or Git configuration, configure MySQL/MariaDB connectivity, SQLite `:memory:` testing, application name (`SprintFlow`), timezone (`Asia/Phnom_Penh`), Tailwind CSS, Vite, and required frontend dependencies.
- Prompt: Approved plan to implement SF-101 only using Laravel 12 (`^12.0`), PHP 8.2.12, XAMPP MariaDB via Laravel `mysql` driver (`127.0.0.1:3306`, database `sprintflow`, user `root`), SQLite `:memory:` for tests, frontend dependencies (`tailwindcss`, `vite`, `alpinejs`, `lucide`, `sortablejs`, `@fontsource/inter`), leaving `php.ini` unchanged, preserving all six Markdown files and Git config, updating `PROJECT-PLAN.md` and `AI-LOG.md`, leaving human review pending, and performing no Git write operations.
- AI Actions:
  - Verified installed toolchain versions: PHP 8.2.12, Composer 2.10.2, Node.js v24.16.0, npm 11.13.0, and confirmed XAMPP MariaDB 10.4.32-MariaDB was running on port 3306.
  - Recorded SHA-256 baseline hashes for all six Markdown files before installing Laravel.
  - Installed `laravel/laravel:^12.0` (`laravel/framework v12.78.0`) into a temporary staging directory and moved files into the project root without overwriting `AGENTS.md`, `docs/`, or `.git/`. Removed unused `database/database.sqlite` created during staging.
  - Verified all six Markdown file SHA-256 hashes matched the pre-install baseline after copying.
  - Created the `sprintflow` database in XAMPP MariaDB (`utf8mb4` / `utf8mb4_unicode_ci`) without modifying or deleting any existing databases.
  - Configured `.env` (UTF-8 without BOM) and `.env.example` with `APP_NAME=SprintFlow`, `APP_TIMEZONE=Asia/Phnom_Penh`, `APP_URL=http://127.0.0.1:8000`, and `mysql` database settings for `sprintflow`.
  - Configured `config/app.php` with `name` default `SprintFlow` and `timezone` default `Asia/Phnom_Penh`.
  - Enabled SQLite `:memory:` in `phpunit.xml` for isolated automated tests.
  - Installed npm packages: `alpinejs`, `lucide`, `sortablejs`, and `@fontsource/inter` (alongside Laravel 12 bundled `tailwindcss` v4, `@tailwindcss/vite`, and `vite`).
  - Updated `resources/css/app.css` with `@fontsource/inter` imports and SprintFlow color tokens from `docs/UI-DESIGN.md`, and bootstrapped Alpine.js in `resources/js/app.js`.
  - Ran `php vendor/bin/pint` to fix import formatting flagged on four default Laravel 12 skeleton files (`app/Models/User.php`, `bootstrap/providers.php`, `config/auth.php`, `database/factories/UserFactory.php`).
  - Updated SF-101 status to `[R]` (Ready for Review) in `docs/PROJECT-PLAN.md` while keeping Task 1 progress at `0/10` until human review is complete.
- Files Changed: Created Laravel 12 project files at the repository root (including `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`, `artisan`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `phpunit.xml`, `vite.config.js`, `README.md`, `.editorconfig`, `.env.example`, `.gitattributes`, `.gitignore`, and local ignored `.env`). Modified `config/app.php`, `.env.example`, local `.env`, `phpunit.xml`, `resources/css/app.css`, `resources/js/app.js`, `package.json`, `package-lock.json`, Pint-formatted skeleton files (`app/Models/User.php`, `bootstrap/providers.php`, `config/auth.php`, `database/factories/UserFactory.php`), `docs/PROJECT-PLAN.md`, and `docs/AI-LOG.md`.
- Manual Review: Runtime verification completed manually by mrsieve on 2026-12-31. SF-101 was implemented, tested, and merged into main (commit 53ef0fa). Teammate code review status was not separately recorded; no reviewer name or approval is attributed here.
- Corrections or Rejected Changes: Removed unused `database/database.sqlite` created by Laravel's post-create hook; stripped UTF-8 BOM introduced by Windows PowerShell when writing `.env`; kept `php.ini` unchanged (`intl` remains disabled as instructed); did not run `php artisan migrate` (deferred to review/SF-103); noted `php artisan db:show` incompatibility between MariaDB 10.4.32 and Laravel's `mysql` driver (`performance_schema.session_status` missing in MariaDB 10.4).
- Testing Results:
  - `php artisan --version`: `Laravel Framework 12.78.0`
  - `php artisan about`: App name `SprintFlow`, timezone `Asia/Phnom_Penh`, database driver `mysql`, environment `local`, URL `127.0.0.1:8000`
  - Laravel database connectivity check via `php artisan tinker`: Connected to `sprintflow` on `10.4.32-MariaDB` using the `mysql` driver
  - Initial `php artisan migrate:status` (before manual verification): Connected cleanly and reported `Migration table not found.`
  - `php artisan migrate:status` (after manual verification): Confirmed default migrations ran in batch 1 (`0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`).
  - `php artisan db:show`: Failed with `SQLSTATE[42S02]: Table 'performance_schema.session_status' doesn't exist` (known MariaDB 10.4 quirk when using `mysql` driver)
  - `npm run build`: Passed (`vite v6.4.6`, 63 modules transformed, built in 602ms)
  - `php artisan test`: Passed (2 passed, 2 assertions, 0.33s)
  - `php vendor/bin/pint --test`: Passed (`{"tool":"pint","result":"passed"}`)
  - `git check-ignore -v .env vendor node_modules public/build`: Confirmed all four are ignored by `.gitignore` (`.env` line 9, `/vendor` line 8, `/node_modules` line 2, `/public/build` line 3) and absent from `git status --short`.
  - Manual verification by contributor (2026-12-31):
    - `php artisan migrate`: Nothing to migrate.
    - `php artisan test`: 2 tests passed.
    - `php artisan serve`: Successfully running.
    - Laravel welcome page: Successfully displayed at `http://127.0.0.1:8000`.
- Status: Merged into main ([x]); teammate review record not separately logged

### 2026-12-31: Ticket SF-102

- Contributor: mrsieve
- Ticket: SF-102
- AI Tool: Google Antigravity CLI
- AI Model: Gemini Helium (High)
- Goal: Complete SF-102 Project Configuration by reviewing project configuration and coding standards, adding `pint.json`, updating `.gitignore`, replacing the default Laravel `README.md` with SprintFlow documentation, adding links to `docs/README.md`, updating `AGENTS.md` to use one branch per task (`task-1` through `task-4`), and keeping `docs/PROJECT-PLAN.md` and `docs/AI-LOG.md` accurate without modifying existing design documents or application code.
- Prompt: Approved plan to implement SF-102 only: keep `composer.json`, `REQUIREMENTS.md`, `DATABASE-DESIGN.md`, and `UI-DESIGN.md` unchanged; create `pint.json` with the Laravel preset; replace `README.md` with a clean SprintFlow README (installation within five commands, planned demo roles and emails without password until SF-103, no claims of unfinished features); update `AGENTS.md` Git workflow to `task-1` through `task-4` with individual commits per ticket and teammate review before merge; record SF-101 as implemented, manually tested, and merged into `main` without fabricating reviewer names or approvals; verify `.gitignore`, `.env.example`, `php artisan test`, `php vendor/bin/pint --test`, and `npm run build`; do not commit, push, or start SF-103.
- AI Actions:
  - Reviewed `config/app.php`, `config/database.php`, `config/session.php`, `config/mail.php`, `phpunit.xml`, `vite.config.js`, `.editorconfig`, `.gitattributes`, `.env.example`, `.gitignore`, `composer.json`, `package.json`, `resources/css/app.css`, `resources/js/app.js`, and Git history (`8e2ce7e`, `456e5ac`, `53ef0fa`). Confirmed existing application configuration and `.env.example` needed no changes.
  - Created `pint.json` with `{"preset": "laravel"}` to lock Laravel coding standards explicitly.
  - Updated `.gitignore` to ignore `.env.local`, `.env.testing`, `.env.staging`, `.DS_Store`, and `Thumbs.db`, and explicitly keep `!.env.example` unignored. Confirmed no sensitive or generated files are tracked via `git ls-files`.
  - Replaced default Laravel `README.md` with a SprintFlow README covering overview, foundation-stage status, tech stack, prerequisites, five-command installation, development commands, planned demo account names/roles/emails (password deferred to SF-103), planned modules, documentation links, and updated Git workflow.
  - Updated `docs/README.md` with working relative Markdown links to `README.md`, `AGENTS.md`, and all `docs/` files.
  - Updated `AGENTS.md` Section 11 (`Git Workflow`) to use one branch per task (`task-1`: SF-102 through SF-110, `task-2`: SF-201 through SF-210, `task-3`: SF-301 through SF-310, `task-4`: SF-401 through SF-410), keeping individual commits per ticket and requiring teammate review before merging each pull request into `main`.
  - Updated `docs/PROJECT-PLAN.md`: marked SF-101 `[x]` (Task 1 `1/10`, overall `1/40`) with merge commit `53ef0fa` note and preserved review status, marked SF-102 `[R]` (Ready for Review), and aligned Section 5 (`Teamwork`) with the task-branch workflow.
  - Updated `docs/AI-LOG.md` to record SF-101 merge status truthfully and added this SF-102 session log.
  - Left `composer.json`, `.env.example`, `docs/REQUIREMENTS.md`, `docs/DATABASE-DESIGN.md`, `docs/UI-DESIGN.md`, and all Laravel application/test/migration files untouched.
- Files Changed: Created `pint.json`. Modified `AGENTS.md`, `.gitignore`, `README.md`, `docs/README.md`, `docs/PROJECT-PLAN.md`, and `docs/AI-LOG.md`.
- Manual Review: SF-102 was merged into main (commit `3a4e1fd`). Teammate code review status was not separately recorded; no reviewer name or approval is attributed here.
- Corrections or Rejected Changes: Initially added `/database/*.sqlite*` rules to root `.gitignore`, then removed them after confirming `database/.gitignore` already contains `*.sqlite*`. Inside the command sandbox, `php vendor/bin/pint --test` could not write to `AppData\Local\Temp` and `php artisan test` reported `vendor/autoload.php` unreadable via PHP `is_readable()`; both commands were re-run directly outside the sandbox and passed cleanly.
- Testing Results:
  - `php vendor/bin/pint --test`: Passed (`{"tool":"pint","result":"passed"}`, exit code 0)
  - `php artisan test`: Passed (`2 passed (2 assertions)`, `0.34s`, exit code 0)
  - `npm run build`: Passed (`vite v6.4.6`, 63 modules transformed, built in `752ms`, exit code 0)
  - `git check-ignore -v`: Confirmed `.env`, `.env.backup`, `.env.production`, `.env.local`, `.env.testing`, `.env.staging`, `vendor`, `node_modules`, `public/build`, `public/hot`, `public/storage`, `database/test.sqlite`, `database/test.sqlite-journal`, `.DS_Store`, `Thumbs.db`, and `.phpunit.result.cache` are ignored; confirmed `.env.example` is NOT ignored (exit code 1).
  - Dash check (`[\u2013\u2014]`): No em dash or en dash found in `AGENTS.md`, `README.md`, `pint.json`, `.env.example`, `.gitignore`, or any file in `docs/`.
- Status: Merged into main ([x]); teammate review record not separately logged

### 2026-12-31: Ticket SF-103

- Contributor: mrsieve
- Ticket: SF-103
- AI Tool: Google Antigravity CLI
- AI Model: Gemini Helium (High)
- Goal: Implement Database and User Foundation (UserRole Enum, additive users migration with role index, avatar, and is_active, User model updates with mass-assignment protection, UserFactory role/state helpers, environment-restricted idempotent DemoDataSeeder for five demo accounts, isolated SQLite test verification, automated tests, and documentation updates).
- Prompt: Approved plan to implement SF-103 only: record SF-102 as merged into main without fabricating approvals; keep SF-103 as Ready for Review; create a new additive migration preserving existing migrations and records; add an index on users.role and use QA as display label; exclude role and is_active from User::$fillable; use explicit trusted assignments and secure password hashing in DemoDataSeeder restricted to local and testing environments; prevent duplicates and never overwrite existing records; run tests on isolated SQLite first, then verify sprintflow database and run non-destructive migrate and db:seed; run php artisan test, php vendor/bin/pint --test, and npm run build; update README.md, PROJECT-PLAN.md, and AI-LOG.md; do not change branch, commit, push, or start SF-104.
- AI Actions:
  - Created `app/Enums/UserRole.php` with all five backed string cases (`admin`, `project_manager`, `product_owner`, `developer`, `qa`), `label()` (`Admin`, `Project Manager`, `Product Owner`, `Developer`, `QA`), and `values()`.
  - Created additive migration `database/migrations/2026_12_31_000001_add_profile_fields_to_users_table.php` adding `role` (VARCHAR 50, default `developer`, indexed), `avatar` (VARCHAR 255, nullable), and `is_active` (BOOLEAN, default `true`), preserving all existing migrations.
  - Updated `app/Models/User.php`: kept `role` and `is_active` out of `$fillable` (allowing `name`, `email`, `password`, `avatar`), added `$attributes` defaults, cast `role` to `UserRole::class` and `is_active` to `boolean`, and added `hasRole()`, `scopeActive()`, and `scopeWithRole()`.
  - Updated `database/factories/UserFactory.php` with `role`, `avatar`, and `is_active` defaults plus `inactive()`, `role()`, `admin()`, `projectManager()`, `productOwner()`, `developer()`, and `qa()` states.
  - Created `database/seeders/DemoDataSeeder.php` restricted to `local` and `testing` environments, seeding the five `sprintflow.test` demo accounts with bcrypt-hashed local password, using `firstOrNew` so existing records are never duplicated or overwritten, and explicit `forceFill()` assignments.
  - Updated `database/seeders/DatabaseSeeder.php` to remove the default `test@example.com` user and invoke `DemoDataSeeder`.
  - Created `tests/Unit/UserRoleTest.php` and `tests/Feature/UserFoundationTest.php` covering isolated SQLite `:memory:` DB verification, schema/index checks, defaults/casts, password hashing and hidden attributes, unique email enforcement, mass-assignment protection, factory states, role scopes/helpers, demo account seeding, idempotency/non-overwrite behavior, and production guard.
  - Verified the local database target was `sprintflow` (`env=local`, `connection=mysql`), ran non-destructive `php artisan migrate` (batch 2), ran `php artisan db:seed` twice, and verified all five accounts, roles, active status, verified timestamps, role index, and bcrypt hashes.
  - Updated `README.md` with local development-only demo account details, updated `docs/PROJECT-PLAN.md` (SF-102 marked `[x]` with commit `3a4e1fd` and preserved review record, SF-103 marked `[R]`, Task 1 progress `2/10`, overall `2/40`), and updated `docs/AI-LOG.md`.
- Files Changed: Created `app/Enums/UserRole.php`, `database/migrations/2026_12_31_000001_add_profile_fields_to_users_table.php`, `database/seeders/DemoDataSeeder.php`, `tests/Unit/UserRoleTest.php`, and `tests/Feature/UserFoundationTest.php`. Modified `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`, `README.md`, `docs/PROJECT-PLAN.md`, and `docs/AI-LOG.md`.
- Manual Review: Pending human review and teammate PR review before marking SF-103 completed.
- Corrections or Rejected Changes: In `UserFoundationTest::test_demo_data_seeder_skips_production_environment`, calling `$this->seed(DemoDataSeeder::class)` triggered Laravel's `db:seed` production confirmation prompt before reaching `DemoDataSeeder::run()`; updated the test to invoke `$this->app->make(DemoDataSeeder::class)->run()` directly to verify the seeder's own guard. In the command sandbox, `php artisan test`, `php vendor/bin/pint --test`, and `php artisan tinker` hit sandbox filesystem restrictions (`vendor/autoload.php`, `AppData\Local\Temp`, `AppData\Roaming\PsySH`) and were executed outside the sandbox instead.
- Testing Results:
  - `npm run build`: Passed (`vite v6.4.6`, 63 modules transformed, built in `756ms`)
  - `php artisan test`: Passed (`14 passed (91 assertions)`, `0.65s`, isolated SQLite `:memory:`)
  - `php vendor/bin/pint --test`: Passed (`{"tool":"pint","result":"passed"}`)
  - `php artisan migrate`: Ran `2026_12_31_000001_add_profile_fields_to_users_table` cleanly in batch `[2]` (`20.40ms DONE`)
  - `php artisan db:seed` (executed twice): Seeded 5 accounts on first run (`245 ms`) and skipped existing records on second run (`219 ms`)
  - `php artisan migrate:status`: Confirmed all 4 migrations `[Ran]` (batches `[1]` and `[2]`)
  - Local `sprintflow` DB verification: `count=5`, `has_role_index=yes`, all 5 demo accounts (`admin@sprintflow.test`, `pm@sprintflow.test`, `po@sprintflow.test`, `dev@sprintflow.test`, `qa@sprintflow.test`) present with expected roles (`admin`, `project_manager`, `product_owner`, `developer`, `qa`), `is_active=true`, verified timestamps, bcrypt prefix (`$2y$`), and verified hash check.
- Status: Ready for Review (`[R]`)
