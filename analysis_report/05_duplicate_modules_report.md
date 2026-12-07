# Phase 5: Duplicated and Copied Functionality Report

> **Architectural Key Finding**: At the database layer, **zero core tables are duplicated**—all portals read and write to the same single tables (`projects`, `modules`, `tasks`, `project_student`, `project_faculty`, `client_requirements`, `requirement_changes`, `student_reports`, `student_work_logs`, `github_repositories`, `meetings`, `chats`, `chat_messages`, `certificates`, `notifications`, `audit_logs`, `design_tickets`). Instead, duplication is concentrated in **backend API route namespaces/controllers** and **frontend role-portal views/CSS/services**.

---

## Summary Index of Duplicate Groups

| # | Main Module | Duplicate(s) | Similarity Level | Mergeable? |
|---|---|---|---|---|
| **1** | `Dashboard` (BE & FE `dashboard/`) | `Director` & `Developer` portals | **Exact copy** (4 FE files) / **Near copy** (controllers & remaining views) | **Yes** — merge into one Executive module |
| **2A** | `Project` (core) | `Coordinator` project flows | **Partially different** | **Yes** — unify CRUD/requirements/close |
| **2B** | `Project` (core) | `Faculty` modules/tasks/verify/worklogs | **Partially different** | **Yes** (core modules/tasks); keep faculty-only grading/worklogs scoped by permission |
| **2C** | `Project` (core) | `Student` projects/sprints/reports/worklogs | **Partially different** | **Partially** — merge `/student/projects` & task updates; keep student daily logs/reports as scoped tabs |
| **2D** | `Project` (core) | `Dashboard`/`Director`/`Developer` proposals & faculty assign | **Partially different** | **Yes** — replace duplicate write endpoints with `/api/projects/*` |
| **3** | `Design` Studio | `StudentController` design methods & `StudentDesign.js` | **Partially different** (subset) | **Yes** — single `/api/design/*` API + shared Ticket Studio with role flags |
| **4** | `Github` (`GithubHome.js` mock + `ProjectController`) | `StudentGithub.js` & `FacultyController::verifyGithubRepository` | **Different** (mock vs live) | **Yes** — replace static `GithubHome.js` with unified repo/branch module |
| **5** | `Communication` (schema only, empty UI) | `CoordinatorMeetings`, `FacultyMeetings`, `StudentMeetings`, `FacultyChat`, `StudentChat` | **Near copy** (meetings & chats) | **Yes** — move into `Communication` module with role permissions |
| **6** | `NotificationController` & `Audit` | Portal Notifications (`Coordinator`, `Faculty`, `Student`, `Design`) & Audit Logs (`dashboard`, `director`, `developer`, `design`) | **Near copy** / **Reused** (bell drawer) | **Yes** — one `/api/notifications*` and one `/api/audit-logs` |
| **7** | `Auth` Profile (`AuthController`, `UserProfile.js`) | `CoordinatorProfile`, `FacultyProfile` (orphaned), `StudentProfile` | **Near copy** | **Yes** — use `/api/auth/profile` & `UserProfile.js` everywhere |
| **8** | `Certificates` / `Students` / `Finance` wrappers | `StudentCertificates`, `CoordinatorStudents`, `FacultyStudents`, `DirectorFinance`, `DeveloperFinance`, `CoordinatorFinances` | **Exact copy** / **Near copy** / **Reused** | **Yes** |

---

## Group 1: Executive Portal (`Dashboard` vs `Director` vs `Developer`)

