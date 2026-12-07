# Phase 1: Project Overview & Architecture

## 1. Top-Level Structure

| Path | Purpose | Evidence |
|---|---|---|
| `backend/` | Laravel 9 modular monolith REST API (`nwidart/laravel-modules`) | [backend/composer.json](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/composer.json) |
| `frontend/` | Vite-bundled Vanilla JavaScript + HTML + CSS Single-Page Application | [frontend/package.json](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/package.json), [frontend/index.html](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/index.html) |
| `documentation/` | Project documentation assets/files | Root directory listing |
| Root files (`README.md`, `DESIGN.md`, `HOW_TO_ADD_A_MODULE.txt`, `MOCK_LOGIN_CREDENTIALS.txt`, `AWS_DEPLOYMENT_GUIDE.md`, `database_schema_dump.txt`, `seed_dummy_data.sql`, etc.) | Developer guides, schema dumps, seed SQL, and PDF generation/utility scripts | Root directory listing |

### Backend Folder Summary (`backend/`)
- `app/Http/Controllers/Controller.php`, `app/Models/User.php`, `app/Providers/` — Base Laravel skeleton (`AppServiceProvider` loads `Modules/*/Database/Migrations`, `RouteServiceProvider` mounts `Modules/*/Routes/api.php` and `Modules/*/routes/api.php` under `/api`).
  - Citations: [AppServiceProvider.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/app/Providers/AppServiceProvider.php#L28), [RouteServiceProvider.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/app/Providers/RouteServiceProvider.php#L31-L45)
- `config/` — `auth.php`, `cors.php`, `sanctum.php`, `database.php`, etc.
- `database/migrations/` (33 files), `database/seeders/` (9 files), `database/factories/UserFactory.php` — Incremental schema changes, Design module tables, role ENUM updates, and seeders.
- `routes/api.php` (`/api/health` and `/api/user` under `auth:sanctum`) and `routes/web.php` (`/` → `welcome` view).
- `Modules/` — 14 domain modules containing module-specific controllers, models, migrations, and API route files.

### Frontend Folder Summary (`frontend/`)
- `index.html` — Single HTML entry point mounting `<div id="app"></div>` and `/src/main.js`.
- `vite.config.js` — Defines `@` alias (`./src`) and dev proxy for `/api` and `/storage` → `http://127.0.0.1:8000`.
- `src/main.js` & `src/module-manifest.js` — Bootstraps `VanillaRouter` and declares the 16 module entries.
- `src/core/` — Shared config (`config/api.js`), router (`router/index.js`), auth store (`stores/auth.js`), route guard (`guards/authGuard.js`), shared layout (`layouts/DashboardLayout.js`), request cache (`utils/fetchCache.js`), chart loader, shared components (`ProfilePhotoEditor.js`, `profilePhoto.js`), and base styles.
- `src/modules/` — 15 modular feature folders (`admin`, `audit-notifications`, `auth`, `certificates`, `communication`, `coordinator`, `dashboard`, `design`, `developer`, `director`, `faculty`, `finance`, `github`, `project`, `student`).

---

## 2. Tech Stack, Authentication & Permission Architecture

| Component | Implementation | Evidence |
|---|---|---|
| **PHP / Laravel** | PHP `^8.2`, Laravel Framework `^9.19`, `nwidart/laravel-modules` `^9.0` | [backend/composer.json](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/composer.json#L8-L13) |
| **Frontend Stack** | Vanilla JS (ES modules), HTML, CSS, Vite `^8.2.2`, `chart.js`, `html2pdf.js`, `sweetalert2` | [frontend/package.json](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/package.json#L12-L20) |
| **Auth Guard Config** | `config/auth.php` defines default `web` session guard (`App\Models\User`); `routes/api.php` has one unused/legacy `auth:sanctum` `/api/user` route | [auth.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/config/auth.php#L16-L66), [routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/routes/api.php#L22-L24) |
| **Active Auth Method** | Custom stateless **HMAC-SHA256 JWT** signed with `config('app.key')` (30-day expiry) issued by `AuthController::login()` and verified by `JwtMiddleware` (`auth.jwt`) | [AuthController.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Controllers/AuthController.php#L43-L83), [AuthController.php::generateJwt](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Controllers/AuthController.php#L291-L312), [JwtMiddleware.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Middleware/JwtMiddleware.php#L19-L65) |
| **Permission Package** | **None** (`spatie/laravel-permission` is NOT installed). Permissions are stored as a JSON array in `users.permissions` | [composer.json](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/composer.json), [create_users_table.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Database/Migrations/2026_01_01_000000_create_users_table.php#L23) |
| **Policies & Gates** | **None defined** (`AuthServiceProvider::$policies` is empty; `boot()` has no Gates) | [AuthServiceProvider.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/app/Providers/AuthServiceProvider.php#L15-L29) |
| **Permission Middleware** | `RolePermissionMiddleware` (`permission:<key>`) exists in `Kernel.php`, but is only applied on one sample endpoint (`GET /api/auth/me`) | [Kernel.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/app/Http/Kernel.php#L64), [Auth/Routes/api.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Routes/api.php#L39-L42) |

---

## 3. Complete Module Inventory

| Module | Backend (`backend/Modules/`) | Backend Routes & Controllers | Backend Migrations / Models | Frontend (`frontend/src/modules/`) | Manifest (`module-manifest.js`) |
|---|---|---|---|---|---|
| **Admin** | `Admin` | `Admin/Routes/api.php` → `AdminUserController` | Uses `Modules\Auth\Models\User` & `users`/`audit_logs` | `admin` (`AdminUsers.js`, `routes.js`) | `/admin` (`sidebar: true`) |
| **Auth (+ Profile)** | `Auth` | `Auth/Routes/api.php` → `AuthController`, `ProfilePhotoController` | `create_users_table.php`, `User.php` (`App\Models\User` also exists in `app/Models/`) | `auth` (`LoginView.js`, `UserProfile.js`, `routes.js`, `profileRoutes.js`) | `/auth` & `/profile` (`sidebar: false`) |
| **Certificates** | `Certificates` | `Certificates/Routes/api.php` → `CertificatesController` | `Certificate`, `FinalProjectDocument`, `ProjectReport` + 5 module migrations | `certificates` (`CertificatesHome.js`, `certificateTemplate.js`, `routes.js`) | `/certificates` (`sidebar: true`) |
| **Communication** | `Communication` | **None** (`Routes/.gitkeep`, `Http/Controllers/.gitkeep`) | `Chat`, `ChatMessage`, `ChatParticipant`, `Feedback`, `Meeting`, `MeetingNote`, `MeetingParticipant` + 7 migrations | `communication` (`.gitkeep` only) | `/communication` (`sidebar: true`, no `loadRoutes`, renders "Coming Soon") |
| **Coordinator** | `Coordinator` | `Coordinator/Routes/api.php` → `CoordinatorController` | `ClientRequirement`, `ProjectClosure`, `ProjectFaculty`, `ProjectStudent`, `RequirementChange`, `StudentRole` + 7 migrations | `coordinator` (`CoordinatorLayout.js`, 9 views, `routes.js`) | `/coordinator` (`sidebar: true`) |
| **Dashboard** | `Dashboard` | `Dashboard/Routes/api.php` → `DashboardController`, `NotificationController` | `AuditLog`, `Notification` + 2 migrations | `dashboard` (`DirectorLayout.js`, `DirectorService.js`, 7 `Director*` views) | `/dashboard` (`sidebar: false`) |
| **Design** | `Design` | `Design/routes/api.php` → `DesignController` | No `Models/` or module `Database/`; tables created in `backend/database/migrations/2026_10_14_230000_*` & `2026_10_15_*` | `design` (`DesignLayout.js`, 13 `Design*` views, `routes.js`) | `/design` (`sidebar: true`) |
| **Developer** | `Developer` | `Developer/Routes/api.php` → `DeveloperController` | None (queries `projects`, `users`, `audit_logs`, etc.) | `developer` (`DeveloperLayout.js`, `DeveloperService.js`, 7 `Developer*` views) | `/developer` (`sidebar: true`) |
| **Director** | `Director` | `Director/Routes/api.php` → `DirectorController` | None (queries `projects`, `users`, `audit_logs`, etc.) | `director` (`DirectorLayout.js`, `DirectorService.js`, 7 `Director*` views) | `/director` (`sidebar: true`) |
| **Faculty** | `Faculty` | `Faculty/Routes/api.php` → `FacultyController` *(no `auth.jwt` middleware)* | `FacultyProfile` + 1 migration | `faculty` (`FacultyLayout.js`, 9 `Faculty*` views, `routes.js`) | `/faculty` (`sidebar: true`) |
| **Finance** | `Finance` | `Finance/Routes/api.php` → `FinanceController`, `PaymentController`, `SslStatusController` | 10 models, `FinanceService`, `MockFinanceRepository`, 16 migrations | `finance` (`FinanceLayout.js`, `FinanceService.js`, 9 views, `routes.js`) | `/finance` (`sidebar: true`) |
| **Github** | `Github` | **None** | `GithubRepository` + 1 migration | `github` (`GithubHome.js` static mock view, `routes.js`) | `/github` (`sidebar: true`) |
| **Project** | `Project` | `Project/Routes/api.php` → `ProjectController`, `ProjectAssignmentController`, `ClientRequirementController`, `ProjectTaskController` | `Project`, `Module`, `ModuleStudent`, `Task` + 6 migrations | `project` (`ProjectDashboard.js`, `ProjectCreate.js`, `ProjectDetails.js`, `routes.js`) | `/projects` (`sidebar: false`) |
| **Student** | `Student` | `Student/Routes/api.php` → `StudentController` | `StudentProfile`, `StudentReport`, `StudentWorkLog` + 7 migrations | `student` (`StudentSidebar.js`, `studentStore.js`, 12 views, `routes.js`) | `/student` (`sidebar: true`) |
| **Audit & Notifications** | *(none)* | *(none)* | Uses `Dashboard` `audit_logs`/`notifications` | `audit-notifications` (`.gitkeep` only) | `/audit-notifications` (`sidebar: true`, no `loadRoutes`, renders "Coming Soon") |

*(Note: `backend/app/Http/Controllers/` contains only the base `Controller.php`; all domain controllers live inside `backend/Modules/*/Controllers/` or `Http/Controllers/`.)*

---

## 4. Frontend–Backend Communication

1. **Base URL & Storage Resolution** ([frontend/src/core/config/api.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/core/config/api.js#L22-L35)):
   - `API_BASE` resolves to `${VITE_API_URL}/api` if set, `http://127.0.0.1:8000/api` when running on a local Vite dev port (`localhost`/`127.0.0.1` with non-80/443 port), or relative `/api` in production.
   - `STORAGE_BASE` follows the same rule with `/storage`.
   - `frontend/vite.config.js` also proxies `/api` and `/storage` to `http://127.0.0.1:8000`.
   - **Exception**: [FacultyNotifications.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/views/FacultyNotifications.js#L7) does not import `API_BASE` and falls back to hardcoded `http://localhost:8000/api`.
2. **HTTP Client Pattern**:
   - Native browser `fetch()` is used everywhere (no `axios` or `jQuery`).
   - API helpers/services:
     - `frontend/src/core/stores/auth.js` (`AuthStore::login` → `POST ${API_BASE}/auth/login`)
     - `frontend/src/core/utils/fetchCache.js` (`fetchWithCache`, `bustCache` — 30s in-memory GET cache)
     - `frontend/src/modules/finance/services/FinanceService.js` (`_fetch()` wrapper, clears `localStorage` and redirects to `/auth/login` on `401`)
     - `frontend/src/modules/director/services/DirectorService.js`, `frontend/src/modules/dashboard/services/DirectorService.js`, `frontend/src/modules/developer/services/DeveloperService.js`
     - `frontend/src/modules/student/views/studentStore.js` (`apiFetch()` wrapper)
     - Direct `fetch()` calls inside individual view files (`AdminUsers.js`, `ProjectDetails.js`, `Coordinator*`, `Faculty*`, `Design*`, `CertificatesHome.js`).
3. **Token Handling**:
   - On login, `AuthStore` saves `data.access_token` to `localStorage.getItem('token')` and `data.user` to `localStorage.getItem('user')` ([auth.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/core/stores/auth.js#L105-L106)).
   - Requests attach `Authorization: Bearer <token>`. File download endpoints (e.g., [FacultyVerifyTasks.js](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/frontend/src/modules/faculty/views/FacultyVerifyTasks.js#L840)) also pass `?token=<token>`, which `JwtMiddleware` accepts via `$request->bearerToken() ?: $request->query('token')` ([JwtMiddleware.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/Modules/Auth/Middleware/JwtMiddleware.php#L21)).
   - **CORS**: [backend/config/cors.php](file:///c:/Users/alber/Desktop/Rlabz/Rlabz_ERP/ERP/backend/config/cors.php#L18-L32) allows `paths: ['api/*', 'sanctum/csrf-cookie']`, `allowed_origins: ['*']`, `allowed_methods: ['*']`, `allowed_headers: ['*']`.
