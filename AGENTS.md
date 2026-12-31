# SprintFlow Agent Instructions

## 1. Project Information

- Project Name: SprintFlow
- Repository: sprintflow-platform
- Type: Agile Project Management System
- Development Plan: 4 Tasks and 40 Tickets
- AI Tool: Google Antigravity CLI

## 2. Required Documents

Before starting any development session, read:

- AGENTS.md
- docs/REQUIREMENTS.md
- docs/DATABASE-DESIGN.md
- docs/UI-DESIGN.md
- docs/PROJECT-PLAN.md
- docs/AI-LOG.md

Inspect the existing source code and Git history before
making changes.

Identify completed tickets and remaining work.

## 3. Technology Stack

### Backend

- Laravel using the version required by the instructor
- PHP
- MySQL
- Laravel Eloquent ORM
- Laravel Policies
- Laravel Form Requests
- Laravel Notifications
- PHP Enums
- Laravel Factories and Seeders

### Frontend

- Laravel Blade
- Tailwind CSS
- Alpine.js
- Lucide Icons
- SortableJS
- Vite
- Inter Font

Do not change the technology stack without approval.

## 4. Development Workflow

- Work on one ticket at a time.
- Follow docs/PROJECT-PLAN.md.
- Read the ticket requirements before implementation.
- Prepare an implementation plan before coding.
- Wait for approval before implementing changes.
- Implement only the requested ticket.
- Preserve existing functionality.
- Run relevant automated tests.
- Review all changes.
- Update docs/PROJECT-PLAN.md accurately.
- Record development activities in docs/AI-LOG.md.
- Provide a suggested commit message.
- Stop after completing the requested ticket.

Do not automatically continue to another ticket.

Development follows ticket dependencies and actual progress.

## 5. Coding Standards

Follow Laravel conventions and PSR-12 coding standards.

- Use meaningful class and variable names.
- Keep controllers thin.
- Use dedicated classes for business logic.
- Use Eloquent relationships.
- Use PHP Enums for fixed values.
- Use Form Requests for validation.
- Use Policies for authorization.
- Use database transactions when necessary.
- Use eager loading to prevent N+1 queries.
- Use reusable Blade components.
- Avoid duplicate code.
- Avoid unnecessary dependencies.
- Avoid hardcoded database IDs.
- Avoid unrelated modifications.

## 6. Application Structure

Use the following structure when required:

app/
    Enums/
    Http/
        Controllers/
        Requests/
    Models/
    Notifications/
    Policies/
    Services/

resources/
    css/
    js/
    views/
        auth/
        components/
        layouts/
        dashboard/
        projects/
        backlog/
        board/
        sprints/
        bugs/
        attention/
        time-tracking/
        members/
        settings/

database/
    factories/
    migrations/
    seeders/

tests/
    Feature/
    Unit/

docs/
    REQUIREMENTS.md
    DATABASE-DESIGN.md
    UI-DESIGN.md
    PROJECT-PLAN.md
    AI-LOG.md

Create directories only when needed.

## 7. UI Design Rules

Follow docs/UI-DESIGN.md.

The application must have:

- Modern SaaS design
- Dark navy sidebar
- White navigation header
- Light main background
- Blue primary buttons
- Consistent typography
- Consistent spacing
- Responsive layouts
- Reusable UI components
- Confirmation dialogs
- Toast notifications
- Clear validation messages
- Loading and empty states

Main navigation:

1. Dashboard
2. Projects
3. Backlog
4. Board
5. Sprints
6. Bug Reports
7. Attention Feed
8. Time Tracking
9. Members
10. Settings

Navigation must respect user permissions.

Hide Sprints for Lite projects.

Use real database information.

Do not display development tickets, GitHub repository
information or AI development logs inside the application.

## 8. Database Rules

Follow docs/DATABASE-DESIGN.md.

- Use Laravel migrations.
- Use appropriate foreign keys.
- Use unique constraints.
- Use appropriate indexes.
- Use factories and seeders.
- Preserve data integrity.
- Use a separate testing database.
- Never manually modify the database schema.
- Never delete existing data without approval.

Use the following model names consistently:

- User
- Project
- ProjectMember
- WorkItem
- BoardColumn
- StatusHistory
- Sprint
- BugReport
- TimeLog
- ActivityLog
- UserPreference

## 9. Authentication and Security

- Use Laravel session authentication.
- Support email and password login.
- Support secure logout.
- Hash all passwords.
- Protect authenticated routes.
- Validate all user input.
- Enforce server-side authorization.
- Use CSRF protection.
- Prevent unauthorized project access.
- Never commit the .env file.
- Maintain .env.example.

Provide five development-only demonstration accounts
using the sprintflow.test domain.

Follow the demonstration account configuration defined
in docs/DATABASE-DESIGN.md.

## 10. Testing

The application must include at least 25 meaningful
automated tests covering the assignment business rules.

Run the following commands when applicable:

php artisan test
vendor/bin/pint
npm run build

Run Laravel Pint before each pull request.

Never report successful tests unless they have actually
been executed successfully.

The human contributor must review the changes and
independently verify the tests.

## 11. Git Workflow

Use one branch per task:

- task-1: SF-102 through SF-110
- task-2: SF-201 through SF-210
- task-3: SF-301 through SF-310
- task-4: SF-401 through SF-410

Note: SF-101 was implemented, manually tested, and merged
into main prior to this task-branch workflow update.

Keep individual commits for each ticket on the task branch.

Commit messages must begin with the ticket ID.

Examples:

SF-101 chore: initialize Laravel application
SF-102 docs: configure project documentation
SF-103 feat: implement database foundation
SF-104 feat: implement authentication system
SF-205 feat: implement Kanban board
SF-401 feat: implement attention feed

Do not execute Git write operations without explicit
user approval.

This includes:

- git add
- git commit
- git push
- git merge
- git reset
- git rebase
- git tag
- Branch deletion

Never push directly to main.

Every pull request requires a teammate review before merging
into main.

## 12. Documentation Rules

Use clear and professional English.

Do not use em dash or en dash characters in:

- Application UI
- Documentation
- Comments
- Notifications
- Commit messages
- Development logs

Use a colon between dates and activity titles.

Example:

## 2026-12-31: SF-101 Laravel Application Setup

Keep documentation simple and readable.

Avoid unnecessary files, explanations and decorative elements.

## 13. AI Development Log

Maintain docs/AI-LOG.md.

Record every actual AI development session.

Each entry must include:

- Date
- Contributor
- Ticket ID
- Goal
- Prompt
- AI changes
- Human review
- Corrections
- Test results
- Status

Use actual development dates.

Never fabricate activities, contributors, test results
or approvals.

## 14. Session Recovery

When starting a new session:

1. Read all required documents.
2. Check Git status.
3. Review Git history.
4. Inspect existing implementation.
5. Identify completed tickets.
6. Identify the requested ticket.
7. Continue with approved work.

Do not recreate existing functionality.

Preserve all existing user changes.

## 15. Ticket Completion

After completing a ticket, provide:

- Ticket ID
- Implementation summary
- Files created
- Files modified
- Database changes
- Test results
- Remaining issues
- Suggested commit message
- Next recommended ticket

Wait for user instructions before committing, pushing
or starting another ticket.