1. **Main Module**: `Dashboard`
   - **Backend**: [Dashboard/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Routes/api.php), [DashboardController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Controllers/DashboardController.php) (1,019 lines, SHA-256 `8707999874CE`).
   - **Frontend**: [dashboard/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/dashboard/routes.js), `DirectorLayout.js` (114 lines), `DirectorService.js` (710 lines), `dashboard.css` (1,841 lines), and 7 views (`DirectorHome.js`, `DirectorProjects.js`, `DirectorClients.js`, `DirectorFinance.js`, `DirectorAuditLog.js`, `DirectorStudents.js`, `DirectorStudentDetail.js`).
   - **DB Tables**: `projects`, `users`, `project_finances`, `invoices`, `client_payments`, `audit_logs`, `project_faculty`, `project_student`, `client_requirements`, `student_profiles`, `student_work_logs`.
2. **Duplicate Modules**:
   - **Director**: [Director/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Director/Routes/api.php), [DirectorController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Director/Controllers/DirectorController.php) (840 lines, SHA-256 `8282147BDDCD`), plus `frontend/src/modules/director/` (11 files).
   - **Developer**: [Developer/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Routes/api.php), [DeveloperController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Controllers/DeveloperController.php) (1,018 lines, SHA-256 `4348C68EF1CC`), plus `frontend/src/modules/developer/` (11 files).
3. **Who Has Access**:
   - **Frontend**: `director` → `/director/*` & `/dashboard/*`; `developer` → `/developer/*` & `/dashboard/*`; `admin` → `/dashboard/*` & `/admin/students` (reuses `dashboard/views/DirectorStudents.js` & `DirectorStudentDetail.js`).
   - **Backend**: Any valid JWT can read all GET endpoints in all 3 controllers; `developer` writes via `/dashboard/*` and `/developer/*` (**bug**: `DeveloperController::updateProposalStatus` & `assignFaculty` accept any JWT).
4. **What the Duplicates Contain**:
   - Identical 12 API endpoints across `/dashboard/*`, `/director/*`, `/developer/*`: `overview`, `projects`, `proposals`, `finance`, `audit-logs`, `faculties`, `client-requirements`, `students`, `students/{id}`, `proposals/{id}/status`, `projects/{id}/start`, `projects/{id}/assign-faculty`.
   - Note: `Director/Routes/api.php` intentionally omits the 3 POST routes (`/proposals/{id}/status`, `/start`, `/assign-faculty`) from its route file even though `DirectorController.php` still implements all 3 returning HTTP `403`.
5. **What Is Identical vs What Differs**:
   - **Byte-identical (`Exact copy`) FE files between `dashboard/` and `director/`**:
     - `dashboard.css` (`F80D88477338`, 1,841 lines)
     - `DirectorClients.js` (`AF55491A4ABB`, 94 lines)
     - `DirectorFinance.js` (`D19E9BB6AA11`, 393 lines)
     - `DirectorHome.js` (`5C3065072ED7`, 1,263 lines)
   - **Differences**: API URL prefixes (`/dashboard/` vs `/director/` vs `/developer/`), sidebar filtering (`dashboard/DirectorLayout.js` & `director/DirectorLayout.js` filter by permissions while `developer/DeveloperLayout.js` does not), `DirectorController` hardcodes `403` on writes (making it 179 lines shorter), `DirectorService.js` / `DeveloperService.js` contain hardcoded auto-login demo credentials, and `DeveloperController` omits `canWriteProjects()` on 2 write methods.
6. **Similarity Level**: **Exact copy** (for the 4 `dashboard/` vs `director/` FE files) / **Near copy** (for controllers, services, and `developer/` views).
7. **Mergeable?**: **Yes — 100% mergeable.** Keep one backend module (`Dashboard`) and one frontend module with route/permission-based read-only flags (`canWriteProjects`) instead of maintaining 3 copies (~7,000+ duplicated FE lines + 2,877 BE controller lines).

---

## Group 2: Project Management & Execution (Core `Project` vs Role Portals)

