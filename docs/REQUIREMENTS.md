# SprintFlow Requirements

## 1. Project Overview

- Project Name: SprintFlow
- Repository: sprintflow-platform
- Project Type: Agile Project Management System
- Target Users: Developers, students, and IT teams
- Duration: 4 weeks
- Development Tool: Google Antigravity CLI (agy)

## 2. Goal

Build a modern, user-friendly project management web application
that allows users to organize projects, manage work items,
track progress, plan sprints, report bugs, and monitor working time.

The application must use Laravel and follow all required
assignment rules.

## 3. Functional Requirements

### A. Users and Roles

Support five user roles:

- Admin
- Project Manager (PM)
- Product Owner (PO)
- Developer
- Quality Assurance (QA)

Requirements:

- Email and password authentication.
- Login and logout.
- Role-based access control using Laravel Policies.
- Developers and QA users can only access projects they belong to.
- Only Admin and PM can create projects and sprints.
- Provide one demo account for each role.
- Google Sign-In is not required.
- Public registration is optional and requires approval.

### B. Projects

Allow authorized users to create and manage projects.

Project fields:

- Project key
- Name
- Objective
- Team size
- Duration in weeks
- External customer
- Contract
- Criticality: Low, Medium, High
- Profile: Formal, Lite, Standard
- Status: Draft, Active

Profile suggestion rules:

1. External customer, contract, or high criticality: Formal.
2. Otherwise, team size of 3 or fewer and duration of 6 weeks
   or fewer: Lite.
3. Otherwise: Standard.

The Project Manager can accept or override the suggested profile.

New projects must start as Draft.
The Project Manager can activate a project.
Lite projects must hide the Sprints page and prevent sprint operations.

### C. Backlog

Support four work item types:

- Epic
- Story
- Task
- Bug

Work item fields:

- Unique project item key
- Title
- Description
- Acceptance criteria
- Story points
- Priority
- Assignee
- Status
- Parent epic
- Sort order

Requirements:

- Create, view, and update work items.
- Associate work items with an Epic.
- Assign work items to project members.
- Support drag-and-drop ordering.
- Persist the ordering in the database.

### D. Board

Provide a Kanban board with four columns:

1. To do
2. In progress
3. Review
4. Done

Requirements:

- Drag and drop cards between columns.
- Configure a WIP limit for each column.
- Highlight columns that exceed the WIP limit.
- Save every status transition in a history table.
- Set started_at only on the first move to In progress.
- Set done_at when an item moves to Done.
- Clear done_at when an item leaves Done.
- Increment reopened_count when an item leaves Done.
- Display card age in working days, Monday to Friday.
- Support blocked cards with a reason and responsible owner.
- Display the number of working days a card has been blocked.

### E. Sprints

Sprint statuses:

- Planned
- Active
- Completed

Sprint fields:

- Name
- Goal
- Start date
- End date
- Capacity
- Status

Requirements:

- Only one active sprint per project.
- Sprint dates must not overlap within the same project.
- Add work items to a planned sprint.
- Allow starting and completing sprints.
- Show a checklist before starting a sprint.
- Check total story points against capacity.
- Display items without an assignee.
- Check whether the sprint goal is set.
- Require a note when story points exceed capacity.
- Move each unfinished item to the next sprint or backlog
  when completing a sprint.
- Completed sprints must be read-only.
- Deleting a planned sprint returns its items to the top
  of the backlog.

### F. Bug Reports

Bug report fields:

- Title
- Severity: S1, S2, S3, S4
- Environment: Staging, User Testing, Production
- Steps to reproduce
- Expected result
- Actual result
- Related work item

Bug routing rules:

- S1: Add to the active sprint and notify the PM, PO,
  and developer responsible for the related item.
- S2: Flag for PM and PO to plan within one working day.
- S3 and S4: Move to the top of the backlog and apply
  the Needs triage label.

Show notification recipients before saving a bug report.
Use Laravel Notifications.

If an S1 bug is reported without an active sprint, retain it
as an urgent backlog item and notify the responsible users.
This fallback is a proposed project decision.

### G. Extensions

The selected extensions are:

#### G.1. Attention Feed

Display warnings for:

- Items blocked for more than 3 working days.
- Board columns exceeding their WIP limits.
- Unresolved S1 bugs.

Warnings must use current database records.

#### G.2. Time Tracking

- Set estimated working time for work items.
- Allow authorized users to record actual working time.
- Show total logged time per work item.
- Compare estimated time with actual logged time.
- Validate time entries.

## 4. Application Pages

Public authentication:

- Login
- Register, only if approved

Authenticated application:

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

Notifications are accessible from the header.
Logout is accessible from the user profile menu.

Dashboard and basic account settings are supporting UI features.

## 5. Technical Requirements

- Use the Laravel version required by the class.
- MySQL database.
- Laravel Blade templates.
- Tailwind CSS.
- Alpine.js and SortableJS.
- Eloquent relationships.
- Database migrations.
- PHP Enums.
- Form Requests.
- Laravel Policies.
- Thin controllers.
- Dedicated service classes for business rules.
- Eager loading to avoid N+1 queries.
- Model factories and database seeders.
- Laravel Notifications.
- Secure authentication and authorization.
- Responsive UI.

## 6. Testing Requirements

- Provide at least 25 automated tests.
- Cover all required business rules.
- Test authentication and authorization.
- Test project profile suggestions.
- Test backlog and board behavior.
- Test sprint rules and lifecycle.
- Test bug routing and notifications.
- Test both selected extensions.
- All tests must pass.
- Run Laravel Pint before creating a pull request.

## 7. Assignment Collaboration

For submission as a group assignment:

- All actual members must use agy for real work.
- Use a project board with tickets and acceptance criteria.
- Rotate team roles weekly.
- Require teammate review before merging pull requests.
- Record at least three genuine AI sessions per member per week.
- Hold a short retrospective every week.

If developed individually, obtain instructor approval for
individual submission. Never fabricate member contributions.

## 8. Final Submission

- Complete Git repository.
- Git tag: v1.0-submission
- README.md with installation instructions and demo accounts.
- Installation instructions using five commands or fewer.
- AGENTS.md
- docs/AI-LOG.md
- Database diagram (ERD).
- At least 25 passing automated tests.
- Final demonstration: 10 minutes.
- Questions and answers: 5 minutes.
- Individual peer evaluation for group submission.

## 9. Scope Restrictions

Do not add unapproved features such as:

- Payment systems
- AI chatbots
- Real-time messaging
- Video meetings
- GitHub integrations
- Slack integrations
- Additional extensions

Prioritize the required assignment features.
