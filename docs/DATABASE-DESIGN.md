# SprintFlow Database Design

## 1. Database Overview

- Project Name: SprintFlow
- Repository: sprintflow-platform
- Database Engine: MySQL
- Database Name: sprintflow
- ORM: Laravel Eloquent
- Character Set: utf8mb4
- Application Timezone: Asia/Phnom_Penh

Use Laravel migrations for all database schema changes.

Use Eloquent models and relationships for database operations.

Use PHP backed Enums for fixed business values.

Use database transactions for operations involving multiple
related records.

Store timestamps consistently and display them using the
application timezone.

Never modify the database schema manually.

## 2. Database Tables

The application contains 12 business tables:

1. users
2. projects
3. project_members
4. work_items
5. board_columns
6. status_histories
7. sprints
8. bug_reports
9. time_logs
10. notifications
11. activity_logs
12. user_preferences

Laravel infrastructure tables may include:

- migrations
- sessions
- password_reset_tokens
- cache
- cache_locks
- jobs
- job_batches
- failed_jobs

Create tables progressively according to the tickets
defined in docs/PROJECT-PLAN.md.

## 3. Table Definitions

### 3.1 Users

Table: users

Purpose:

Store user accounts, authentication information and roles.

Fields:

- id: BIGINT UNSIGNED, primary key
- name: VARCHAR(255)
- email: VARCHAR(255), unique
- email_verified_at: TIMESTAMP, nullable
- password: VARCHAR(255)
- role: VARCHAR(50)
- avatar: VARCHAR(255), nullable
- is_active: BOOLEAN, default true
- remember_token: VARCHAR(100), nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Supported roles:

- admin
- project_manager
- product_owner
- developer
- qa

Rules:

- Email addresses must be unique.
- Passwords must be hashed using Laravel Hash.
- Inactive users cannot log in.
- Users cannot assign privileged roles to themselves.
- Only Admin can manage global user roles.
- Support valid email providers.
- Google OAuth is not required.

Relationships:

- A user belongs to many projects.
- A user can manage multiple projects.
- A user can report multiple work items.
- A user can be assigned multiple work items.
- A user can create multiple time logs.
- A user can receive multiple notifications.
- A user has one preference record.

### 3.2 Projects

Table: projects

Purpose:

Store project information, project profiles and project status.

Fields:

- id: BIGINT UNSIGNED, primary key
- key: VARCHAR(20), unique
- name: VARCHAR(255)
- objective: TEXT
- description: TEXT, nullable
- manager_id: foreign key to users
- product_owner_id: foreign key to users, nullable
- created_by: foreign key to users
- team_size: UNSIGNED INTEGER
- duration_weeks: UNSIGNED INTEGER
- start_date: DATE, nullable
- end_date: DATE, nullable
- has_external_customer: BOOLEAN, default false
- requires_contract: BOOLEAN, default false
- criticality: VARCHAR(30)
- suggested_profile: VARCHAR(30)
- profile: VARCHAR(30)
- profile_override_reason: TEXT, nullable
- status: VARCHAR(30), default draft
- activated_at: TIMESTAMP, nullable
- next_item_number: UNSIGNED INTEGER, default 1
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Supported profiles:

- formal
- standard
- lite

Supported statuses:

- draft
- active

Supported criticality levels:

- low
- medium
- high

Profile recommendation rules:

Formal:

Suggest Formal when any of the following conditions is true:

- The project has an external customer.
- The project requires a contract.
- The project has high criticality.

Lite:

Suggest Lite when all of the following conditions are true:

- No Formal condition applies.
- Team size is 3 or fewer.
- Project duration is 6 weeks or fewer.

Standard:

Suggest Standard for all remaining projects.

Rules:

- Project keys must be unique.
- Project objectives are required.
- Team size must be greater than zero.
- Project duration must be greater than zero.
- Use duration_weeks for profile recommendations.
- Keep project dates consistent with the planned duration.
- New projects start as Draft.
- Only Admin and Project Manager can create projects.
- Project Managers can accept or override suggested profiles.
- Store both suggested and selected profiles.
- Validate required information before activation.
- Lite projects cannot use sprint functionality.