**Main Module**: `Project`
- **Backend**: [Project/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Routes/api.php), [ProjectController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectController.php) (225 lines), [ProjectAssignmentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectAssignmentController.php) (144 lines), [ClientRequirementController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ClientRequirementController.php) (108 lines), [ProjectTaskController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectTaskController.php) (246 lines). Models: `Project`, `Module`, `Task`.
- **Frontend**: [project/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/routes.js), [ProjectDashboard.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDashboard.js) (166 lines), [ProjectCreate.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectCreate.js) (162 lines), [ProjectDetails.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDetails.js) (2,303 lines).
- **DB Tables**: `projects`, `modules`, `tasks`, `module_student`, `project_student`, `project_faculty`, `client_requirements`, `requirement_changes`, `github_repositories`, `audit_logs`, `notifications`.

### Group 2A: Coordinator Project Flow
1. **Main**: `Project` (above).
2. **Duplicate**: `CoordinatorController` project methods ([L108–558](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Coordinator/Http/Controllers/CoordinatorController.php#L108-L558)), `CoordinatorProjects.js` (522 lines), `CoordinatorProjectDetail.js` (747 lines), `CoordinatorHome.js` (266 lines).
3. **Who Has Access**: FE: `coordinator` (`/coordinator/projects*`); BE: `coordinator` + any role with `view-projects` (via overbroad `isAuthorized` on `index`, `show`, `store`, `assignStudent`, `removeStudent`, `requirements`, `requirementChanges`, `close`).
4. **What It Contains**:
   - Endpoints: `GET /coordinator/projects`, `POST /coordinator/projects`, `GET /coordinator/projects/{project}`, `POST /coordinator/projects/{project}/start`, `POST /coordinator/projects/{project}/close`, `POST /coordinator/projects/{project}/students`, `DELETE /coordinator/projects/{project}/students/{studentId}`, `GET/POST /coordinator/projects/{project}/requirements`, `GET/POST /coordinator/projects/{project}/requirement-changes`.
   - UI: Project list + inline create modal, student assignment (`nova`/`orbit`/`spark` locked once set via `student_roles`), removal, initial requirements & scope change requests, start project, close project with closure remarks.
5. **Identical vs Different**:
   - Same tables (`projects`, `project_student`, `client_requirements`, `requirement_changes`).
   - **Differs**:
     - Coordinator assigns students using track designations (`nova`, `orbit`, `spark`) and supports removing students + `requirement_changes` + `start` (`ongoing`) + `close` writing `status = 'closed'` + `project_closures` table.
     - Main `ProjectController::close` writes `status = 'completed'` without `project_closures`; `ProjectAssignmentController::assignStudent` uses `['project_lead', 'developer', 'designer', 'tester', 'other']` and has no remove endpoint; `Project` lacks `requirement-changes` and `start`.
6. **Similarity Level**: **Partially different**.
7. **Mergeable?**: **Yes.** Fold `start`, `removeStudent`, `requirement-changes`, `project_closures`, and unified student role vocabulary into `Modules/Project` and `ProjectDetails.js` with `project.*` permissions.

### Group 2B: Faculty Project / Module / Task Verification Flow
1. **Main**: `Project` (`ProjectTaskController`, `ProjectDetails.js`).
2. **Duplicate**: `FacultyController` (`getProjects`, `getProjectReport`, `getProjectModulesAndTasks`, `createModule`, `getModuleStudents`, `createTask`, `removeStudentFromModule`, `verifyTask`, `getProjectClientRequirements`, `getProjectRequirementChanges`, `getProjectWorkLogs`, `approveWorkLog`, `rateWorkLog`, `notifyCoordinator`, `getReports`, `reviewReport`), `FacultyHome.js` (320 lines), `FacultySprints.js` (1,719 lines), `FacultyVerifyTasks.js` (1,815 lines), `FacultyReports.js` (567 lines).
3. **Who Has Access**: FE: `faculty` (`/faculty/projects`, `/faculty/sprints`, `/faculty/verify`, `/faculty/reports`); BE: **Unauthenticated** (no `auth.jwt`).
4. **What It Contains**:
   - Assigned projects list, module creation + student-to-module assignment/removal, task creation/assignment, task status updates (note: `FacultySprints.js` L1590 & L1622 directly call `/api/projects/modules/{id}/status` & `/api/projects/tasks/{id}/status`!), task verification/rework (`POST /faculty/tasks/{id}/verify`), work log approval & star rating, student daily/weekly report review + PDF export.
5. **Identical vs Different**:
   - Same `modules`, `tasks`, `module_student`, `client_requirements` tables.
   - **Differs**: Main `ProjectTaskController` handles module/task creation & status changes for `developer` & `faculty` without student-work-log grading or daily report reviews; `FacultyController` adds work-log approval/rating, CSV/PDF report exports, and coordinator escalation notifications, while duplicating `createModule`, `createTask`, `getProjectClientRequirements`, and `getProjectModulesAndTasks`.
6. **Similarity Level**: **Partially different**.
7. **Mergeable?**: **Partially.** Merge module/task/requirement CRUD (`FacultySprints` already mixes `/api/projects/*` calls!) into `Modules/Project`, and enforce `auth.jwt` + `project.submission.review` for faculty work-log/report evaluation.

### Group 2C: Student Project, Sprint, Report & Work Log Flow
1. **Main**: `Project` (`ProjectController::index`/`show`, `ProjectTaskController::updateTaskStatus`, `ProjectDashboard.js`, `ProjectDetails.js`).
2. **Duplicate**: `StudentController` (`getProjects`, `getProjectTasks`, `getSprints`, `saveSprint`, `getReports`, `saveReport`, `downloadReportFile`, `getWorkLogs`, `saveWorkLog`, `updateTaskStatus`, `getDashboard`), `StudentProjects.js` (1,892 lines), `StudentSprints.js`, `StudentReports.js` (868 lines), `StudentWorkLogs.js` (829 lines), `StudentDashboard.js` (800 lines), `studentStore.js` (489 lines).
3. **Who Has Access**: FE: `student`; BE: Any JWT user (`getStudentId()` scopes by `sub`).
4. **What It Contains**:
   - `/student/projects` (`StudentProjects.js`): Assigned project cards + Active/History tabs + Client Requirements view + Module/Task list with live status transitions (`POST /student/tasks/{id}/status`) + inline sprint/module/task progress + team member badges (`project_lead` vs member).
   - Separate tabs: Sprint planner (`saveSprint` creates `modules` + `tasks`), Daily Progress Reports (automatically aggregating Weekly reports), Daily Work Logs (`student_work_logs`).
5. **Identical vs Different**:
   - Same `projects`, `modules`, `tasks`, `project_student` tables.
   - **Differs**: Main `ProjectDetails.js` exposes faculty/coordinator assignment, project closure, requirements editing, and GitHub verification; `StudentProjects.js` strips administrative controls, adds Active vs History project views (`project_lead` distinction), and links with Student Sprints/Reports/WorkLogs. Also `StudentController::updateTaskStatus` properly checks `module_student` / `tasks.assigned_to` ownership and blocks moving `completed` tasks without rework, whereas `ProjectTaskController::updateTaskStatus` does NOT check student task ownership.
6. **Similarity Level**: **Partially different**.
7. **Mergeable?**: **Partially (Project & Task view = Yes; Work Logs / Daily Reports = keep as scoped student endpoints).**

### Group 2D: Executive Proposal & Project/Faculty Assignment Duplication
- `DashboardController`, `DirectorController`, `DeveloperController` duplicate `GET /projects`, `GET /client-requirements`, and `POST /projects/{id}/assign-faculty` already present in `ProjectController`, `ClientRequirementController`, and `ProjectAssignmentController`. **Similarity**: **Partially different**. **Mergeable?**: **Yes.**

---

## Group 3: Design Studio (`Design` vs `StudentDesign`)

1. **Main Module**: `Design`
   - **Backend**: [Design/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Routes/api.php), [DesignController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Controllers/DesignController.php) (2,155 lines). Tables: `design_user_profiles`, `design_tickets`, `design_versions`, `design_comments`, `design_assets`, `design_audit_logs`, `design_notifications`, `design_brand_kits`.
   - **Frontend**: `frontend/src/modules/design/` (13 views including `DesignDashboard.js`, `DesignTickets.js`, `DesignTicketStudio.js` [1,044 lines], `DesignVersionControl.js`, `DesignBrandKit.js`, `DesignAssets.js`, `DesignUsers.js`, `DesignScheduling.js`).
2. **Duplicate Module**:
   - **Backend**: [Student/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Routes/api.php#L33-L41) → [StudentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Controllers/StudentController.php#L2986-L3609) (9 methods: `getDesignDashboard`, `getDesignTickets`, `getDesignTicketDetail`, `updateDesignTicketStatus`, `uploadDesignDeliverableVersion`, `addDesignTicketComment`, `resolveDesignTicketComment`, `resolveDesignCommentDirect`, `logDesignTime`).
   - **Frontend**: `frontend/src/modules/student/views/StudentDesign.js` (1,468 lines).
3. **Who Has Access**: `student` users whose `design_user_profiles.is_active == 1` (`hasActiveDesignMembership()`).
4. **What the Duplicate Contains**:
   - Ticket dashboard KPIs, assigned tickets list, ticket detail with active Brand Kit tokens (colors, typography, logos), version deliverable upload (`POST /student/design-tickets/{id}/versions`), comments + comment resolution, status update (`In Progress`, `Submitted`, `In Review`, `Revision`, etc., blocking `Approved`/`Closed`), time logging (`POST /student/design-tickets/{id}/time`).
5. **Identical vs Different**:
   - Queries the exact same `design_*` tables!
   - **Differs**:
     - `StudentController` correctly checks `hasActiveDesignMembership()`, restricts ticket listing/details to `assigned_to === $studentId`, and rejects `Approved`/`Closed` transitions cleanly via `getStudentId()`.
     - `DesignController` tries to enforce similar student restrictions via `$request->attributes->get('auth_user')`, which returns `null` (dead code!), and adds team capacity, user creation, ticket creation/assignment, approval/rejection, brand kit CRUD, asset library, and fortnight calendar.
     - `StudentDesign.js` combines `DesignDashboard.js` + `DesignTicketStudio.js` + inline brand-kit preview into one single 1,468-line view without admin/lead tabs.
6. **Similarity Level**: **Partially different** (subset clone).
7. **Mergeable?**: **Yes.** Fix `auth_user` lookup in `DesignController`, enforce `hasActiveDesignMembership()` / `view-design` + `design.*` permissions, and render `DesignTicketStudio.js` / `DesignDashboard.js` for active design students.

---

## Group 4: GitHub Tracking (`GithubHome.js` & `ProjectController` vs `StudentGithub` & `Faculty`)

1. **Main Module**: `Github` (`github_repositories` table)
   - **Backend**: No `Github/Routes/api.php`. Endpoints sit in `ProjectController` (`GET /projects/{id}/github`, `POST /projects/{id}/github/verify`).
   - **Frontend**: `frontend/src/modules/github/views/GithubHome.js` (static mock UI).
2. **Duplicates**:
   - `StudentController`: `getGithub`, `saveGithubUrl`, `saveGithubBranch`, `deleteGithubBranch`, `updateTaskGithub` + `frontend/src/modules/student/views/StudentGithub.js` (864 lines).
   - `FacultyController::verifyGithubRepository` (`POST /api/faculty/github-repositories/{id}/verify`, called from `FacultySprints.js` / `FacultyVerifyTasks.js`? Actually `verifyGithubRepository` exists on `/api/faculty/github-repositories/{id}/verify`).
3. **Who Has Access**: Non-students hit static `GithubHome.js`; students use `StudentGithub.js`; faculty/coordinator/director/developer can verify via `ProjectDetails.js` or `/api/faculty/...`.
4. **Identical vs Different**: `GithubHome.js` shows hardcoded placeholder repositories/commits, whereas `StudentGithub.js` and `ProjectController::getGithubRepo`/`verifyGithubRepo` read/write `github_repositories` + student branches + task commit/PR metadata (`tasks` table).
5. **Similarity Level**: **Different** (static mock vs real DB-backed implementation).
6. **Mergeable?**: **Yes.** Consolidate into a dedicated `Github` controller/module, retire the hardcoded `GithubHome.js` mock, and restrict verification to `faculty`/`coordinator` (not `view-github` generally).

---

## Group 5: Meetings & Project Chat (`Communication` Duplicates)

1. **Intended Main Module**: `Communication` (`meetings`, `meeting_participants`, `meeting_notes`, `chats`, `chat_participants`, `chat_messages`, `feedback` tables; **zero backend routes**; frontend `communication/routes.js` is a "Coming Soon" placeholder).
2. **Duplicates**:
   - **Meetings (3 copies)**:
     - Coordinator: `CoordinatorController::meetings`, `storeMeeting`, `updateMeetingStatus` + `CoordinatorMeetings.js` (593 lines)
     - Faculty: `FacultyController::getMeetings`, `createMeeting`, `updateMeetingStatus` + `FacultyMeetings.js` (779 lines)
     - Student: `StudentController::getMeetings`, `getCalendarEvents` + `StudentMeetings.js` (973 lines, read-only)
   - **Chat (2 copies)**:
     - Faculty: `FacultyController::getGroupChatMessages`, `saveGroupChatMessage`, `getProjectChatStudents`, `getIndividualChatMessages`, `saveIndividualChatMessage` + `FacultyChat.js` (968 lines)
     - Student: `StudentController::getChatMessages`, `saveChatMessage` + `StudentChat.js` (651 lines)
3. **Who Has Access**: `coordinator`, `faculty`, `student` (and `admin` via URL on `/coordinator/meetings`), though `/api/faculty/*` is unauthenticated and `/api/coordinator/meetings*` accepts `view-communication` from students/design heads.
4. **Identical vs Different**: All hit the same `meetings` / `chats` / `chat_messages` tables. `CoordinatorMeetings` and `FacultyMeetings` both schedule/cancel/complete meetings (`StudentMeetings` is read-only + calendar); `FacultyChat` supports group + 1-on-1 DMs while `StudentChat` supports group project chat.
5. **Similarity Level**: **Near copy**.
6. **Mergeable?**: **Yes.** Implement `Modules/Communication` routes/controllers and shared Meeting/Chat UIs gated by `view-communication` + write permission (`create-meeting`).

---

## Group 6: Notifications & System Audit Logs

### 6A: Notifications (5 Implementations on 2 Tables)
- **Main**: `Dashboard\Controllers\NotificationController` (`/api/notifications`, `/api/notifications/{id}/read`) + `DashboardLayout.js` top-bar bell drawer (`notifications` table).
- **Duplicates**:
  - `CoordinatorController::getNotifications` / `markNotificationRead` / `markAllNotificationsRead` + `CoordinatorNotifications.js` (307 lines)
  - `FacultyController::getNotifications` + `FacultyNotifications.js` (151 lines — hardcodes `'http://localhost:8000/api'`)
  - `StudentController::getNotifications` / `markNotificationRead` / `markAllNotificationsRead` + `StudentNotifications.js` (271 lines)
  - `DesignController::getNotifications` / `markNotificationRead` + `DesignNotifications.js` (347 lines — reads `design_notifications`, falls back to user `17`)
- **Similarity Level**: **Near copy** (all query `notifications` by user ID except Design's `design_notifications`). **Mergeable?**: **Yes** (single notification endpoint/component).

### 6B: Audit Logs (4 Views across 2 Tables)
- **Main**: `AdminUserController::auditLogs` (`/api/admin/audit-logs`, rendered inside `AdminUsers.js` Audit tab) & `DashboardController::getAuditLogs` (`audit_logs` table).
- **Duplicates**:
  - `dashboard/views/DirectorAuditLog.js` (122 lines)
  - `director/views/DirectorAuditLog.js` (122 lines, differs only by service import)
  - `developer/views/DeveloperAuditLog.js` (122 lines, differs only by service import)
  - `design/views/DesignAuditLog.js` (236 lines → `/api/design/audit-logs`, `design_audit_logs` table)
- **Similarity Level**: **Near copy** (`DirectorAuditLog` / `DeveloperAuditLog`). **Mergeable?**: **Yes.**

---

## Group 7: Profile & Password Management (`Auth` vs Portals)

1. **Main Module**: `Auth` (`AuthController::getProfile`, `updateProfile`, `changePassword`, `ProfilePhotoController` + `UserProfile.js`).
2. **Duplicates**:
   - `CoordinatorController::getProfile` / `updateProfile` / `changePassword` + `CoordinatorProfile.js` (245 lines)
   - `FacultyController::getProfile` / `updateProfile` / `uploadProfilePhoto` / `deleteProfilePhoto` / `changePassword` + **orphaned** `FacultyProfile.js` (538 lines — `faculty/routes.js` already switched to `UserProfile.js`!)
   - `StudentController::getProfile` / `updatePassword` + `StudentProfile.js` (565 lines — adds academic fields + calls `/api/auth/profile-photo` directly for photos!)
3. **Similarity Level**: **Near copy**.
4. **Mergeable?**: **Yes.** `AuthController::getProfile` ([L379–528](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Controllers/AuthController.php#L379-L528)) already loads `student_profiles` and `faculty_profiles`, and `faculty/routes.js` already migrated to `UserProfile.js`. Delete the legacy portal profile endpoints and views.

---

## Group 8: Directory, Certificates & Finance UI Wrappers

1. **Student Rosters (`Partially different`)**:
   - `Dashboard` / `Director` / `Developer` `getStudents` (`DirectorStudents.js`, reused directly by `/admin/students`) vs `CoordinatorController::students`/`storeStudent` (`CoordinatorStudents.js`, adds create-student + global track role display) vs `FacultyController::getStudents` (`FacultyStudents.js`, scoped to faculty's assigned projects).
   - **Mergeable?**: **Yes**, via one parameterized `/api/students` endpoint + shared roster view.
2. **Certificates (`Partially different`)**:
   - `CertificatesController::myCertificates` (`/api/certificates/mine`) duplicates `StudentController::getCertificates` (`/api/student/certificates`). Both query `certificates` by `student_id = auth_user['sub']`. `CertificatesHome.js` handles issuance; `StudentCertificates.js` (370 lines) handles student listing/download.
   - **Mergeable?**: **Yes** — route `StudentCertificates.js` directly to `/api/certificates/mine`.
3. **Finance Portal Wrappers (`Reused` / `Exact copy` / `Near copy`)**:
   - `coordinator/views/CoordinatorFinances.js` (12 lines): **Reused** (cleanly imports and delegates to `FinanceDashboard.js`).
   - `dashboard/views/DirectorFinance.js` & `director/views/DirectorFinance.js` (`D19E9BB6AA11`, 393 lines): **Exact copy** of each other, calling `/api/dashboard/finance` or `/api/director/finance` instead of reusing `FinanceDashboard.js`.
   - `developer/views/DeveloperFinance.js` (382 lines): **Near copy** calling `/api/developer/finance`.
   - **Mergeable?**: **Yes** — reuse `FinanceDashboard` in read-only mode everywhere (`CoordinatorFinances.js` pattern) once `view-finance-readonly` is enforced.
