# University Dashboard — LearningPlex Overview

A read-only Moodle reporting dashboard for GSFC University that presents academic-year and semester-based course statistics, school-level student and faculty information, and detailed staff and course reports.

The Moodle component is `local_universitydashboard`. Its display name is **LearningPlex Overview**; the Custom Pages provider declares the title **University Dashboard**.

## Features

- Academic year and semester selection based on the Moodle course-category hierarchy.
- University and school overview cards with drill-down metric views.
- Total and active course statistics, student and faculty counts, visiting faculty and lab instructor reports.
- Course details including category paths, enrolled student counts, staff names and visible activity counts by module type.
- Student and staff directories with profile information, course counts and last-access information.
- Individual student and staff course lists with links to Moodle courses.
- University-wide visiting faculty and lab instructor directories assembled from the selected semester's entities, with duplicate users removed.
- Search, sorting, filtering and pagination in detailed report tables.
- Role-based access control for university authorities and Moodle site administrators.
- Standalone Moodle page and optional integration with the Custom Pages plugin.
- React frontend with a Moodle PHP backend and authenticated JSON requests.

## Requirements

| Item | Requirement |
| --- | --- |
| Plugin type | Moodle local plugin |
| Component | `local_universitydashboard` |
| Plugin version | `2026102500` |
| Release | `0.1.0` (alpha) |
| Minimum Moodle core version number | `2025041400` (as declared in `version.php`) |
| Frontend | React 19, React DOM, Lucide React and Vite 8 (see `ui/package.json`) |
| Frontend build tools | Node.js and npm; use Node.js 22.13+ within the 22.x release line, or Node.js 24+ for the supplied build/lint dependencies |
| Optional integration | `local_custompages`, needed to register the dashboard in Custom Pages |

Node.js and npm are needed only for rebuilding the frontend. The supplied archive already contains a compiled frontend in `build/ui/`. The dashboard uses existing Moodle tables and does not define its own database tables or scheduled tasks.

## Installation

1. Back up your Moodle database and application files. Because the release is marked alpha, validate it on a staging site first.
2. Extract the plugin into the Moodle local plugins directory:

   ```text
   <moodle-root>/local/universitydashboard/version.php
   ```

3. Log in as a site administrator and complete the installation via **Site administration > Notifications**, or execute from the Moodle application directory:

   ```bash
   php admin/cli/upgrade.php
   ```

4. Ensure the frontend manifest and its referenced JavaScript/CSS assets exist under `local/universitydashboard/build/ui/`. Rebuild only if necessary.
5. Configure the required category structure, user profile values and system roles as described below.
6. Open the dashboard while signed in as an authorized user:

   ```text
   /local/universitydashboard/index.php
   ```

If the site uses Custom Pages integration, install Custom Pages first and register the dashboard after both plugins are installed. The direct dashboard URL works independently of a page registration.

## Moodle configuration

### 1. Academic category hierarchy

The overview expects the following category structure:

```text
Academic Year 2026-2027          # Example top-level category
├── Even Sem
│   ├── GSFC University
│   ├── SoICT (Erstwhile SoT)
│   ├── SoCEFS (Erstwhile SoT)
│   ├── SoLS (Erstwhile SoS)
│   ├── SoCIS (Erstwhile SoS)
│   └── SoM&E
└── Odd Sem
    └── ... same school category names as applicable
```

Top-level year names must start with `Academic Year`. Semester names must be `Even Sem` or `Odd Sem` and be direct children of the year. Configured schools must be direct children of the semester. Courses may be located in the school category or its descendant categories. Schools without a matching category are omitted from the overview.

### 2. Institution mapping

The service matches the standard Moodle user profile field `institution` to the following values:

| Moodle school category name | Institution value | Display name |
| --- | --- | --- |
| GSFC University | `GSFCU` | GSFC University |
| SoICT (Erstwhile SoT) | `SoICT` | School of Information and Communication Technology |
| SoCEFS (Erstwhile SoT) | `SoCEFS` | School of Chemical Engineering and Fire Safety |
| SoLS (Erstwhile SoS) | `SoLS` | School of Life Sciences |
| SoCIS (Erstwhile SoS) | `SoCIS` | School of Chemical and Industrial Sciences |
| SoM&E | `SoM&E` | School of Management and Entrepreneurship |

Set institution values consistently. The dashboard also reads `username` (used as student enrollment number), `department`, `idnumber` (student batch or staff designation), names, email and last access.

### 3. System-level roles

Configure the following role shortnames under **Site administration > Users > Permissions > Define roles**. Assign the applicable roles at system level through **Assign system roles**.