Relationships:

- A project belongs to a project manager.
- A project can have a product owner.
- A project belongs to a creator.
- A project has many members.
- A project has many work items.
- A project has many board columns.
- A project has many sprints.
- A project has many activity logs.

### 3.3 Project Members

Table: project_members

Purpose:

Manage relationships between projects and users.

Fields:

- id: BIGINT UNSIGNED, primary key
- project_id: foreign key to projects
- user_id: foreign key to users
- added_by: foreign key to users, nullable
- joined_at: TIMESTAMP
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Constraints:

- Unique combination of project_id and user_id.
- Prevent duplicate project memberships.

Rules:

- Developers and QA can only access assigned projects.
- Project members must exist in the users table.
- Only authorized users can manage memberships.
- Global roles are stored in the users table.
- Validate assigned work before removing a member.
- Enforce project access using Laravel Policies.

Relationships:

- A membership belongs to a project.
- A membership belongs to a user.
- A membership can reference the user who added the member.

### 3.4 Work Items

Table: work_items

Purpose:

Store Epics, Stories, Tasks and Bugs in a unified structure.

Fields:

- id: BIGINT UNSIGNED, primary key
- project_id: foreign key to projects
- sprint_id: foreign key to sprints, nullable
- parent_id: foreign key to work_items, nullable
- item_number: UNSIGNED INTEGER
- item_key: VARCHAR(40), unique
- title: VARCHAR(255)
- description: LONGTEXT, nullable
- acceptance_criteria: LONGTEXT, nullable
- story_points: UNSIGNED INTEGER, default 0
- estimated_minutes: UNSIGNED INTEGER, nullable
- type: VARCHAR(30)
- priority: VARCHAR(30)
- status: VARCHAR(30), default todo
- assignee_id: foreign key to users, nullable
- reporter_id: foreign key to users
- due_date: DATE, nullable
- backlog_position: UNSIGNED INTEGER, nullable
- board_position: UNSIGNED INTEGER, default 0
- is_blocked: BOOLEAN, default false
- blocked_reason: TEXT, nullable
- blocked_owner_id: foreign key to users, nullable
- blocked_at: TIMESTAMP, nullable
- started_at: TIMESTAMP, nullable
- done_at: TIMESTAMP, nullable
- status_changed_at: TIMESTAMP
- reopened_count: UNSIGNED INTEGER, default 0
- created_at: TIMESTAMP
- updated_at: TIMESTAMP
- deleted_at: TIMESTAMP, nullable

Supported work item types:

- epic
- story
- task
- bug

Supported priorities:

- low
- medium
- high
- urgent

Supported statuses:

- todo
- in_progress
- review
- done

Work item key examples:

- WEB-1
- WEB-2
- WEB-3
- MOB-1
- MOB-2

Rules:

- Every work item belongs to one project.
- Work item keys must be unique.
- Item numbers must be unique within a project.
- Generate new item numbers safely using transactions.
- Parent items must be Epics in the same project.
- Prevent circular parent relationships.
- Assignees must be eligible project members.
- Sprint assignments must belong to the same project.
- Preserve ordering after refreshing the page.
- Prevent unauthorized work item modifications.
- Story points cannot be negative.
- Estimated minutes cannot be negative.
- Initialize status_changed_at when creating a work item.
- Use soft deletion to preserve historical records.

Story points:

- Represent estimated work complexity.
- Used for sprint planning and capacity validation.

Estimated minutes:

- Represent estimated working time.
- Used for Time Tracking calculations.

Keep story points and estimated working time separate.

Add the sprint_id foreign key after the sprints table
has been created.

Relationships:

- A work item belongs to a project.
- A work item optionally belongs to a sprint.
- A work item optionally belongs to a parent Epic.
- An Epic can contain multiple work items.
- A work item belongs to a reporter.
- A work item optionally belongs to an assignee.
- A work item has many status histories.
- A work item has many time logs.
- A bug work item has one bug report.
- A work item can be referenced by multiple bug reports.

### 3.5 Board Columns

Table: board_columns

Purpose:

Store Kanban board configuration and WIP limits.

