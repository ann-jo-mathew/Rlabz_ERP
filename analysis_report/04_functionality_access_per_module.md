# Phase 4: Functionality Access per Module (`Functionality × Role`)

> **Baseline & Legend**
> Permissions shown reflect seeded defaults in [AdminUserController.php::ROLE_DEFAULTS](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Admin/Controllers/AdminUserController.php#L83-L124) and [DevUserSeeder.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/database/seeders/DevUserSeeder.php), evaluated across both **Frontend (FE)** UI/guards and **Backend (BE)** routes/controllers.
>
> | Code | Meaning |
> |---|---|
> | **Yes** | Allowed by both FE UI/router and BE controller/middleware |
> | **Partial** | Allowed only for own/assigned records, read-only, or conditionally gated (details in column/note) |
> | **No** | Blocked by both FE and BE |
> | **BE Open / FE Blocked** | Hidden/blocked in FE (`allowedRoles` / missing menu / guard), **but** BE accepts calls with any valid JWT (or unauthenticated for Faculty) |
> | **BE Restricted / FE Open** | UI exposes control/route, **but** BE rejects with `403`/`[]` |
> | **BE Overbroad** | BE accepts via loose permission (e.g., `view-projects` or `view-communication`), even though role lacks dedicated module UI |
> | **Static / Mock** | FE renders static hardcoded UI without calling a backend endpoint |

---

## 1. Admin Module (`/api/admin/*`, `/admin/*`)

**Backend**: [Admin/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Admin/Routes/api.php#L17-L29) → [AdminUserController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Admin/Controllers/AdminUserController.php) (`JwtMiddleware` + `checkAdmin()` requiring `role === 'admin'`, `system.admin`, or `admin.manage_users` at [L129–151](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Admin/Controllers/AdminUserController.php#L129-L151)).
**Frontend**: [admin/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/admin/routes.js#L1-L62), [AdminUsers.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/admin/views/AdminUsers.js).

| Functionality | Route / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| View admin overview KPIs | `GET /api/admin/overview` (`overview`) | **Yes** | No | No | No | No | No | No | No |
| List permissions catalog | `GET /api/admin/permissions-catalog` (`permissionsCatalog`) | **Yes** | No | No | No | No | No | No | No |
| List / search users | `GET /api/admin/users` (`index`) | **Yes** | No | No | No | No | No | No | No |
| View user detail & permissions | `GET /api/admin/users/{id}` (`show`) | **Yes** | No | No | No | No | No | No | No |
| Create user account | `POST /api/admin/users` (`store`) | **Yes** | No | No | No | No | No | No | No |
| Edit user account/role | `PUT /api/admin/users/{id}` (`update`) | **Yes** | No | No | No | No | No | No | No |
| Update per-user permissions | `PUT /api/admin/users/{id}/permissions` (`updatePermissions`) | **Yes** | No | No | No | No | No | No | No |
| Reset user password | `POST /api/admin/users/{id}/reset-password` (`resetPassword`) | **Yes** | No | No | No | No | No | No | No |
| Activate / suspend user | `PUT /api/admin/users/{id}/status` (`updateStatus`) | **Yes** | No | No | No | No | No | No | No |
| Delete user (if no dependencies) | `DELETE /api/admin/users/{id}` (`destroy`) | **Yes** | No | No | No | No | No | No | No |
| View admin audit logs | `GET /api/admin/audit-logs` (`auditLogs`) | **Yes** | No | No | No | No | No | No | No |

### Frontend vs Backend Mismatches (Admin)
- **Child `meta.allowedRoles` ignored by guard**: [admin/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/admin/routes.js) defines `meta.allowedRoles: ['admin']` on child routes, while [authGuard.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/core/guards/authGuard.js#L131-L135) checks `targetModule.allowedRoles` from `module-manifest.js` (same outcome for default `'admin'` role, but route-level overrides on children are not enforced by the router guard).
- **Sub-permission granularity vs `checkAdmin()`**: `PERMISSIONS_CATALOG` defines 4 distinct admin sub-permissions (`admin.manage_users`, `admin.manage_permissions`, `admin.reset_passwords`, `admin.audit_logs`), yet `checkAdmin()` allows any user with `admin.manage_users` to also call `updatePermissions`, `resetPassword`, and `auditLogs` (only preventing removal of `admin.manage_permissions`/`system.admin` from oneself at [L621](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Admin/Controllers/AdminUserController.php#L621)).
- **Dual `/admin/students` routing**: `/admin/students` renders `DirectorStudents` (calling `/api/dashboard/students`), which relies on `DashboardController` having no role check on GET endpoints.

---

## 2. Auth & Profile Module (`/api/auth/*`, `/profile`, `/*/profile`)

**Backend**: [Auth/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Routes/api.php#L20-L43) → [AuthController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Controllers/AuthController.php), [ProfilePhotoController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Controllers/ProfilePhotoController.php).
**Frontend**: [auth/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/auth/routes.js), [auth/profileRoutes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/auth/profileRoutes.js), [UserProfile.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/auth/views/UserProfile.js).

| Functionality | Route / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Register account (unauthenticated) | `POST /api/auth/register` | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** |
| Login (`@rajagiri.edu`) | `POST /api/auth/login` | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** | **Public** |
| Logout | `POST /api/auth/logout` | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |
| Refresh token | `POST /api/auth/refresh` | `501` | `501` | `501` | `501` | `501` | `501` | `501` | `501` |
| Current user `/me` | `GET /api/auth/me` (`permission:view-dashboard`) | **Yes** | **Yes** | **Yes** | **No** (403) | **No** (403) | **Yes** | **No** (403) | **No** (403) |
| Search active users (JWT) | `GET /api/auth/users` (`searchUsers`) | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |
| View own profile | `GET /api/auth/profile` | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |
| Update own profile (`name`, `phone`, `department`) | `PUT /api/auth/profile` | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |
| Change own password | `POST /api/auth/change-password` | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |
| View / Upload / Delete own photo | `GET/POST/DELETE /api/auth/profile-photo` | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** | **Yes** |

### Frontend vs Backend Mismatches (Auth & Profile)
- **Public `register` endpoint**: `POST /api/auth/register` is exposed without authentication, whereas [LoginView.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/auth/views/LoginView.js) only renders Sign In (user creation is done via Admin/Coordinator).
- **`/me` blocked for operational roles**: `GET /api/auth/me` enforces `permission:view-dashboard`, returning `403` for `coordinator`, `finance`, `faculty`, and `student` (FE never calls `/api/auth/me`; it uses `/api/auth/profile`).
- **Role-scoped `/users` search missing**: Any authenticated user (including `student`) can query `GET /api/auth/users` to enumerate active ERP accounts.
- **Hardcoded auto-login in FE services**: [DirectorService.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/director/services/DirectorService.js#L77-L80) and [DeveloperService.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/developer/services/DeveloperService.js#L77-L80) auto-authenticate with embedded credentials (`director@rajagiri.edu`/`director123`, `developer@rajagiri.edu`/`developer123`) when no token is present.

---

## 3. Dashboard / Director / Developer Portals (`/api/dashboard/*`, `/api/director/*`, `/api/developer/*`)

**Backend**:
- [Dashboard/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Routes/api.php#L13-L25) → [DashboardController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Controllers/DashboardController.php)
- [Director/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Director/Routes/api.php#L7-L17) → [DirectorController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Director/Controllers/DirectorController.php)
- [Developer/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Routes/api.php#L7-L20) → [DeveloperController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Controllers/DeveloperController.php)

| Functionality | Route Group (`/dashboard`, `/director`, `/developer`) | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| View KPI overview | `GET .../overview` | **Partial** (`/dashboard` FE ok; `/director` & `/developer` FE blocked, **BE Open**) | **Yes** (`/director`, `/dashboard`) | **Yes** (`/developer`, `/dashboard`) | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View projects catalog | `GET .../projects` | **Partial** (`/dashboard` FE ok; **BE Open**) | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View client proposals | `GET .../proposals` | **Partial** (`/dashboard` FE ok; **BE Open**) | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View executive finance summary | `GET .../finance` | BE Open / FE Blocked | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View audit logs | `GET .../audit-logs` | BE Open / FE Blocked | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View faculties & workload | `GET .../faculties` | BE Open / FE Blocked | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View client requirements | `GET .../client-requirements` | BE Open / FE Blocked | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View students & detail | `GET .../students`, `.../students/{id}` | **Yes** (`/admin/students` reuses UI + `/dashboard/students`) | **Yes** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| Accept / reject proposal | `POST .../proposals/{id}/status` | No (`403` on `/dashboard` & `/director`; **BE Open on `/developer`!**) | No (UI read-only; BE `403` on `/dashboard` & `/director`; **BE Open on `/developer`!**) | **Yes** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** |
| Start approved project | `POST .../projects/{id}/start` | No (`403` on `/dashboard` & `/director`; `403` on `/developer`) | No (`403`) | **Yes** (`canWriteProjects`) | No (`403`) | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Assign faculty mentor | `POST .../projects/{id}/assign-faculty` | No (`403` on `/dashboard` & `/director`; **BE Open on `/developer`!**) | No (`403` on `/dashboard` & `/director`; **BE Open on `/developer`!**) | **Yes** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** | No (`/dashboard`, `/director`); **BE Open on `/developer`!** |

### Frontend vs Backend Mismatches (Dashboard / Director / Developer)
- **Zero GET authorization across all 3 controllers**: Every GET route on `/api/dashboard/*`, `/api/director/*`, and `/api/developer/*` accepts **any** valid JWT regardless of role (even `student` or `faculty`).
- **`DeveloperController` omits `canWriteProjects()` on 2 write endpoints**: [DeveloperController::updateProposalStatus](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Controllers/DeveloperController.php#L713) and [DeveloperController::assignFaculty](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Controllers/DeveloperController.php#L817) do **not** call `canWriteProjects()`, unlike `startProject()` ([L778](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Developer/Controllers/DeveloperController.php#L778)) and `DashboardController` ([L710, L779, L960](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Controllers/DashboardController.php#L710-L960)). Any user with a JWT can hit `POST /api/developer/proposals/{id}/status` or `POST /api/developer/projects/{id}/assign-faculty`.
- **Unfiltered `DeveloperLayout` sidebar**: [DeveloperLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/developer/DeveloperLayout.js#L34-L62) renders all links without checking `permissions` (`dashboard/DirectorLayout.js` checks `permissions`).
- **`admin` blocked by guard on `/director` and `/developer`**: `admin` passes `view-dashboard` for `/dashboard` in `authGuard.js`, so [authGuard.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/core/guards/authGuard.js#L112-L114) explicitly hardcodes a block for `admin` on `/director` and `/developer`.

---

## 4. Project Module — Shared Core (`/api/projects/*`, `/projects/*`, `/admin/projects*`)

**Backend**: [Project/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Routes/api.php#L10-L28) → [ProjectController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectController.php), [ProjectAssignmentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectAssignmentController.php), [ClientRequirementController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ClientRequirementController.php), [ProjectTaskController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectTaskController.php).
**Frontend**: [project/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/routes.js), [ProjectDashboard.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDashboard.js), [ProjectCreate.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectCreate.js), [ProjectDetails.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDetails.js).

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| List projects (global vs assigned) | `GET /api/projects` (`index`) | **Yes** (Global) | **Yes** (Global) | **Yes** (Global) | **Yes** (Global) | **Partial** (FE open; BE returns `[]` lacking `project.view_global`/`assigned`) | **Partial** (FE open; BE returns `[]` lacking `project.view_global`/`assigned`) | **Partial** (Assigned only) | **Partial** (BE assigned; FE routes students to `/student/projects` instead) |
| View project details & modules/tasks | `GET /api/projects/{id}` (`show`) | **Yes** | **Yes** | **Yes** | **Yes** | No (`403` lacking `project.view_global`/`assigned`) | No (`403`) | **Partial** (Assigned only) | **Partial** (Assigned only; no `/projects/:id` nav in student UI) |
| Create project | `POST /api/projects` (`store`) | **Yes** | No (`403`) | **Yes** | **Yes** | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Close project (`status='completed'`) | `POST /api/projects/{id}/close` (`close`) | **Yes** | No (`403`) | **Yes** | **Yes** | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Assign faculty to project | `POST /api/projects/{id}/faculty` | **Yes** (`project.assign_faculty`) | No (BE `403`, despite `ROLE_DEFAULTS`!) | **Yes** | **No** (BE `403`, uses `developer` role bypass) | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Assign student to project | `POST /api/projects/{id}/students` | **Yes** (`project.assign_students`) | No (`403`) | **Yes** | **Yes** | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| View client requirements | `GET /api/projects/{id}/requirements` | **Yes** | **Yes** | **Yes** | **Yes** | No (`403`) | No (`403`) | **Yes** | **Yes** (BE allows; not in `ROLE_DEFAULTS['student']`) |
| Create / edit client requirements | `POST .../requirements`, `PUT .../requirements/{id}` | **Yes** | No (`403`) | **Yes** | **Yes** | No (`403`) | No (`403`) | **Yes** (per `ROLE_DEFAULTS`) | No (`403`) |
| Create module | `POST /api/projects/{id}/modules` (`storeModule`) | No (`403` explicit block) | No (`403` explicit block) | **Yes** (`project.module.create`) | No (No perm & FE hidden? Actually FE shows to `coordinator`!) | No (`403`) | No (`403`) | **Yes** (Assigned project) | No (`403`) |
| Update module status | `PATCH /api/projects/modules/{id}/status` | No (`403`) | **Yes** (BE allows!) | **Yes** | No (`403`) | No (`403`) | No (`403`) | **Yes** | No (`403`) |
| Create task in module | `POST /api/projects/modules/{id}/tasks` (`storeTask`) | No (`403` explicit block) | No (`403` explicit block) | **Yes** | No (`403`; **FE shows button to coordinator!**) | No (`403`) | No (`403`) | **Yes** | No (`403`) |
| Update task status | `PATCH /api/projects/tasks/{id}/status` | **Yes** (`project.task.update`) | No (`403`) | **Yes** | No (`403`; **FE shows action to coordinator!**) | No (`403`) | No (`403`) | **Yes** | **Yes** (**No project/task ownership check on BE!**) |
| Read project GitHub repo | `GET /api/projects/{id}/github` | **Yes** (BE Open to any JWT) | **Yes** | **Yes** | **Yes** | BE Open | BE Open | **Yes** | **Yes** |
| Verify project GitHub repo | `POST /api/projects/{id}/github/verify` | **Yes** (`view-github`) | **Yes** | **Yes** | **Yes** | No (`403`) | No (`403`) | **Yes** | **BE Overbroad!** (`student` holds `view-github`!) |

### Frontend vs Backend Mismatches (Project)
- **Coordinator UI shows Module/Task creation & verification that BE blocks (`403`)**: [ProjectDetails.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDetails.js#L16-L17) sets `canCreateTask` and `canCreateModule` to `true` for `role === 'coordinator'`, and [L339, L1041, L1377](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/project/views/ProjectDetails.js#L1041) enable block/verify task actions for `coordinator`. On the backend, [ProjectTaskController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectTaskController.php#L25-L37) intentionally excludes `coordinator` from `storeModule`, `storeTask`, `updateModuleStatus`, and `updateTaskStatus` (`403`), and `coordinator` lacks `project.module.create`, `project.task.create`, and `project.task.update` in `ROLE_DEFAULTS`.
- **Director permission contradictions**: `AdminUserController::ROLE_DEFAULTS['director']` grants `project.assign_faculty`, yet `ProjectAssignmentController` ([L19–20](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectAssignmentController.php#L19-L20)) blocks `director` with `403`. Conversely, `ProjectTaskController::updateModuleStatus()` ([L196](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectTaskController.php#L196)) explicitly allows `director` even though Director is read-only everywhere else.
- **`student` can verify GitHub repos on BE**: [ProjectController::verifyGithubRepo](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectController.php#L190) allows `in_array('view-github', $permissions)` — `student` has `view-github` in `ROLE_DEFAULTS`.
- **Student task status check unimplemented**: [ProjectTaskController::updateTaskStatus](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectTaskController.php#L159-L163) has only a comment (`// Check student assignments...`) and never verifies ownership, allowing a student to update any `taskId`.
- **`finance` & `design_head` empty list**: Both have `view-projects` in `ROLE_DEFAULTS` (enabling `/projects`), yet `ProjectController::index` returns `[]` because neither has `project.view_global` or `project.view_assigned`. Note also the bug at [L48–58](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectController.php#L48-L58): granting `project.view_assigned` to any non-faculty/non-student role returns all projects unfiltered.
- **`GET /api/projects/{id}/github` unchecked**: [ProjectController::getGithubRepo](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Project/Controllers/ProjectController.php#L174) performs no role/permission/assignment check.

---

## 5. Coordinator Module (`/api/coordinator/*`, `/coordinator/*`)

**Backend**: [Coordinator/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Coordinator/Routes/api.php#L6-L56) → [CoordinatorController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Coordinator/Http/Controllers/CoordinatorController.php).
**Frontend**: [coordinator/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/coordinator/routes.js), [CoordinatorLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/coordinator/CoordinatorLayout.js).

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| List / view projects | `GET /coordinator/projects`, `.../projects/{id}` | **Yes** (`view-coordinator`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) |
| Create project | `POST /coordinator/projects` (`store`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) |
| Start project | `POST /coordinator/projects/{id}/start` | **Yes** (`view-coordinator`) | No (`403`) | No (`403`) | **Yes** | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Close project (`status='closed'` + `project_closures`) | `POST /coordinator/projects/{id}/close` | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) |
| Assign / remove project students (`nova`/`orbit`/`spark`) | `POST/DELETE /coordinator/projects/{id}/students...` | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) |
| View / add requirements & changes | `GET/POST .../requirements`, `.../requirement-changes` | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** (`view-projects`) |
| List / create students | `GET/POST /coordinator/students` | **Yes** (`view-coordinator`/`view-student`) | No (`403`) | No (`403`) | **Yes** | No (`403`) | No (`403`) | No (`403`) | **BE Overbroad!** (`view-student`!) |
| Eligible students / current projects | `GET /coordinator/students/eligible`, `.../current-projects` | **Yes** | No (`403`) | No (`403`) | **Yes** | No (`403`) | No (`403`) | No (`403`) | **BE Overbroad!** (`view-student`!) |
| List faculty for project creation | `GET /coordinator/faculty` | **Yes** (`view-coordinator`/`view-projects`) | **BE Overbroad!** | **BE Overbroad!** | **Yes** | **BE Overbroad!** | **BE Overbroad!** | **BE Overbroad!** | **BE Overbroad!** |
| Meetings (list, schedule, update status) | `GET/POST /coordinator/meetings*` | **Yes** (`view-coordinator`/`view-communication`) | No (`403`) | No (`403`) | **Yes** | No (`403`) | **BE Overbroad!** (`view-communication`) | **BE Overbroad!** (`view-communication`) | **BE Overbroad!** (`view-communication`) |
| Daily/weekly reports (list, review, download, generate weekly) | `GET/POST /coordinator/reports*` | **Yes** (`view-coordinator`) | No (`403`) | No (`403`) | **Yes** | No (`403`) | No (`403`) | No (`403`) | No (`403`) |
| Coordinator notifications & profile/password | `GET/POST /coordinator/notifications*`, `/profile`, `/change-password` | Own JWT user (`sub`) | Own JWT user (`sub`) | Own JWT user (`sub`) | **Yes** (Own `sub`) | Own JWT user (`sub`) | Own JWT user (`sub`) | Own JWT user (`sub`) | Own JWT user (`sub`) |

### Frontend vs Backend Mismatches (Coordinator)
- **Critically overbroad `view-projects` check on write endpoints**: [CoordinatorController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Coordinator/Http/Controllers/CoordinatorController.php#L110-L532) passes `['view-coordinator', 'view-projects']` into `isAuthorized()` on `store` (L173), `assignStudent` (L216), `removeStudent` (L358), `storeRequirement` (L402), `storeRequirementChange` (L454), and `close` (L531). Because **every role** holds `view-projects` in `ROLE_DEFAULTS`, students, faculty, finance, and design heads are accepted on coordinator write endpoints at the API layer while blocked in the FE router (`view-coordinator` required).
- **`view-student` & `view-communication` leakage**: Similarly, `students`, `storeStudent`, `eligibleStudents`, `studentCurrentProjects` accept `view-student` (held by `student`), and `meetings`, `storeMeeting`, `updateMeetingStatus` accept `view-communication` (held by `faculty`, `student`, `design_head`).
- **Dual project close behavior**: `CoordinatorController::close()` sets `projects.status = 'closed'` and records `project_closures`, whereas `ProjectController::close()` sets `status = 'completed'` without `project_closures`.
- **Coordinator Reports UI disconnect**: [CoordinatorReports.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/coordinator/views/CoordinatorReports.js#L37-L79) does not call `/api/coordinator/reports` (`reports`, `reviewReport`, `generateWeeklyReport`); it builds client-side PDFs from `/api/coordinator/projects` and submits final completion documents to `/api/certificates/final-documents` and `/api/certificates/projects/{id}/final-document`.

---

## 6. Faculty Module (`/api/faculty/*`, `/faculty/*`)

**Backend**: [Faculty/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Routes/api.php#L6-L48) → [FacultyController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Http/Controllers/FacultyController.php).
**Frontend**: [faculty/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/routes.js), [FacultyLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/FacultyLayout.js).

> **CRITICAL**: `Faculty/Routes/api.php` has **no `auth.jwt` middleware** and `FacultyController` has **no role or permission checks**. When unauthenticated (or called without JWT, or with `?user_id=` / `?email=`), `getFacultyId()` ([L18–57](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Http/Controllers/FacultyController.php#L18-L57)) defaults to a requested `user_id`/`email` or the first faculty user (`?? 4`). Therefore, **all `/api/faculty/*` endpoints are BE Open / Publicly Exposed**; the table below reflects FE UI gating + BE assignment checks (when an identity resolves to a `project_faculty` row):

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Dashboard KPIs & charts | `GET /faculty/dashboard` | BE Open / FE no menu (`view-faculty` on admin) | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked | **Yes** | BE Open / FE Blocked |
| Assigned projects list & report | `GET /faculty/projects`, `.../projects/{id}/report` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** (Assigned) | BE Open |
| Project modules & tasks view | `GET /faculty/projects/{id}/modules-tasks` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Create/update module & assign students | `POST /faculty/projects/{id}/modules` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Remove student from module | `DELETE /faculty/modules/{moduleId}/students/{studentId}` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Create/assign task in module | `POST /faculty/tasks` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Verify / rework student task | `POST /faculty/tasks/{id}/verify` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** (Assigned project) | BE Open |
| Work logs (view, approve, rate, notify coordinator, CSV/HTML download) | `GET/POST /faculty/projects/{id}/work-logs*`, `/work-logs/{id}/*` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** (Assigned project) | BE Open |
| Student daily/weekly reports (list, review, file download, bulk download, feedback) | `GET/POST /faculty/reports*`, `.../student-reports/download`, `/feedback` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** (Assigned project) | BE Open |
| Client requirements & change requests (read-only) | `GET /faculty/projects/{id}/client-requirements`, `.../requirement-changes` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Students & Sprints lists | `GET /faculty/students`, `/faculty/sprints` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Meetings (list, create, update status) | `GET/POST /faculty/meetings*` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Verify student GitHub repo | `POST /faculty/github-repositories/{id}/verify` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Group & individual project chat | `GET/POST /faculty/chat/*` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Notifications | `GET /faculty/notifications` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **Yes** | BE Open |
| Legacy faculty profile/photo/password API | `GET/PUT/POST/DELETE /faculty/profile*`, `/change-password` | BE Open | BE Open | BE Open | BE Open | BE Open | BE Open | **BE Only** (FE routes to `UserProfile.js` / `/api/auth/*`; `FacultyProfile.js` orphaned) | BE Open |

### Frontend vs Backend Mismatches (Faculty)
- **Complete lack of authentication on `/api/faculty/*`**: [Faculty/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Routes/api.php#L6) omits `auth.jwt`, and `JwtMiddleware` never runs to populate `auth_user`. Even worse, `getFacultyId()` trusts `?user_id=` / `input('user_id')` and falls back to user #4, enabling unauthenticated impersonation and unauthorized writes (creating modules/tasks, approving work logs, verifying tasks/repos, messaging).
- **Conditional assignment check bypass (`$hasAnyAssignments`)**: Methods like `verifyTask()` ([L1870–1873](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Http/Controllers/FacultyController.php#L1870-L1873)) and `approveWorkLog()` ([L2608–2611](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Faculty/Http/Controllers/FacultyController.php#L2608-L2611)) only reject when `$hasAnyAssignments && !$isAssigned` — so any resolved user with zero `project_faculty` rows (e.g., an admin/student `user_id`) passes the check on **every** project, and `createModule()` / `createTask()` / `removeStudentFromModule()` do not check `project_faculty` at all.
- **Orphaned [FacultyProfile.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/views/FacultyProfile.js)**: Calls `/api/faculty/profile`, while [faculty/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/routes.js) maps `/faculty/profile` to `UserProfile.js` (`/api/auth/profile`).

---

## 7. Student Module (`/api/student/*`, `/student/*`)

**Backend**: [Student/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Routes/api.php#L6-L41) → [StudentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Controllers/StudentController.php).
*(Requires `auth.jwt`; `getStudentId()` reads JWT `sub` — **no `role === 'student'` or `view-student` check** on `/api/student/*` other than project/task ownership and `hasActiveDesignMembership()` on design routes.)*
**Frontend**: [student/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/routes.js), [StudentSidebar.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/views/StudentSidebar.js), [studentStore.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/store/studentStore.js).

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Student dashboard | `GET /student/dashboard` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** |
| Assigned projects & project tasks | `GET /student/projects`, `.../projects/{id}/tasks` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Assigned only) |
| Update module / task status | `POST /student/tasks/{id}/status` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Assigned module/task; blocks `completed` rework override) |
| View & create/save sprints & tasks | `GET/POST /student/sprints` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (`saveSprint` has no `project_lead` BE check!) |
| View, submit & download daily/weekly reports | `GET/POST /student/reports*` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Assigned project & task) |
| View & log work hours | `GET/POST /student/work-logs` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Assigned task) |
| View & save GitHub branches / task PR links | `GET /student/github`, `POST .../github/branch`, `DELETE .../branch/{id}`, `POST .../tasks/{id}/github` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Own branches) |
| Set/update main project GitHub repo URL | `POST /student/github` (`saveGithubUrl`) | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Partial** (`project_student.role === 'project_lead'` only) |
| View own earned certificates | `GET /student/certificates` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** |
| View meetings, calendar events & project chats | `GET /student/meetings`, `/calendar-events`, `GET/POST /chats/{id}*` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** (Assigned projects) |
| Notifications & profile/password | `GET/POST /student/notifications*`, `/profile`, `/change-password` | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | Own `sub` / FE blocked | **Yes** |
| Student Design workspace (9 endpoints) | `GET/POST/PATCH /student/design-*` | No (`hasActiveDesignMembership`) | No | No | No | No | Active member if row exists | No | **Conditional** (`design_user_profiles.is_active == 1`) |

### Frontend vs Backend Mismatches (Student)
- **`saveSprint()` lacks `project_lead` or project membership check**: [StudentController::saveSprint](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Controllers/StudentController.php#L352-L434) does **not** check whether the student belongs to `$projectId` or holds `project_lead` (and unconditionally deletes/re-inserts tasks on `$insertedModuleId`), whereas `saveGithubUrl()` ([L1192–1201](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Controllers/StudentController.php#L1192-L1201)) strictly enforces `project_lead`.
- **FE blocks non-students, BE only scopes by `sub`**: Non-student roles cannot open `/student/*` in the browser (`allowedRoles: ['student']` in `module-manifest.js`), yet any valid JWT passes `/api/student/*`.

---

## 8. Finance Module (`/api/finance/*`, `/finance/*`, `/{director|developer|dashboard|coordinator}/finance`)

**Backend**: [Finance/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Finance/Routes/api.php#L7-L34) → [FinanceController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Finance/Controllers/FinanceController.php), [PaymentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Finance/Http/Controllers/PaymentController.php), [SslStatusController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Finance/Controllers/SslStatusController.php).
**Frontend**: [finance/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/finance/routes.js), [FinanceLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/finance/layouts/FinanceLayout.js).

> **CRITICAL**: `Finance/Routes/api.php` has `auth.jwt` **only** — zero role checks and **zero enforcement of `view-finance` vs `view-finance-readonly`** in `FinanceController`, `PaymentController`, or `SslStatusController`. In addition, [FinanceLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/finance/layouts/FinanceLayout.js#L40-L60) renders all sidebar routes unconditionally and **none** of the Finance view files inspect `view-finance-readonly`.

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Finance dashboard KPIs & SSL alerts | `GET /finance/dashboard`, `/ssl-status`, `/ssl-renewal-history` | BE Open / FE Blocked | **Yes** (`/director/finance`, `/finance` allowed!) | **Yes** (`/developer/finance`, `/finance` allowed!) | **Yes** (`/coordinator/finance`, `/finance` allowed!) | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| View project finances, limits, invoices, transactions, payroll | `GET /finance/projects*`, `/invoices`, `/transactions`, `/student-payments`, `/faculty-payments`, `/student-hourly-rate*` | BE Open / FE Blocked | **Yes** (FE + BE Open) | **Yes** (FE + BE Open) | **Yes** (`FinanceDashboard` via `/coordinator/finance`; full `/finance` via `view-finance-readonly`!) | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| Create project finance & update allocations | `POST /finance/projects`, `POST /finance/projects/{id}/allocations` | BE Open / FE Blocked | **FE + BE Open!** (intended read-only!) | **FE + BE Open!** (intended read-only!) | **FE + BE Open!** (intended read-only!) | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| Create invoice | `POST /finance/invoices` | BE Open / FE Blocked | **FE + BE Open!** | **FE + BE Open!** | **FE + BE Open!** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| Record client / student / faculty payment | `POST /finance/client-payments`, `/student-payments`, `/faculty-payments` | BE Open / FE Blocked | **FE + BE Open!** | **FE + BE Open!** | **FE + BE Open!** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |
| Record hosting / maintenance / marketing / renew SSL / update hourly rate | `POST /finance/hosting-charges*`, `/maintenance-charges`, `/marketing-expenses`, `/student-hourly-rate` | BE Open / FE Blocked | **FE + BE Open!** | **FE + BE Open!** | **FE + BE Open!** | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked | BE Open / FE Blocked |

### Frontend vs Backend Mismatches (Finance)
- **`view-finance-readonly` is completely unenforced in both FE and BE**:
  - `module-manifest.js` lists `requiredAnyPermissions: ['view-finance', 'view-finance-readonly']` and `allowedRoles: ['finance', 'director', 'developer', 'coordinator']` for `/finance`.
  - [FinanceLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/finance/layouts/FinanceLayout.js) and Finance views (`ProjectFinance.js`, `InvoicesBills.js`, `StudentPayments.js`, `FacultyPayments.js`, `FinanceDashboard.js`, etc.) never check `permissions.includes('view-finance-readonly')` to disable write buttons or modals.
  - `FinanceController`, `PaymentController`, and `SslStatusController` have **zero** permission checks, so `director`, `developer`, `coordinator`, and any non-finance JWT holder (even `student` or `faculty` on the API) can create invoices, modify allocations, renew SSL, change hourly stipend rates, and record disbursements.

---

## 9. Design Module (`/api/design/*`, `/api/student/design-*`, `/design/*`, `/student/design`)

**Backend**: [Design/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Routes/api.php#L7-L56) → [DesignController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Controllers/DesignController.php); Student Design routes in [Student/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Routes/api.php#L33-L41) → [StudentController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Student/Controllers/StudentController.php#L2986-L3609).
**Frontend**: [design/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/design/routes.js), [DesignLayout.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/design/layouts/DesignLayout.js), [StudentDesign.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/views/StudentDesign.js).

> **CRITICAL**: `JwtMiddleware` stores the payload in `$request->merge(['auth_user' => $payload])` (array), NOT `$request->attributes`. In `DesignController.php`, almost every method calls `$request->attributes->get('auth_user')` (returning `null`) and reads `$auth->role` as an object — causing `role === 'student'` checks to fail silently and falling back to hardcoded user IDs (`17`, `3`, or `$ticket->requester_id`). **Only `getTickets()` (L161) falls back to `$request->get('auth_user')`**.

| Functionality | Endpoint / Route | admin | director / developer / coordinator / finance / faculty | design_head | student (default) | student (active design member) |
|---|---|---|---|---|---|---|
| Design Studio portal (`/design/*`) | `DesignLayout` + 13 views | FE Blocked (`allowedRoles`) | FE Blocked (`allowedRoles`) | **Yes** | FE Blocked | FE Blocked (unless also granted `view-design`, still blocked by `allowedRoles`) |
| Student Design workspace (`/student/design`) | `/api/student/design-*` | No (unless active row) | No | No (unless active row) | No (`403` `hasActiveDesignMembership`) | **Yes** (Assigned tickets, versions, status except `Approved`/`Closed`, comments, time log) |
| View dashboard, reports, calendar, assets, brand kit, team capacity | `GET /design/dashboard`, `/reports`, `/schedule/calendar`, `/assets`, `/brand-kit`, `/team-capacity`, `/users`, `/team-candidates`, `/audit-logs` | BE Open / FE Blocked | BE Open / FE Blocked | **Yes** | BE Open / FE Blocked | BE Open / FE Blocked (`/design`); uses `/student/design-dashboard` |
| List tickets (`getTickets`) | `GET /design/tickets` | BE Open | BE Open | **Yes** | Scoped to assigned (`[]`) | **Yes** (Assigned only via `getTickets` L161; also `/student/design-tickets`) |
| View ticket detail (`getTicketDetail`) | `GET /design/tickets/{id}` | BE Open | BE Open | **Yes** | **BE Open!** (`$auth` is `null` at L350!) | **Yes** (FE uses `/student/design-tickets/{id}`) |
| Create ticket / clone asset | `POST /design/tickets`, `POST /design/assets/{id}/clone` | BE Open | BE Open | **Yes** | BE Open (`requester_id=3` fallback) | BE Open |
| Assign / reassign ticket | `POST /design/tickets/{id}/assign`, `/reassign` | BE Open | BE Open | **Yes** | **BE Open!** (`$auth` is `null` at L427, L1929!) | **BE Open!** |
| Update ticket status (`Approved` / `Closed` / `On Hold` / `Cancelled`) | `PATCH /design/tickets/{id}/status` | BE Open | BE Open | **Yes** | **BE Open!** (`$auth` is `null` at L573!) | On `/student/design-tickets/{id}/status`: **Blocked** on `Approved`/`Closed` (L3302); on `/design/...`: **BE Open!** |
| Upload version / add or resolve comment | `POST /design/tickets/{id}/versions`, `/comments`, `PATCH /comments/{id}/resolve` | BE Open | BE Open | **Yes** | **BE Open!** (`$auth` is `null`) | **Yes** via `/student/design-tickets/*`; **BE Open** on `/design/*` |
| Approve / reject deliverable | `POST /design/tickets/{id}/approve`, `/reject` | BE Open | BE Open | **Yes** | **BE Open!** (`$auth` is `null` at L879, L959!) | **BE Open!** |
| Manage brand kits (`create`, `update`, `toggleStatus`) | `POST/PUT/PATCH /design/brand-kits*` | BE Open | BE Open | **Yes** | BE Open | BE Open |
| Manage design team (`addExistingUserToTeam`, `createNewDesignerAccount`, `toggleTeamMemberStatus`, `updateUserProfile`) | `POST/PATCH/PUT /design/team-members`, `/create-designer`, `/users/{id}/*` | BE Open | BE Open | **Yes** | **BE Open!** (`updateUserProfile` L1883 `$auth` is `null`; **note `createNewDesignerAccount` creates `users` rows with `role` = `student`/`developer` without admin permission!**) | **BE Open!** |

### Frontend vs Backend Mismatches (Design)
- **Dead-code authorization in `DesignController`**: Reading `$request->attributes->get('auth_user')` yields `null`, bypassing all student and self-approval prohibitions (`getTicketDetail`, `assignTicket`, `reassignTicket`, `updateTicketStatus`, `uploadVersion`, `approveDeliverable`, `rejectDeliverable`, `updateUserProfile`) and misattributing audit/version actors to user #17 or requester #3.
- **Privilege escalation via `/api/design/create-designer`**: Any authenticated caller (since no role check runs) can create a new ERP user (`student` or `developer`) and auto-grant `view-design` + `view-projects` (`DesignController.php` [L1761–1845](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Controllers/DesignController.php#L1761-L1845)).
- **Unfiltered `DesignLayout.js` sidebar**: Renders all 11 studio links regardless of `permissions` (`design.create`, `design.review`, `design.approve` are never checked anywhere in BE or FE).
- **FE `/design` blocked for `admin` & `student` via `allowedRoles`**: Even if an Admin grants `view-design` to a `student` or themselves, `module-manifest.js` (`allowedRoles: ['design_head']`) blocks `/design`; students only use `/student/design`.

---

## 10. Certificates Module (`/api/certificates/*`, `/api/student/certificates`, `/*/certificates`)

**Backend**: [Certificates/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Certificates/Routes/api.php#L6-L15) → [CertificatesController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Certificates/Http/Controllers/CertificatesController.php).
**Frontend**: [certificates/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/certificates/routes.js), [CertificatesHome.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/certificates/views/CertificatesHome.js), [StudentCertificates.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/views/StudentCertificates.js), [CoordinatorReports.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/coordinator/views/CoordinatorReports.js).

| Functionality | Endpoint / Method | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| List all certificates | `GET /api/certificates` (`index`) | **Yes** | **BE Overbroad** (`view-projects`) | **BE Overbroad** | **Yes** (`/coordinator/certificates`) | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** (`view-certificates-read` & `view-projects`) |
| View my own certificates | `GET /api/certificates/mine`, `GET /api/student/certificates` | **Yes** (own) | Yes (empty) | Yes (empty) | Yes (empty) | Yes (empty) | Yes (empty) | Yes (empty) | **Yes** (`/student/certificates`) |
| View certificate / student / project certificates | `GET /certificates/{id}`, `/projects/{p}`, `/students/{s}` | **Yes** | **BE Overbroad** (`view-projects`) | **BE Overbroad** | **Yes** | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** | Own only on `{id}` & `students/{s}` (L97, L147); **all on `/projects/{p}`**! |
| List eligible students for module | `GET /certificates/modules/{m}/eligible-students` | **Yes** | **BE Overbroad** | **BE Overbroad** | **Yes** | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** |
| **Issue new certificate** | `POST /api/certificates` (`store`) | **Yes** | **BE Overbroad!** (`view-projects`) | **BE Overbroad!** | **Yes** | **BE Overbroad!** | **BE Overbroad!** | **BE Overbroad!** | **BE Overbroad!** (`view-certificates-read` & `view-projects`) |
| List final project documents | `GET /certificates/final-documents` | **Yes** | **BE Overbroad** | **BE Overbroad** | **Yes** (`CoordinatorReports`) | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** | **BE Overbroad** |
| Save/submit final project document | `POST /certificates/projects/{p}/final-document` | No (`403` `isCoordinatorAuthorized`) | No (`403`) | No (`403`) | **Yes** (`CoordinatorReports`) | No (`403`) | No (`403`) | No (`403`) | No (`403`) |

### Frontend vs Backend Mismatches (Certificates)
- **Anyone with `view-projects` or `view-certificates-read` can issue certificates (`POST /api/certificates`)**: [CertificatesController::isAuthorized](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Certificates/Http/Controllers/CertificatesController.php#L51-L62) includes `view-certificates-read` and `view-projects`, and `store()` ([L193–196](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Certificates/Http/Controllers/CertificatesController.php#L193-L196)) only checks `isAuthorized()`. Thus a student can `POST /api/certificates` to issue certificates to themselves or other students even though FE hides `/certificates`.
- **Coordinator vs Admin write asymmetry**: `Coordinator` (`view-coordinator`) can both issue certificates and save final documents; `Admin` (`view-certificates`) can issue certificates in `/certificates`, **but** gets `403` on `saveFinalDocument` (`isCoordinatorAuthorized` checks only `role === 'coordinator'` or `view-coordinator`).
- **FE Issue modal depends on coordinator endpoint**: [CertificatesHome.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/certificates/views/CertificatesHome.js#L405-L451) fetches projects from `/api/coordinator/projects` (which only succeeds for non-coordinators because `CoordinatorController::index` allows `view-projects`).

---

## 11. GitHub Tracking Module (`/github`, `/*/github`, `/api/student/github*`, `/api/projects/{id}/github*`)

**Backend**: No dedicated `Github/Routes/api.php`. Live endpoints live inside:
- `ProjectController`: `GET /api/projects/{id}/github`, `POST /api/projects/{id}/github/verify`
- `FacultyController`: `POST /api/faculty/github-repositories/{id}/verify` (no `auth.jwt`!)
- `StudentController`: `GET /api/student/github`, `POST /api/student/github`, `POST /api/student/github/branch`, `DELETE /api/student/github/branch/{id}`, `POST /api/student/tasks/{id}/github`
**Frontend**: [github/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/github/routes.js) ([GithubHome.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/github/views/GithubHome.js)), [StudentGithub.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/student/views/StudentGithub.js).

| Functionality | Endpoint / View | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Shared `/github` page | `GithubHome.js` | **Static / Mock** | **Static / Mock** (`/director/github`, `/github`) | **Static / Mock** (`/developer/github`, `/github`) | **Static / Mock** | No | No | **Static / Mock** | Redirected/uses `/student/github` (or `/github` mock if URL typed!) |
| View student/project GitHub branches | `GET /student/github` (`StudentGithub.js`) | FE blocked | FE blocked | FE blocked | FE blocked | No | No | FE blocked | **Yes** |
| Set/update main project repository URL | `POST /student/github` (`saveGithubUrl`) | FE blocked | FE blocked | FE blocked | FE blocked | No | No | FE blocked | **Partial** (`project_lead` only in `project_student`) |
| Push / delete personal branch or link task PR | `POST/DELETE /student/github/branch*`, `POST /student/tasks/{id}/github` | FE blocked | FE blocked | FE blocked | FE blocked | No | No | FE blocked | **Yes** |
| Verify main GitHub repository | `POST /projects/{id}/github/verify` & `POST /faculty/github-repositories/{id}/verify` | **Yes** | **Yes** | **Yes** | **Yes** | No | **BE Open** (`/faculty/...`) | **Yes** | **BE Overbroad!** (`/projects/{id}/github/verify` accepts `view-github` + `/faculty/...` is unauthenticated!) |

### Frontend vs Backend Mismatches (GitHub)
- **Shared `GithubHome.js` is static mock data**: Non-student roles (`admin`, `director`, `developer`, `coordinator`, `faculty`) see hardcoded static cards/commits in `GithubHome.js`, while real repository/branch persistence only operates in `StudentGithub.js`, `ProjectDetails.js` (`/projects/{id}/github`), and `FacultyVerifyTasks.js` / `FacultySprints.js` (`/faculty/github-repositories/{id}/verify`).
- **Students can verify repos at API layer**: Both `POST /api/projects/{id}/github/verify` (checks `view-github`, held by `student`) and unauthenticated `POST /api/faculty/github-repositories/{id}/verify` allow students to self-verify repositories.

---

## 12. Communication, Notifications & Audit Modules

**Backend**:
- Shared Bell Notifications: [Dashboard/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Routes/api.php#L8-L11) → [NotificationController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Dashboard/Controllers/NotificationController.php) (`auth.jwt` only; scoped by JWT `sub`).
- Portal-specific meetings, chats & notifications inside `CoordinatorController`, `FacultyController`, `StudentController`, `DesignController`.
- `Communication` module: **Empty** (no backend routes).
**Frontend**: [communication/routes.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/communication/routes.js), `audit-notifications` placeholder, plus portal pages (`CoordinatorMeetings`, `CoordinatorNotifications`, `FacultyMeetings`, `FacultyChat`, `FacultyNotifications`, `StudentMeetings`, `StudentChat`, `StudentNotifications`, `DesignNotifications`, `DesignAuditLog`, `DirectorAuditLog`, `AdminAuditLogs`).

| Functionality | Endpoint / Portal View | admin | director | developer | coordinator | finance | design_head | faculty | student |
|---|---|---|---|---|---|---|---|---|---|
| Shared `/communication` & `/audit` UIs | `communication`, `audit-notifications` | Placeholder ("Coming Soon") | Placeholder (`/director/audit` is real) | Placeholder (`/developer/audit` is real) | Placeholder `/communication` | No | Placeholder `/communication` | Placeholder `/communication` | Placeholder `/communication` |
| Shared top-bar notification bell | `GET/POST /api/notifications*` | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) | **Yes** (Own `sub`) |
| Meetings (view) | `/{coordinator|faculty|student}/meetings` | **Yes** (`/coordinator/meetings`) | No | No | **Yes** | No | BE Overbroad (`/coordinator/meetings`) | **Yes** | **Yes** |
| Meetings (schedule / update status) | `POST /coordinator/meetings*`, `/faculty/meetings*` | **Yes** (`/coordinator/meetings*`) | **BE Open** (`/faculty/*`) | **BE Open** (`/faculty/*`) | **Yes** | **BE Open** (`/faculty/*`) | **BE Overbroad** (`/coordinator/meetings*`) | **Yes** | **BE Overbroad / Open!** (`view-communication` on `/coordinator/meetings*` + unauth `/faculty/meetings*`!) |
| Project group chat | `/faculty/chat/*`, `/student/chats/*` | Own `sub` / **BE Open** (`/faculty/*`) | BE Open (`/faculty/*`) | BE Open (`/faculty/*`) | BE Open (`/faculty/*`) | BE Open (`/faculty/*`) | BE Open (`/faculty/*`) | **Yes** | **Yes** (Assigned projects) |
| Faculty 1-on-1 student chat | `/faculty/chat/projects/{p}/individual/{s}` | **BE Open** | **BE Open** | **BE Open** | **BE Open** | **BE Open** | **BE Open** | **Yes** | No UI (must use group chat; `/faculty/*` BE open) |
| Portal notification pages | `/coordinator/notifications`, `/faculty/notifications`, `/student/notifications`, `/design/notifications` | Own `sub` / FE uses bell | Bell only | Bell only | **Yes** | Bell only | **Partial** (`DesignController::getNotifications` reads `$request->attributes->get('auth_user')` → falls back to user #17!) | **Yes** (No `auth.jwt`!) | **Yes** |
| Audit log views | `/admin/audit`, `/director/audit`, `/developer/audit`, `/design/audit` | **Yes** (`/admin/audit-logs`) | **Yes** (`/director/audit-logs`) | **Yes** (`/developer/audit-logs`; **BE Open GET**) | **BE Open** (via `/director` or `/design/audit-logs`) | **BE Open** | **Yes** (`/design/audit-logs`; **BE Open**) | **BE Open** | **BE Open** |

### Frontend vs Backend Mismatches (Communication, Notifications & Audit)
- **`DesignController::getNotifications()` hardcoded fallback**: Reads `$request->attributes->get('auth_user')` (returns `null`), so [DesignController::getNotifications](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Design/Controllers/DesignController.php#L1991) always fetches notifications for `user_id = 17` instead of the logged-in user.
- **Unrestricted meeting creation for Students / Design Heads**: `CoordinatorController::storeMeeting()` and `updateMeetingStatus()` accept `view-communication`, letting students and design heads create/cancel coordinator meetings via API; `/api/faculty/meetings*` has no auth at all.
- **Placeholder `communication` and `audit-notifications` modules**: Both modules exist in `module-manifest.js` and `ROLE_DEFAULTS`, but actual chat, meetings, notifications, and audit logs were built independently inside `coordinator/`, `faculty/`, `student/`, `design/`, `admin/`, and `director/`/`developer/`.
