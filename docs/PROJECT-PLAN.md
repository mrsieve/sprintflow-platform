# SprintFlow Project Plan

## 1. Project Information

- Project Name: SprintFlow
- Repository: sprintflow-platform
- Development Tool: Google Antigravity CLI
- Duration: 4 Weeks
- Total Tasks: 4
- Total Tickets: 40
- Ticket Prefix: SF

## 2. Project Progress

| Task | Description | Progress |
|------|-------------|----------|
| Task 1 | Foundation and Project Management | 10/10 |
| Task 2 | Backlog and Kanban Board | 10/10 |
| Task 3 | Sprint and Bug Management | 0/10 |
| Task 4 | Extensions and Final Delivery | 0/10 |

Overall Progress: 20/40

## 3. Ticket Status

- [ ] Pending
- [~] In Progress
- [R] Ready for Review
- [x] Completed

Update ticket status and project progress after
verified completion.

Work on one ticket per development session.

Follow ticket dependencies and actual development progress.

# Task 1: Foundation and Project Management

Total Tickets: 10

## [x] SF-101: Laravel Project Setup

- Implemented, manually tested, and merged into main (commit `53ef0fa`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Initialize the Laravel application.
- Preserve existing documentation and Git history.
- Configure MySQL.
- Configure Tailwind CSS and Vite.
- Install required frontend dependencies.
- Configure application name and timezone.

Acceptance Criteria:

- Laravel runs successfully.
- Database connection works.
- Frontend assets compile.
- Existing documentation is preserved.

## [x] SF-102: Project Configuration

- Merged into main (commit `3a4e1fd`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Review project documentation.
- Configure coding standards.
- Configure Git ignore rules.
- Prepare README.md.
- Verify application structure.

Acceptance Criteria:

- Project configuration is complete.
- Documentation is consistent.
- Sensitive files are excluded from Git.

## [x] SF-103: Database and User Foundation

- Merged into main (commit `32ffc59`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Configure users migration.
- Create UserRole Enum.
- Implement five user roles.
- Create UserFactory.
- Create demonstration accounts.
- Configure the testing database.

Acceptance Criteria:

- Database migrations succeed.
- All five roles are available.
- Demonstration accounts can be seeded.
- Passwords are securely hashed.

## [x] SF-104: Authentication

- Merged into main (commit `93facf9`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement login and logout.
- Implement remember me.
- Implement authentication middleware.
- Create the login interface.
- Implement password visibility toggle.
- Implement validation messages.

Acceptance Criteria:

- Valid users can log in.
- Invalid credentials are rejected.
- Users can log out securely.
- Protected routes require authentication.

## [x] SF-105: Roles and Permissions

- Merged into main (commit `3c5ca3b`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create project and membership database foundation.
- Implement Laravel Policies.
- Implement role-based permissions.
- Implement project membership restrictions.
- Add authorization tests.

Acceptance Criteria:

- Admin and Project Manager can create projects.
- Developer and QA only access assigned projects.
- Unauthorized requests are rejected.

## [x] SF-106: Application Layout and Dashboard

- Merged into main (commit `3a5bb4d`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create reusable Blade layouts.
- Create dark navy sidebar.
- Create top navigation header.
- Create reusable UI components.
- Create dashboard foundation.
- Implement responsive navigation.

Acceptance Criteria:

- Application layout follows UI-DESIGN.md.
- Navigation works correctly.
- Dashboard respects user permissions.
- Mobile navigation is functional.

## [x] SF-107: Project Management

- Merged into main (commit `287a3e4`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement project creation.
- Implement project listing.
- Implement project details.
- Implement project editing.
- Support project key, name and objective.
- Support team size and duration.
- Implement search and filtering.

Acceptance Criteria:

- Authorized users can manage projects.
- New projects start as Draft.
- Project keys are unique.
- Project information persists correctly.

## [x] SF-108: Project Profile Recommendation

- Merged into main (commit `fcd3094`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement Formal profile rules.
- Implement Standard profile rules.
- Implement Lite profile rules.
- Create ProjectProfileService.
- Display suggested profiles.
- Allow authorized profile overrides.

Acceptance Criteria:

- Profile recommendations follow assignment rules.
- Formal conditions take priority.
- Suggested and selected profiles are stored.
- Recommendation tests pass.

## [x] SF-109: Project Activation and Members

- Merged into main (commit `185ca78`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement Draft to Active transition.
- Implement project member management.
- Add and remove permitted members.
- Create Members page.
- Hide Sprints for Lite projects.

Acceptance Criteria:

- Valid projects can be activated.
- Project memberships are enforced.
- Lite projects hide sprint functionality.

## [x] SF-110: Task 1 Testing and Review

- Merged into main (commit `1a56adc`).
- PR #10 review history: `sall-coder` commented and `bolphanny` approved.

- Review authentication.
- Review permissions.
- Review project management.
- Review profile recommendations.
- Fix confirmed issues.
- Run regression tests.

Acceptance Criteria:

- Task 1 functionality works correctly.
- Existing tests pass.
- Production build succeeds.

# Task 2: Backlog and Kanban Board

Total Tickets: 10

## [x] SF-201: Work Item Foundation

- Merged into main (commit `5748b95`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create work_items migration.
- Create WorkItem model.
- Implement Epic, Story, Task and Bug types.
- Create priority and status Enums.
- Implement project-specific item keys.
- Support acceptance criteria and story points.
- Support estimated working time.

Acceptance Criteria:

- All four work item types are supported.
- Work item keys are unique.
- Required relationships work correctly.

## [x] SF-202: Work Item Management

- Merged into main (commit `2eef259`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement work item creation.
- Implement editing and deletion.
- Implement work item details.
- Implement assignment.
- Implement validation and authorization.

Acceptance Criteria:

- Work items persist correctly.
- Eligible project members can be assigned.
- Unauthorized actions are rejected.

## [x] SF-203: Backlog Interface

- Merged via PR #13 (commit `1c7adb8`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create Backlog page.
- Implement Epic relationships.
- Display priority and type badges.
- Implement search and filters.
- Create work item detail drawer.

Acceptance Criteria:

- Authorized work items are displayed.
- Search and filters work correctly.
- Parent Epics belong to the same project.

## [x] SF-204: Backlog Ordering

- Merged into main (commit `b40e3fb`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Integrate SortableJS.
- Implement drag and drop.
- Save backlog positions.
- Validate ordering requests.

Acceptance Criteria:

- Work items can be reordered.
- Ordering persists after refreshing.
- Cross-project reordering is rejected.

## [x] SF-205: Kanban Board

- Merged via PR #15 (commit `d0f1970`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create board_columns migration.
- Create Kanban board interface.
- Create reusable work item cards.
- Display column counts.
- Implement responsive board layout.

Board columns:

- To Do
- In Progress
- Review
- Done

Acceptance Criteria:

- All four columns display correctly.
- Cards appear in their saved statuses.
- Board respects project permissions.

## [x] SF-206: Board Transitions and History

- Merged via PR #16 (commit `8e1a30c`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement card drag and drop.
- Create BoardTransitionService.
- Create status_histories migration.
- Record every status transition.
- Manage started_at and done_at.
- Implement reopen count.
- Save card positions.

Acceptance Criteria:

- Card movements persist.
- Status transitions create history records.
- Original started_at is preserved.
- Reopening clears done_at and increases reopen count.

## [x] SF-207: WIP Limits

- Merged via PR #17 (commit `c9d8ab1`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement configurable WIP limits.
- Calculate column item counts.
- Display exceeded limit warnings.
- Highlight affected columns.

Acceptance Criteria:

- WIP limits can be configured.
- Exceeded limits display warnings.
- Card movement remains possible.

## [x] SF-208: Working-Day Card Age

- Merged via PR #18 (commit `7d13db1`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Create WorkingDayService.
- Calculate current status age.
- Exclude Saturday and Sunday.
- Display card age.

Acceptance Criteria:

- Working days are calculated correctly.
- Weekends are excluded.
- Status changes reset current status age.

## [x] SF-209: Blocked Work Items

- Merged into main (commit `a171455`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Implement block and unblock actions.
- Require blocked reason.
- Require responsible owner.
- Store blocked timestamp.
- Display blocked working days.

Acceptance Criteria:

- Blocked items display appropriate information.
- Invalid blocking requests are rejected.
- Blocked duration is calculated correctly.

## [x] SF-210: Task 2 Testing and Review

- Merged into main (commit `1d05bf6`).
- Teammate review status is preserved as originally recorded (no separate reviewer name or approval logged).

- Review backlog management.
- Review drag and drop.
- Review Kanban board.
- Review WIP limits.
- Review status history.
- Integrate dashboard statistics.
- Run regression tests.

Acceptance Criteria:

- Task 2 functionality works correctly.
- Existing tests pass.
- Production build succeeds.

# Task 3: Sprint and Bug Management

Total Tickets: 10

## [R] SF-301: Sprint Foundation

- Create sprints migration.
- Create Sprint model.
- Create SprintStatus Enum.
- Add sprint relationships to work items.
- Implement sprint authorization.

Acceptance Criteria:

- Sprint relationships work correctly.
- Only Admin and Project Manager can create sprints.
- Lite projects cannot access sprint routes.

## [ ] SF-302: Sprint Management

- Create Sprints page.
- Implement sprint creation.
- Implement planned sprint editing.
- Implement sprint listing.
- Assign eligible work items.
- Display sprint capacity.

Acceptance Criteria:

- Planned sprints can be created and edited.
- Eligible work items can be assigned.
- Sprint information persists correctly.

## [ ] SF-303: Sprint Validation

- Validate sprint dates.
- Prevent overlapping sprint dates.
- Calculate estimated workload.
- Compare workload with capacity.
- Support capacity exception notes.

Acceptance Criteria:

- Invalid dates are rejected.
- Overlapping dates are rejected.
- Workload calculations are correct.

## [ ] SF-304: Start Sprint

- Implement sprint start checklist.
- Validate sprint goal.
- Validate work item assignees.
- Validate sprint capacity.
- Require notes when over capacity.
- Prevent multiple Active sprints.

Acceptance Criteria:

- Only valid Planned sprints can start.
- Only one Active sprint exists per project.
- Missing requirements prevent activation.

## [ ] SF-305: Complete Sprint

- Create sprint completion dialog.
- Display unfinished work items.
- Support backlog destination.
- Support next planned sprint destination.
- Preserve completed work items.
- Make completed sprints read-only.

Acceptance Criteria:

- Every unfinished item receives a valid destination.
- Completed work items remain associated.
- Completed sprints cannot be edited.

## [ ] SF-306: Delete Planned Sprint

- Implement planned sprint deletion.
- Show confirmation dialog.
- Return related items to the top of the backlog.
- Preserve item ordering.

Acceptance Criteria:

- Only Planned sprints can be deleted.
- Related work items are preserved.
- Returned items appear at the top of the backlog.

## [ ] SF-307: Bug Reporting

- Create bug_reports migration.
- Create BugReport model.
- Create BugSeverity Enum.
- Create bug reporting form.
- Create Bug Reports page.
- Support severity and where found.
- Support steps to reproduce.
- Support expected and actual results.
- Support related work item selection.

Acceptance Criteria:

- Bugs can be reported.
- All four severity levels are supported.
- Required bug information is stored.

## [ ] SF-308: Bug Severity Rules

- Create BugRoutingService.
- Implement S1 active sprint placement.
- Implement S2 planning deadline.
- Implement S3 and S4 backlog placement.
- Implement Needs Triage label.
- Prepare notification preview.

Acceptance Criteria:

- Bug severity rules work correctly.
- S2 planning deadline uses working days.
- S3 and S4 appear at the top of the backlog.

## [ ] SF-309: Laravel Notifications

- Implement Laravel database notifications.
- Notify required S1 recipients.
- Notify required S2 recipients.
- Display recipient preview before submission.
- Create notification dropdown.
- Implement unread count.
- Implement mark as read.

Acceptance Criteria:

- Correct recipients receive notifications.
- Notification preview matches actual delivery.
- Users only access their own notifications.

## [ ] SF-310: Task 3 Testing and Review

- Review sprint management.
- Review bug reporting.
- Review severity routing.
- Review notifications.
- Integrate dashboard statistics.
- Fix confirmed issues.
- Run regression tests.

Acceptance Criteria:

- Task 3 functionality works correctly.
- Existing tests pass.
- Production build succeeds.

# Task 4: Extensions and Final Delivery

Total Tickets: 10

## [ ] SF-401: Attention Feed Logic

- Create AttentionFeedService.
- Identify items blocked for more than 3 working days.
- Identify exceeded WIP limits.
- Identify open S1 bugs.
- Apply project authorization.

Acceptance Criteria:

- Valid attention conditions are returned.
- Resolved conditions disappear.
- Unauthorized projects are excluded.

## [ ] SF-402: Attention Feed Interface

- Create Attention Feed page.
- Create summary cards.
- Display attention items.
- Implement filters.
- Implement direct detail links.
- Integrate dashboard preview.

Acceptance Criteria:

- Attention Feed displays real application data.
- Filters work correctly.
- Detail links open authorized records.

## [ ] SF-403: Time Tracking Foundation

- Create time_logs migration.
- Create TimeLog model.
- Implement time logging.
- Implement editing and deletion.
- Implement validation and authorization.

Acceptance Criteria:

- Users can record working time.
- Invalid durations are rejected.
- Unauthorized modifications are rejected.

## [ ] SF-404: Time Tracking Interface

- Create Time Tracking page.
- Create Log Time modal.
- Display daily and weekly totals.
- Compare estimated and actual working time.
- Implement date and project filters.
- Integrate dashboard summary.

Acceptance Criteria:

- Logged time is calculated correctly.
- Estimated and actual time are displayed.
- Filters work correctly.

## [ ] SF-405: Dashboard and Settings

- Complete dashboard statistics.
- Complete project progress.
- Complete recent activity.
- Complete sprint overview.
- Implement profile settings.
- Implement password updates.
- Complete notification preferences.
- Complete board settings.

Acceptance Criteria:

- Dashboard uses real application data.
- Settings persist correctly.
- User permissions are respected.

## [ ] SF-406: Factories and Seeders

- Complete database factories.
- Complete demonstration seeders.
- Provide five demonstration accounts.
- Create sample projects.
- Create sample work items.
- Create sample sprints and bugs.
- Create sample time logs.

Acceptance Criteria:

- Fresh database seeding works.
- All five roles are represented.
- All project profiles are represented.
- Both extensions contain demonstration data.

## [ ] SF-407: UI Improvements

- Review all application pages.
- Improve spacing and typography.
- Verify sidebar navigation.
- Improve responsive layouts.
- Review forms and modals.
- Review loading and empty states.

Acceptance Criteria:

- Application styling is consistent.
- Navigation works correctly.
- Mobile layouts are usable.
- No unintended layout overflow exists.

## [ ] SF-408: Final Testing and Bug Fixes

- Run the complete automated test suite.
- Review assignment business rules.
- Review authorization.
- Review database performance.
- Check N+1 queries.
- Fix confirmed bugs.
- Run Laravel Pint.
- Run production build.

Acceptance Criteria:

- At least 25 meaningful automated tests pass.
- Required business rules are tested.
- Production build succeeds.
- No known critical defects remain.

## [ ] SF-409: Documentation and ERD

- Complete README.md.
- Document installation instructions.
- Document demonstration accounts.
- Document testing commands.
- Create database ERD.
- Review AGENTS.md.
- Review AI-LOG.md.

Acceptance Criteria:

- Installation requires five commands or fewer.
- Demonstration logins are documented.
- ERD matches the database structure.
- Documentation matches the application.

## [ ] SF-410: Final Submission

- Verify all completed tickets.
- Verify assignment requirements A through G.
- Verify Git history and pull requests.
- Verify automated tests.
- Verify demonstration accounts.
- Prepare final demonstration.
- Prepare release tag v1.0-submission.

Acceptance Criteria:

- All required features work.
- Documentation is complete.
- Automated tests pass.
- Application is ready for demonstration.
- Release tag is created after approval.

# 4. Assignment Checkpoints

Follow the instructor's four-week schedule.

- Week 1: Login, projects and profile recommendation.
- Week 2: Backlog ordering and Kanban board.
- Week 3: Sprint workflow, bug routing and extension started.
- Week 4: Completed extensions and final demonstration.

Development may progress ahead of these checkpoints.

# 5. Teamwork

- Maintain a GitHub Projects or Trello board.
- Include acceptance criteria for each ticket.
- Use one branch per task (`task-1` for SF-102 through SF-110, `task-2` for SF-201 through SF-210, `task-3` for SF-301 through SF-310, `task-4` for SF-401 through SF-410).
- Keep individual commits for each ticket, prefixed with the ticket ID.
- Use individual GitHub accounts.
- Rotate team responsibilities weekly.
- Conduct short weekly retrospectives.
- Review pull requests before merging.
- Never push directly to main.

# 6. Final Submission Checklist

- [ ] Laravel source code
- [ ] Authentication and permissions
- [ ] Project management
- [ ] Backlog and Kanban board
- [ ] Sprint management
- [ ] Bug reports and notifications
- [ ] Attention Feed
- [ ] Time Tracking
- [ ] Database migrations and seeders
- [ ] At least 25 passing automated tests
- [ ] README.md
- [ ] AGENTS.md
- [ ] docs/AI-LOG.md
- [ ] Database ERD
- [ ] Reviewed pull requests
- [ ] Submission tag v1.0-submission
- [ ] 10-minute demonstration
- [ ] 5-minute questions and answers
- [ ] Individual private peer evaluations