Fields:

- id: BIGINT UNSIGNED, primary key
- project_id: foreign key to projects
- name: VARCHAR(100)
- status: VARCHAR(30)
- position: UNSIGNED INTEGER
- wip_limit: UNSIGNED INTEGER, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Default board columns:

1. To Do
2. In Progress
3. Review
4. Done

Suggested default WIP limits:

- To Do: Unlimited
- In Progress: 5
- Review: 3
- Done: Unlimited

Use null to represent unlimited capacity.

Rules:

- Every project has its own board configuration.
- WIP limits must be configurable.
- Display warnings when limits are exceeded.
- Allow card movement when limits are exceeded.
- Include exceeded limits in the Attention Feed.

Constraints:

- Unique combination of project_id and status.
- Unique combination of project_id and position.

Relationships:

- A board column belongs to a project.
- Work items are grouped by project and status.

### 3.6 Status Histories

Table: status_histories

Purpose:

Record every actual work item status transition.

Fields:

- id: BIGINT UNSIGNED, primary key
- work_item_id: foreign key to work_items
- from_status: VARCHAR(30)
- to_status: VARCHAR(30)
- changed_by: foreign key to users
- changed_at: TIMESTAMP
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Rules:

- Record every actual status transition.
- Preserve transition history.
- Store the user responsible for each change.
- Store the transition timestamp.
- Do not create history records for same-column reordering.
- Save status changes and history in one transaction.

Status timestamp behavior:

- Set started_at when first entering In Progress.
- Preserve the original started_at value.
- Set done_at when entering Done.
- Clear done_at when leaving Done.
- Increment reopened_count when leaving Done.
- Update status_changed_at after every status change.

Working-day calculations:

- Count Monday through Friday.
- Exclude Saturday and Sunday.
- Use a shared WorkingDayService.
- Calculate current status age dynamically.
- Calculate blocked duration dynamically.

Relationships:

- A status history belongs to a work item.
- A status history belongs to the user who changed the status.

### 3.7 Sprints

Table: sprints

Purpose:

Store sprint planning, capacity and lifecycle information.

Fields:

- id: BIGINT UNSIGNED, primary key
- project_id: foreign key to projects
- name: VARCHAR(255)
- goal: TEXT, nullable
- start_date: DATE
- end_date: DATE
- capacity_points: UNSIGNED INTEGER
- capacity_note: TEXT, nullable
- status: VARCHAR(30), default planned
- created_by: foreign key to users
- started_at: TIMESTAMP, nullable
- completed_at: TIMESTAMP, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Supported statuses:

- planned
- active
- completed

Rules:

- Only Admin and Project Manager can create sprints.
- New sprints start as Planned.
- Only one Active sprint is allowed per project.
- Sprint dates cannot overlap within the same project.
- Start date must not be after end date.
- Lite projects cannot have sprints.
- Completed sprints are read-only.
- Only Planned sprints can be deleted.
- Sprint capacity is measured in story points.

Sprint capacity:

- Calculate total story points from assigned sprint items.
- Compare total story points with capacity_points.
- Display remaining or exceeded capacity.
- Require a capacity note when total points exceed capacity.

Sprint start checklist:

- Project supports sprints.
- Sprint status is Planned.
- Sprint goal is provided.
- Work items have valid assignees.
- Capacity information is available.
- No other Active sprint exists.
- Capacity exception note is provided when required.

Sprint completion:

- Identify all unfinished work items.
- Require a destination for each unfinished item.
- Move unfinished items to the backlog or next planned sprint.
- Preserve completed work items in the completed sprint.
- Record completed_at.
- Update sprint status to Completed.

Sprint deletion:

- Allow deletion only for Planned sprints.
- Return related work items to the top of the backlog.
- Preserve deterministic ordering.
- Never delete associated work items.

Use transactions and project-level locking where necessary
to prevent conflicting sprint operations.

Relationships:

- A sprint belongs to a project.
- A sprint belongs to a creator.
- A sprint has many work items.

### 3.8 Bug Reports

Table: bug_reports

Purpose:

Store additional information for work items of type Bug.

Fields:

