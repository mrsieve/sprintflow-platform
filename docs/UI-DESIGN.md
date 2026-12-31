# SprintFlow UI/UX Design

## 1. Design Direction

Build a polished, modern, premium SaaS interface for an
agile project management platform.

The design should be clean, professional, minimal,
and visually consistent across all pages.

Use an original design inspired by modern project
management applications.

Do not use generic Laravel welcome pages,
unfinished wireframes, or inconsistent layouts.

## 2. Design System

### Color Palette

- Primary: #2563EB
- Primary Hover: #1D4ED8
- Accent: #4F46E5
- Sidebar: #0F172A
- Sidebar Hover: #1E293B
- Background: #F8FAFC
- Surface: #FFFFFF
- Text Primary: #0F172A
- Text Secondary: #64748B
- Border: #E2E8F0
- Success: #16A34A
- Warning: #D97706
- Danger: #DC2626

### Typography

- Font: Inter
- Page title: 26 to 30px
- Section title: 18 to 20px
- Body text: 14px
- Labels: 12 to 14px
- Font weights: 400, 500, 600, 700

Use system fonts as a fallback.

### Components

- Border radius: 8 to 12px
- Consistent 4px spacing system.
- Subtle shadows.
- Clear hover and focus states.
- Lucide Icons.
- Reusable buttons, inputs, cards, badges, tables,
  dropdowns, dialogs, and notification components.

## 3. Main Application Layout

### Sidebar

Create a fixed desktop sidebar approximately 248px wide.

Use a dark navy background and a blue or indigo accent
for the selected navigation item.

Display the SprintFlow logo and product name at the top.

Navigation groups:

WORKSPACE

- Dashboard
- Projects

PROJECT MANAGEMENT

- Backlog
- Board
- Sprints
- Bug Reports

MONITORING

- Attention Feed
- Time Tracking

ADMINISTRATION

- Members
- Settings

At the bottom, display:

- Current user avatar.
- User name.
- Current role.
- Logout action.

Hide navigation items when the user lacks permission.
Hide Sprints for Lite projects.

### Header

Create a clean white header approximately 64px high.

Include:

- Breadcrumb navigation.
- Current project selector where applicable.
- Notification bell.
- User profile dropdown.

### Main Content

- Light gray background.
- Approximately 24 to 32px desktop padding.
- Clear page title and primary action.
- Consistent card and table alignment.
- Responsive content area.
- Avoid unnecessary decorative text.

## 4. Page Designs

### 4.1. Login

Use a full-screen two-column layout.

Left section:

- SprintFlow branding.
- Dark navy and blue gradient.
- Simple original project management illustration
  made with CSS and interface components.

Right section:

- White background.
- Centered login form.
- Email field.
- Password field.
- Remember me checkbox.
- Sign In button.
- Validation messages.
- Development-only demo account information.

Do not add Google Login unless approved.

### 4.2. Register

Optional page. Implement only when approved.

Use the same design system as Login.

Do not allow users to assign themselves privileged roles.

### 4.3. Dashboard

Create an overview with database-driven statistics.

Include:

- Total projects.
- Active projects.
- Team members or relevant work item statistics.
- Recent projects.
- Project status and progress.
- Recent activity when available.

As later modules are implemented, display:

- Work item completion statistics.
- Open bugs.
- Current sprint overview.
- Attention Feed summary.
- Time Tracking summary.

Do not display fake statistics for unfinished modules.

### 4.4. Projects

Create a project management page.

Include:

- Search field.
- Profile and status filters.
- New Project button for authorized users.
- Project cards or table.
- Project name and key.
- Project profile.
- Project status.
- Team size.
- Project duration.
- Available project actions.

The project form must display the suggested profile
and allow the authorized PM to override it.

### 4.5. Backlog

Create a structured backlog list.

Include:

- Work item type filters.
- Search and priority filters.
- Create Item button.
- Epic grouping.
- Drag handles.
- Item key and title.
- Work item type badge.
- Priority.
- Assigned member.
- Story points.
- Status.

Support persistent drag-and-drop ordering.

Use a form or details dialog for work item creation
and editing.

### 4.6. Board

Create a four-column Kanban board.

Columns:

- To do
- In progress
- Review
- Done

Each card displays:

- Work item key.
- Title.
- Item type.
- Priority.
- Assignee.
- Story points.
- Card age.
- Blocked indicator when applicable.

Show the current item count and WIP limit
in each column header.

Highlight columns that exceed their WIP limit.

Use smooth drag-and-drop interactions.
Provide an accessible alternative for changing status.

### 4.7. Sprints

Display planned, active, and completed sprints.

Include:

- Create Sprint button.
- Sprint name and goal.
- Date range.
- Sprint status badge.
- Capacity and story points.
- Assigned work items.
- Start Sprint action.
- Complete Sprint action.

Provide a start checklist dialog.
Show a completion dialog for unfinished items.

Completed sprints must appear read-only.

### 4.8. Bug Reports

Create a bug management table.

Include:

- Bug key.
- Title.
- Severity.
- Environment.
- Assignee.
- Related work item.
- Status.
- Report Bug button.

Severity colors:

- S1: Red
- S2: Orange
- S3: Amber
- S4: Gray

The reporting form must preview notification recipients.

### 4.9. Attention Feed

Display actionable project warnings.

Include:

- Open S1 bug warnings.
- WIP limit warnings.
- Blocked item warnings.
- Related project and work item.
- Warning type and relevant date or duration.
- Link to the affected work item or board.

Use red for critical warnings and amber for other warnings.

Do not display resolved warnings.

### 4.10. Time Tracking

Create a working-time overview.

Include:

- Total estimated time.
- Total logged time.
- Remaining or exceeded time.
- Work item table.
- Estimated versus logged time.
- Progress bars.
- Add Time Log action.
- Time log history.

Use hours and minutes for display.
Store time in minutes in the database.

### 4.11. Members

Display authorized project members.

Include:

- Member name.
- Email.
- Avatar or initials.
- Role badge.
- Project membership.
- Authorized management actions.

Only authorized users can manage membership and roles.

### 4.12. Settings

Provide basic account settings.

Include:

- Profile information.
- Name.
- Email.
- Password update, if approved.

Do not add unnecessary integrations,
billing, subscriptions, or complex settings.

## 5. Responsive Design

Desktop:

- Fixed sidebar.
- Full content area.
- Multi-column dashboard cards.

Tablet:

- Collapsible sidebar.
- Responsive card grids.

Mobile:

- Drawer navigation.
- Single-column cards and forms.
- Scrollable tables where necessary.
- Horizontally scrollable Kanban board.
- Touch-friendly controls.

## 6. UI Quality

- Use reusable Blade layouts and components.
- Maintain consistent icons, colors, and spacing.
- Provide empty states and validation messages.
- Use accessible form labels and keyboard controls.
- Maintain readable contrast.
- Use subtle transitions between 150 and 250ms.
- Respect reduced-motion preferences.
- Display loading and error states where necessary.
- Verify each page in the browser.
- Never leave broken navigation links or fake buttons.

## 7. Writing and Formatting

- Use English for application interface text.
- Keep labels short and professional.
- Do not use em dashes or en dashes.
- Use colons for headings when appropriate.
- Preserve normal hyphens in dates and technical syntax.
- Do not add decorative badges or unnecessary descriptions.

## 8. Design Restrictions

- Do not store UI reference PNG files in the repository.
- Do not change the approved design system without permission.
- Do not add unapproved application features.
- Use real application data instead of hardcoded statistics.
- Maintain the same visual design from Task 1 to Task 4.
- Refine visual details after reviewing actual browser output.