| Role shortname | Purpose |
| --- | --- |
| `authority` | Dashboard access |
| `deans` | Dashboard access |
| `hods` | Dashboard access |
| `pcs` | Dashboard access |
| `students` | Student classification |
| `faculty` | Faculty classification |
| `visiting` | Visiting faculty classification |
| `lab` | Lab instructor classification |

Site administrators can access the dashboard without one of the four access roles. Other users need at least one of those roles at system level; course/category assignments alone are insufficient. Reporting classifications also use system-level roles, not standard course-level student/teacher assignments alone.

The mappings and role shortnames are hard-coded in `classes/local/dashboard_service.php` and `classes/local/dashboard_access.php`. There is no plugin settings page in the supplied implementation. If adapting the dashboard to another institution, update the backend mappings, allowed school values in `ajax.php` and relevant frontend configuration together.

## Dashboard usage

1. Open LearningPlex Overview using the direct URL or registered navigation link.
2. Select an **Academic Year** and **Semester** on the Academic Overview screen.
3. Select a university or school card to display its metrics.
4. Select a metric to open a detailed report. Use the available search, filters, sorting and pagination controls to locate records.
5. Select a student or staff member's course details to view their enrolled courses and follow course links in Moodle.

### Metric definitions

| Metric | Implementation |
| --- | --- |
| Total Courses | Visible courses within the selected entity's category and descendants, excluding the Moodle site course. |
| Active Courses | Visible courses with at least five distinct enrolled users classified as students and one distinct enrolled user classified as staff. |
| Students | Distinct eligible users with the `students` system role and matching institution. |
| Faculties | The overview counts users with `faculty`, `visiting` or `lab` system roles and matching institution. The Faculties drill-down currently lists `faculty` only. |
| Visiting Faculty | Users with the `visiting` system role. The GSFCU card counts users with institution `GSFCU`; its directory combines matching users across the selected semester's available entities. |
| Lab Instructors | Users with the `lab` system role. The GSFCU card counts users with institution `GSFCU`; its directory combines matching users across the selected semester's available entities. |

School cards expose Total Courses, Active Courses, Students and Faculties. The GSFC University card exposes Total Courses, Active Courses, Visiting Faculty and Lab Instructors.

### Reporting rules and limitations

- Course enrolment counts require enabled enrolment instances and active user-enrolment status (`status = 0`); enrolment start/end dates are not explicitly checked in these queries.
- Student and staff classifications exclude deleted, suspended and guest users.
- Course lists omit hidden courses and the Moodle site course. Individual user course lists also exclude the course with the exact full name `LearningPlex Tutorials`.
- Student and staff totals are based on current institution and system-role assignments, not historical snapshots or enrolment in the selected semester. Individual user course lists are not limited to the selected academic year or semester.
- Online status is estimated from site last access within the previous 300 seconds, not live presence tracking. A user without recorded access is reported as `Never` by the service.
- The Faculties and university staff card counts may differ from their drill-down rows for the reasons described in the metric table above.

## Custom Pages integration

To expose the dashboard as a Moodle navigation item, install `local_custompages` and open **Site administration > Plugins > Local plugins > Manage pages**. Add a registration using:

| Field | Value |
| --- | --- |
| Page title | LearningPlex Overview |
| Page URL slug | `universitydashboard` (example; may be customized) |
| Provider plugin | `local_universitydashboard` |
| Provider page identifier | `universitydashboard` (required exact value) |
| Roles allowed to view this page | Select the roles corresponding to `authority`, `deans`, `hods`, `pcs` as appropriate |
| Visible | Yes |
| Sort order | `0` (or preferred order) |

Save the registration and open:

```text
/local/custompages/view.php?slug=universitydashboard
```

The provider is implemented in `classes/custompages/provider.php`. Custom Pages controls registered-page visibility and role selection. The dashboard independently enforces login and its system-role checks when rendering and serving AJAX requests. The supplied provider does not implement the optional `can_view_page()` method; a navigation link can therefore be visible to a user with a matching Custom Pages role in a non-system context even though dashboard access is denied.

## Frontend development

The frontend source is located in `ui/`. The Vite build writes the production manifest and assets to `build/ui/`.

```bash
cd local/universitydashboard/ui
npm ci
npm run build
```

Available commands:

| Command | Purpose |
| --- | --- |
| `npm ci` | Install dependencies from the supplied lockfile. |
| `npm run dev` | Start the Vite development server. |
| `npm run build` | Generate production JavaScript, CSS and manifest. |
| `npm run lint` | Run ESLint. |
| `npm run preview` | Preview the Vite production build. |