- id: BIGINT UNSIGNED, primary key
- work_item_id: foreign key to work_items, unique
- related_item_id: foreign key to work_items, nullable
- severity: VARCHAR(10)
- environment: VARCHAR(30)
- steps_to_reproduce: LONGTEXT
- expected_result: TEXT
- actual_result: TEXT
- related_developer_id: foreign key to users, nullable
- needs_triage: BOOLEAN, default false
- planning_due_at: TIMESTAMP, nullable
- planned_at: TIMESTAMP, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Supported severity levels:

- s1: Critical
- s2: Major
- s3: Minor
- s4: Low

Supported environments:

- staging
- user_testing
- production

Bug title, description, reporter, priority and status
are stored in the associated work_items record.

S1 Critical:

- Mark the work item as urgent.
- Add it to the active sprint when available.
- Otherwise place it at the top of the backlog.
- Notify the Project Manager.
- Notify the Product Owner.
- Notify the developer responsible for the related item.
- Include unresolved S1 bugs in the Attention Feed.

S2 Major:

- Notify the Project Manager.
- Notify the Product Owner.
- Set a planning deadline within one working day.
- Record when planning is completed.

S3 Minor and S4 Low:

- Place the bug at the top of the backlog.
- Mark the bug as Needs Triage.

Rules:

- Only work items of type bug can have bug reports.
- Each bug work item has one bug report.
- Prevent duplicate bug report records.
- Related work items must belong to the same project.
- A bug cannot reference itself as its related item.
- Identify the responsible developer from the related item.
- Keep any stored developer reference consistent.
- Display notification recipients before submission.
- Ensure notification previews match actual delivery.
- Validate related users against project permissions.

Relationships:

- A bug report belongs to a bug work item.
- A bug report can reference a related work item.
- A bug report can reference a related developer.

### 3.9 Time Logs

Table: time_logs

Purpose:

Store actual working time recorded by users.

Fields:

- id: BIGINT UNSIGNED, primary key
- work_item_id: foreign key to work_items
- user_id: foreign key to users
- work_date: DATE
- duration_minutes: UNSIGNED INTEGER
- description: TEXT, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Rules:

- Duration must be greater than zero.
- Store durations as integer minutes.
- Users must have permission to access the work item.
- Users can manage their own permitted time logs.
- Prevent unauthorized modifications.
- Calculate actual working time from saved time logs.
- Derive the project through the related work item.

Supported calculations:

- Daily logged time
- Weekly logged time
- Total project time
- Total work item time
- Estimated working time
- Actual working time
- Remaining working time
- Exceeded working time

Calculation rules:

- Actual time = Sum of duration_minutes.
- Estimated time = Work item estimated_minutes.
- Remaining time = Maximum of estimated minus actual and zero.
- Exceeded time = Maximum of actual minus estimated and zero.
- Display unestimated items separately.

Display examples:

- 30m
- 1h
- 2h 30m
- 8h 15m

Relationships:

- A time log belongs to a user.
- A time log belongs to a work item.
- The project is accessible through the work item.

### 3.10 Notifications

Table: notifications

Purpose:

Store Laravel database notifications.

Use Laravel's standard database notification structure.

Fields:

- id: UUID, primary key
- type: VARCHAR(255)
- notifiable_type: VARCHAR(255)
- notifiable_id: BIGINT UNSIGNED
- data: TEXT
- read_at: TIMESTAMP, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Required notification types:

- Critical bug reported
- Major bug reported

Rules:

- Users can only access their own notifications.
- Support unread notification counts.
- Support marking notifications as read.
- Support marking all notifications as read.
- Prevent duplicate recipients.
- Validate authorization when opening notification links.
- Never expose unauthorized project information.

Use Laravel Notifications for notification delivery.

Database notifications must work without external
email services.

### 3.11 Activity Logs

Table: activity_logs

Purpose:

Store application activities for dashboard history.

Fields:

- id: BIGINT UNSIGNED, primary key
- project_id: foreign key to projects, nullable
- user_id: foreign key to users, nullable
- action: VARCHAR(100)
- subject_type: VARCHAR(255), nullable
- subject_id: BIGINT UNSIGNED, nullable
- description: TEXT
- metadata: JSON, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Supported activities:

- project_created
- project_updated
- project_activated
- member_added
- member_removed
- work_item_created
- work_item_updated
- work_item_moved
- work_item_blocked
- work_item_unblocked
- sprint_created
- sprint_started
- sprint_completed
- bug_reported
- time_logged

Rules:

- Generate records from actual application activities.
- Display authorized activities on the dashboard.
- Preserve relevant historical information.
- Never store passwords or sensitive credentials.
- Do not store AI development sessions in this table.

Relationships:

- An activity can belong to a project.
- An activity can belong to a user.
- An activity can reference an application record.

### 3.12 User Preferences

Table: user_preferences

Purpose:

Store individual application preferences.

Fields:

- id: BIGINT UNSIGNED, primary key
- user_id: foreign key to users, unique
- notification_preferences: JSON, nullable
- created_at: TIMESTAMP
- updated_at: TIMESTAMP

Rules:

- Each user can have one preference record.
- Users can update their own preferences.
- Optional preferences must not disable mandatory
  assignment notifications.
- Provide sensible default preferences.

Relationships:

- A preference record belongs to one user.

## 4. Eloquent Models

Create the following models when required:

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

Use Laravel's existing database notification model.

Define appropriate relationships using:

- hasOne
- hasMany
- belongsTo
- belongsToMany
- morphTo
- morphMany

Use Eloquent casts for:

- Boolean values
- Date fields
- DateTime fields
- JSON attributes
- PHP Enums

Apply mass assignment protection.

Use eager loading to prevent N+1 queries.

Use query scopes where appropriate.

## 5. PHP Enums

Create PHP backed Enums for fixed business values.

### UserRole

- Admin
- ProjectManager
- ProductOwner
- Developer
- QA

### ProjectProfile

- Formal
- Standard
- Lite

### ProjectStatus

- Draft
- Active

### ProjectCriticality

- Low
- Medium
- High

### WorkItemType

- Epic
- Story
- Task
- Bug

### WorkItemPriority

- Low
- Medium
- High
- Urgent

### WorkItemStatus

- Todo
- InProgress
- Review
- Done

### SprintStatus

- Planned
- Active
- Completed

### BugSeverity

- S1
- S2
- S3
- S4

### BugEnvironment

- Staging
- UserTesting
- Production

Use consistent lowercase database values.

Use snake_case for database values containing multiple words.

Provide readable labels for the user interface.

Avoid duplicating Enum values across controllers and views.

## 6. Business Logic Services

Use dedicated service classes where appropriate.

### ProjectProfileService

- Evaluate project information.
- Recommend Formal, Standard or Lite.
- Explain recommendation reasons.
- Handle authorized profile overrides.

### ProjectActivationService

- Validate project activation requirements.
- Transition Draft projects to Active.
- Record activation timestamps.

### WorkItemKeyService

- Generate unique work item keys.
- Manage project-specific item numbering.
- Prevent duplicate item keys.

### BacklogOrderingService

- Reorder backlog items.
- Preserve saved positions.
- Move items to the top of the backlog.
- Prevent cross-project ordering changes.

### BoardTransitionService

- Validate status transitions.
- Update work item status.
- Update timestamps.
- Record status history.
- Manage reopened_count.
- Persist card positions.

### WorkingDayService

- Calculate working-day card age.
- Calculate blocked working days.
- Calculate S2 planning deadlines.
- Exclude Saturday and Sunday.
- Use consistent timezone handling.

### WipLimitService

- Calculate column item counts.
- Compare counts with WIP limits.
- Identify exceeded limits.
- Generate warning information.

### SprintService

- Validate sprint dates.
- Prevent overlapping sprint schedules.
- Calculate total story points.
- Compare workload with capacity_points.
- Validate sprint start requirements.
- Start sprints.
- Complete sprints.
- Delete planned sprints.
- Handle unfinished work items.

### BugRoutingService

- Apply severity rules.
- Determine bug destinations.
- Identify related work items.
- Identify responsible developers.
- Calculate planning deadlines.
- Determine notification recipients.
- Generate notification previews.