For functional data testing, use the Moodle-hosted dashboard. The React application requires the Moodle-generated AJAX URL and session key passed through the root element's `data-endpoint` and `data-sesskey` attributes; the standalone Vite server does not provide that authenticated context by itself.

Deploy `build/ui/manifest.json` together with all referenced assets. The PHP renderer resolves `src/main.jsx` from the manifest instead of hard-coding hashed asset filenames.

## Backend API

All requests are handled by `/local/universitydashboard/ajax.php`. This endpoint requires a logged-in user, dashboard authorization and a valid Moodle `sesskey`. The frontend uses same-origin GET requests. These are internal reporting endpoints, not a public REST API.

| Action | Parameters (in addition to `action` and `sesskey`) | Response data |
| --- | --- | --- |
| `overview` | None | `academicYears`, `generatedAt` |
| `metric_details` | `school`, `metric`, `categoryid` | `courses`, `users` |
| `students` | Optional `categoryid` (default `0`) | `users` |
| `staff` | Optional `categoryid` (default `0`) | `users` |
| `student_courses` | `userid` | `courses` |
| `staff_courses` | `userid` | `courses` |

Supported school values: `GSFCU`, `SoICT`, `SoCEFS`, `SoLS`, `SoCIS`, `SoM&E`.

Supported metric keys: `courses`, `activeCourses`, `students`, `teachers`, `visitingFaculty`, `labInstructors`.

Success response:

```json
{"success": true, "data": {}}
```

Error responses use `success: false` and a message. The endpoint handles invalid requests (HTTP 400), denied access (HTTP 403) and other server failures (HTTP 500).

## Directory structure

```text
universitydashboard/
├── ajax.php                         # Authenticated JSON endpoint
├── index.php                        # Standalone Moodle page
├── version.php                      # Plugin metadata
├── classes/
│   ├── custompages/provider.php     # Custom Pages integration
│   └── local/
│       ├── dashboard_access.php     # System-role authorization
│       ├── dashboard_page.php       # React asset loader
│       └── dashboard_service.php    # Read-only reporting queries
├── lang/en/local_universitydashboard.php
├── build/ui/
│   ├── manifest.json
│   └── assets/                     # Compiled JavaScript and CSS
└── ui/
    ├── package.json
    ├── package-lock.json
    ├── vite.config.js
    └── src/
        ├── api/                     # Moodle AJAX client
        ├── components/              # Reusable UI components
        ├── config/                  # Metric definitions
        ├── pages/                   # Overview, metric and user/staff reports
        ├── utils/                   # Formatting and sorting helpers
        ├── App.jsx
        └── main.jsx
```

## Security and privacy

The dashboard is read-only but exposes personal and academic information, including user identifiers, email addresses, enrollment information and access timestamps. Restrict its approved system roles to authorized personnel. The supplied access policy permits authorized dashboard users to view reports across configured schools; it does not enforce a separate school-level restriction for each dean or HOD. Requests use Moodle login, role checks, session-key validation, parameter validation and non-cacheable response headers.

The archive includes a privacy language string but no Moodle Privacy API provider class. Review institutional data governance and Moodle privacy compliance before production deployment.

## Troubleshooting

| Issue | Check |
| --- | --- |
| Dashboard frontend build not found | Run `npm ci` and `npm run build` in `ui/`, or restore the supplied production assets. |
| Manifest missing or invalid | Verify `build/ui/manifest.json` contains the `src/main.jsx` entry and deploy matching assets. |
| Permission denied | Check the exact access role shortname and system-level assignment, or use a site administrator account. |
| No academic years, semesters or schools | Check the required category hierarchy and exact category names. |
| Zero student or staff counts | Check institution profile values, system role shortnames, suspension/deletion status and role assignments. |
| Course count appears too low | Check course visibility, category placement and the active-course enrolment thresholds. |
| AJAX request fails | Check Moodle login/session, role permissions, browser console and Moodle debugging logs. |
| Navigation link not present | Verify the Custom Pages registration, visibility, role selection and theme support. Test the direct URL separately. |

## Upgrade and removal

Back up and test on staging before replacing the plugin. Deploy the PHP code and matching frontend build together; follow Moodle's plugin upgrade process for version changes. If removing the dashboard, delete its Custom Pages registration first (if configured), then uninstall it through Moodle's Plugins overview. The dashboard does not own the underlying Moodle course, enrolment or user records.

## Validation and licence

PHP files in the supplied archive passed PHP syntax checks. The supplied manifest references assets present in the archive. A live Moodle installation, frontend dependency installation/build and end-to-end functional tests have not been performed. No standalone licence or author metadata was supplied; confirm the intended licence with the maintainers before redistribution.