### AttentionFeedService

- Find items blocked for more than 3 working days.
- Find exceeded WIP limits.
- Find unresolved S1 bugs.
- Apply project access restrictions.
- Exclude resolved conditions.

### TimeTrackingService

- Record working time.
- Calculate logged time.
- Compare estimated and actual working time.
- Calculate daily and weekly summaries.
- Calculate remaining and exceeded time.

### DashboardService

- Calculate authorized project statistics.
- Calculate work item statistics.
- Calculate sprint progress.
- Calculate project progress.
- Retrieve recent activities.
- Retrieve Attention Feed previews.
- Retrieve Time Tracking summaries.

Keep controllers thin.

Avoid implementing business logic directly inside
Blade templates.

## 7. Database Indexes and Performance

Create indexes for frequently queried columns.

### Projects

- Unique index on key
- manager_id
- product_owner_id
- status
- profile

### Project Members

- Unique index on project_id and user_id
- user_id

### Work Items

- Unique index on item_key
- Unique index on project_id and item_number
- project_id and status
- project_id and type
- project_id and assignee_id
- project_id and backlog_position
- project_id and status and board_position
- sprint_id
- parent_id
- is_blocked and blocked_at
- status_changed_at

### Board Columns

- Unique index on project_id and status
- Unique index on project_id and position

### Status Histories

- work_item_id and changed_at

### Sprints

- project_id and status
- project_id and start_date
- project_id and end_date

### Bug Reports

- Unique index on work_item_id
- related_item_id
- severity
- planning_due_at

### Time Logs

- user_id and work_date
- work_item_id and work_date

### Activity Logs

- project_id and created_at
- user_id and created_at

Performance requirements:

- Use eager loading with with().
- Use withCount() for related record counts.
- Use database aggregate functions where appropriate.
- Paginate large datasets.
- Avoid loading unnecessary records.
- Avoid N+1 queries.
- Avoid unnecessary indexes.
- Avoid duplicating existing foreign key indexes.

## 8. Factories and Seeders

Create:

- UserFactory
- ProjectFactory
- WorkItemFactory
- SprintFactory
- BugReportFactory
- TimeLogFactory
- DemoDataSeeder
- DatabaseSeeder

### 8.1 Demo User Accounts

Provide five development-only demonstration users.

Use the sprintflow.test domain for demonstration accounts.

| Name | Role | Email |
|------|------|-------|
| Alex Morgan | Admin | admin@sprintflow.test |
| Daniel Wilson | Project Manager | pm@sprintflow.test |
| Sophia Carter | Product Owner | po@sprintflow.test |
| Ethan Parker | Developer | dev@sprintflow.test |
| Olivia Davis | QA | qa@sprintflow.test |

Default local demonstration password:

SprintFlow@123

Authentication requirements:

- Use Laravel email and password authentication.
- Hash all passwords using Laravel Hash.
- Never store plain text passwords in the database.
- Allow demonstration users to sign in locally.
- Require no real Gmail accounts for demonstration.
- Require no Google OAuth configuration.
- Never send real emails to demonstration addresses.
- Document local demonstration credentials in README.md.
- Never enable predictable demo accounts in production.
- Restrict DemoDataSeeder to local and testing environments.

### 8.2 Real User Accounts

Support valid email addresses from standard email providers.

Examples:

- Gmail
- Outlook
- Yahoo
- Custom email domains

Users authenticate using their SprintFlow account password.

Never request or store a user's external email password.

Public registration requires approval before implementation.

If public registration is enabled:

- Validate email addresses.
- Require unique email addresses.
- Require password confirmation.
- Hash passwords.
- Assign a safe default role.
- Prevent automatic access to private projects.
- Prevent users from selecting privileged roles.

### 8.3 Demonstration Projects

Create realistic demonstration projects.

Project 1:

- Name: Website Redesign
- Key: WEB
- Profile: Standard
- Team Size: 5
- Duration: 8 weeks
- Criticality: Medium
- External Customer: No
- Contract: No
- Status: Active

Project 2:

- Name: Mobile Banking Application
- Key: MOB
- Profile: Formal
- Team Size: 5
- Duration: 12 weeks
- Criticality: High
- External Customer: Yes
- Contract: Yes
- Status: Active

Project 3:

- Name: Student Portfolio
- Key: PORT
- Profile: Lite
- Team Size: 3
- Duration: 4 weeks
- Criticality: Low
- External Customer: No
- Contract: No
- Status: Active

Project 4:

- Name: Customer Support Portal
- Key: CSP
- Profile: Standard
- Team Size: 4
- Duration: 8 weeks
- Criticality: Medium
- External Customer: No
- Contract: No
- Status: Draft

Provide an appropriate objective for each project.

Ensure demonstration projects follow profile recommendation
rules and project membership permissions.

### 8.4 Demonstration Work Items

Generate realistic sample work items including:

- Epics
- Stories
- Tasks
- Bugs

Include examples of:

- Acceptance criteria
- Different story point values
- Estimated working time
- Low priority items
- Medium priority items
- High priority items
- Urgent items
- Assigned items
- Unassigned items
- Completed items
- Reopened items
- Blocked items
- Overdue items

Provide meaningful titles and descriptions.

Avoid Lorem Ipsum content.

### 8.5 Demonstration Board Data

Generate work items across all four board columns.

Include:

- To Do items
- In Progress items
- Review items
- Done items
- Exceeded WIP limit examples
- Blocked item examples
- Status history examples
- Working-day card age examples

### 8.6 Demonstration Sprint Data

Generate:

- Planned sprints
- Active sprints
- Completed sprints

Ensure:

- Sprint dates do not overlap.
- Each project has at most one Active sprint.
- Lite projects contain no sprints.
- Sprint capacity is measured in story points.
- Sprint items contain realistic story points.
- Completed sprints contain consistent historical data.

### 8.7 Demonstration Bug Data

Generate examples of:

- S1 Critical bugs
- S2 Major bugs
- S3 Minor bugs
- S4 Low bugs
- Bugs requiring triage
- Bugs awaiting planning
- Resolved bugs

Include different environments:

- Staging
- User Testing
- Production

Associate bugs with relevant work items.

Generate appropriate database notifications.

### 8.8 Demonstration Attention Feed

Provide realistic examples of:

- Items blocked for more than 3 working days.
- Exceeded WIP limits.
- Unresolved S1 bugs.

Calculate Attention Feed results from actual database records.

Do not hardcode attention cards.

### 8.9 Demonstration Time Tracking

Generate time logs containing:

- Different work dates
- Different users
- Different projects
- Different work items
- Work completed within estimated time
- Work exceeding estimated time
- Work with remaining estimated time

Use realistic durations and descriptions.

Calculate summary values from saved time logs.

### 8.10 Seeder Requirements

- Use Laravel factories and seeders.
- Keep demonstration data internally consistent.
- Respect foreign key constraints.
- Use relative dates for time-sensitive examples.
- Prevent duplicate demonstration accounts.
- Avoid accidental duplicate records when reseeding.
- Support a clean database installation.
- Never overwrite real user data.

The following command must provide a working demonstration
in a disposable local development database:

php artisan migrate:fresh --seed

Never execute this command automatically without approval.

## 9. Database Safety

### 9.1 Migration Rules

- Use Laravel migrations for every schema change.
- Create foreign keys in the correct dependency order.
- Preserve existing application data.
- Use appropriate deletion behavior.
- Avoid modifying previously deployed migrations.
- Create new migrations for changes to deployed schemas.

### 9.2 Destructive Operations

Never execute destructive database operations without
explicit user approval.

Restricted commands include:

- php artisan migrate:fresh
- php artisan migrate:reset
- php artisan migrate:refresh
- DROP DATABASE
- DROP TABLE
- TRUNCATE TABLE

Never delete real user information during development
or automated testing.

### 9.3 Environment Security

- Keep database credentials inside .env.
- Never commit .env to Git.
- Maintain .env.example with safe placeholder values.
- Never expose database passwords in documentation.
- Never expose production credentials.
- Use a separate testing database.
- Disable application debug mode in production.

### 9.4 Data Integrity

- Enforce foreign key constraints.
- Enforce unique constraints.
- Validate submitted information.
- Prevent unauthorized cross-project relationships.
- Prevent duplicate project memberships.
- Prevent invalid sprint assignments.
- Prevent negative story points.
- Prevent negative time durations.
- Preserve required historical records.
- Use transactions for related database operations.
- Apply authorization before database modifications.

## 10. Calculated Information

Calculate the following values dynamically:

- Total projects
- Active projects
- Total work items
- Assigned work items
- Completed work items
- Open bugs
- Critical bugs
- Blocked work items
- Project progress
- Sprint progress
- Total sprint story points
- Remaining sprint capacity
- Exceeded sprint capacity
- Working-day card age
- Working-day blocked age
- WIP warnings
- Attention Feed results
- Daily logged time
- Weekly logged time
- Total logged time
- Remaining estimated time
- Exceeded estimated time

Do not store unnecessary duplicate calculated values.

Do not display hardcoded dashboard statistics.

Use efficient database queries and aggregate functions.

## 11. Database Testing

Implement automated tests covering the following areas.

### Authentication

- User account creation
- Password hashing
- Valid login
- Invalid login
- Inactive user rejection
- Logout

### Authorization

- Admin permissions
- Project Manager permissions
- Product Owner permissions
- Developer project restrictions
- QA project restrictions
- Unauthorized resource access

### Projects

- Unique project keys
- Project objective validation
- Project duration validation
- Formal recommendation
- Lite recommendation
- Standard recommendation
- Profile override
- Project activation
- Lite sprint restrictions

### Backlog

- Work item creation
- Work item editing
- Work item deletion
- Acceptance criteria
- Story point validation
- Epic relationships
- Saved backlog ordering
- Cross-project protection

### Kanban Board

- Status transitions
- Status history
- WIP warnings
- Started timestamps
- Completed timestamps
- Reopened counter
- Working-day calculations
- Blocked information

### Sprints

- Sprint creation
- Date overlap validation
- Single Active sprint restriction
- Story point capacity validation
- Capacity exception notes
- Sprint start checklist
- Sprint completion
- Unfinished item movement
- Planned sprint deletion
- Completed sprint protection

### Bug Reports

- Bug environment validation
- Related work item validation
- S1 routing
- S2 planning deadline
- S3 triage
- S4 triage
- Notification recipients
- Notification preview accuracy

### Attention Feed

- Blocked item detection
- WIP warning detection
- Open S1 bug detection
- Resolved condition removal
- Project authorization

### Time Tracking

- Time log creation
- Time log editing
- Time log deletion
- Duration validation
- Estimated time calculations
- Actual time calculations
- Unauthorized modification prevention

The final project must contain at least 25 meaningful
automated tests.

Test all required business rules.

All automated tests must use an isolated testing database.

## 12. Entity Relationship Diagram

Create an accurate Entity Relationship Diagram during
Ticket SF-409.

The ERD must match the final implemented migrations.

Include:

- Table names
- Primary keys
- Foreign keys
- Important fields
- One-to-one relationships
- One-to-many relationships
- Many-to-many relationships

Document the ERD in the project documentation.

## 13. Final Database Checklist

- [ ] Database connection configured
- [ ] All migrations created
- [ ] Required tables created
- [ ] Foreign keys implemented
- [ ] Unique constraints implemented
- [ ] Appropriate indexes implemented
- [ ] Eloquent relationships implemented
- [ ] PHP Enums implemented
- [ ] Authorization enforced
- [ ] Factories implemented
- [ ] Seeders implemented
- [ ] Five demonstration accounts available
- [ ] All project profiles represented
- [ ] Backlog ordering persists
- [ ] Status history persists
- [ ] Sprint capacity uses story points
- [ ] Sprint rules enforced
- [ ] Bug severity rules enforced
- [ ] Laravel notifications implemented
- [ ] Attention Feed calculations verified
- [ ] Time Tracking calculations verified
- [ ] Automated tests passing
- [ ] No sensitive credentials committed
- [ ] Database ERD completed
- [ ] Fresh installation verified
