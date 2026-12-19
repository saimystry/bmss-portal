# Benchmark School System Portal (`bmss-portal`) — Master Specification & Change Log

> **Living Specification:** This document (`spec.md`) is the single source of truth for **BenchmarkSchoolSystem-Portal (`bmss-portal`)** (currently branded in UI templates for *Benchmark School System, Westridge Campus*). All architectural decisions, domain workflows, database schemas, security rules, operational procedures, and ongoing development changes are maintained here.

---

## 1. Executive Summary

`bmss-portal` is a multi-role school management, academic assessment, admissions, fee billing, payroll, HR, and protected curriculum-delivery platform built on **PHP 8+**, **MariaDB (InnoDB)**, **Vanilla JavaScript**, and **Tailwind CSS v4**, paired with a **Python PDF page-watermarking renderer** and a native **.NET 8 Windows (`WinForms` + `WebView2`) DRM-style desktop viewer (`PlannerVaultViewer`)**.

The application avoids heavy backend frameworks in favor of direct Apache-served role-guarded PHP views backed by a single JSON/CSV REST-like dispatcher (`api.php`), strict transactional PDO queries, optimistic concurrency revisions, comprehensive audit logging, and a custom transactional snapshot backup/restore engine.

---

## 2. Technology Stack & Runtime Architecture

| Layer | Technology / Component | Purpose |
| :--- | :--- | :--- |
| **Web Server** | Apache 2.4 (`mod_rewrite`, `mod_headers`, `mod_ssl`) | Serves PHP entrypoints directly, blocks internal directories (`app`, `bin`, `database`, `deploy`, `viewer-app`, `node_modules`), rewrites legacy `.html` links to `.php`, and enforces CSP/security headers. |
| **Backend Runtime** | PHP 8.x (`strict_types=1`, `PDO` MySQL, `zlib`, `fileinfo`, `mbstring`) | Session authentication, RBAC page guards, JSON/CSV API controller (`ApiController` + 15 domain traits), SSE streaming, and CLI maintenance utilities. |
| **Database** | MariaDB / MySQL (`InnoDB`, `utf8mb4_unicode_ci`) | 85+ live relational tables enforcing foreign keys, unique constraints, monetary minor-unit integers (paisas), and checksum-verified sequential SQL migrations (`001`–`052`). |
| **Frontend Styling** | Tailwind CSS v4 (`@tailwindcss/cli` `4.3.0`) + modular domain CSS | Built from `assets/css/input.css` → `assets/css/app.css`, augmented by domain stylesheets (`admin-workspace.css`, `accounts-workspace.css`, `admissions-workspace.css`, `office-workspace.css`, `planners.css`, `curriculum.css`, `urdu-comments.css`, etc.) and dark-mode/accessibility overrides. |
| **Frontend Scripting** | Vanilla ES6+ JavaScript (`components/*.js`) + bundled vendor libs | Zero-SPA build step; each PHP page mounts dedicated JS modules. Vendor bundles in `assets/js/`: **ExcelJS 4.4.0**, **jsPDF 4.2.1**, **html2canvas 1.4.1**, **JSZip 3.10.2**. |
| **Typography** | Google Fonts (`Inter`, `Outfit`), FontAwesome 6.4, `jameel-noori-nastaleeq.ttf` | UI typography plus authentic Nastaleeq rendering for Urdu report-card teacher comments. |
| **Planner Renderer** | Python 3 + `pypdfium2` + `Pillow` (`bin/render-planner-page.py`) | Renders PDF pages on demand into watermarked JPEGs stamped diagonally and in a footer strip with the viewer's full name, username, and timestamp. |
| **Desktop Viewer** | C# / .NET 8 (`win-x64`, WinForms + `WebView2`, Inno Setup `.iss`) | `PlannerVaultViewer` (`viewer-app/`, installer at `viewer-download/PlannerVaultViewerSetup.exe`): custom URL protocol handler, Win32 screen-capture protection, low-level keyboard guard, and 15-second access heartbeat. |

---

## 3. Repository Directory & File Map

```text
bmss-portal/
├── .env / .env.example              # Runtime environment configuration (DB, session, backup dir, Python/font paths)
├── .htaccess                        # Directory lockdown, .html->.php fallback, CSP & security headers
├── create_rate_limits.sql           # Standalone helper SQL for rate_limits table
├── package.json / tailwind.config.cjs # Tailwind v4 & vendor JS copy scripts (build:css, build:vendor)
├── spec.md                          # Master project specification & living changelog (this file)
│
├── index.php                        # Redirects to login_page.php
├── login_page.php                   # Authentication screen
├── password-change.php              # Mandatory temporary-password & self-service password change screen
├── api.php                          # Main JSON/CSV/SSE API entrypoint (?path=...)
├── planner-viewer-api.php           # Dedicated endpoint for PlannerVaultViewer desktop app (?action=...)
│
├── [Teacher Portal Pages]
│   ├── dashboard.php                # Teacher overview, deadlines, quick stats
│   ├── classes.php                  # "My Teaching" assigned subject offerings & homeroom classes
│   ├── students.php                 # Read-only student directory for assigned sections
│   ├── mark_entry.php               # Formative/summative/grade entry, Urdu/English comments, submission
│   ├── attendance.php               # Per-assessment student attendance entry (homeroom teachers)
│   ├── team-lead-review.php         # Subject Team Lead review queue (2-business-day SLA tracking)
│   ├── report-cards.php             # Homeroom/subject report-card preview & incomplete SOR tracking
│   ├── analytics.php                # Grade analytics (shared across Teacher, Admin, Super Admin)
│   ├── planners.php                 # Curriculum planner library & teacher feedback / viewer launch
│   ├── staff-centre.php             # Staff notices, acknowledgements & operational alerts
│   └── settings.php                 # Theme (light/dark), font size, reduced motion preferences
│
├── [Admin & Super Admin Pages]
│   ├── admin-dashboard.php          # Submission tracker, live mark approvals, pending queues
│   ├── admin-teachers.php           # Teacher subject/HRT/team-lead assignments, CSV import, rollover, Replace Teacher
│   ├── admin-students.php           # Full student CRUD, family CNICs, photos, section moves, Excel import/export
│   ├── admin-exam-attendance.php    # Exam attendance case decisions & awarded marks/grades
│   ├── admin-exceptional-cases.php  # Subject exemptions, assessment exclusions, attendance day adjustments
│   ├── admin-report-cards.php       # Finalized report-card release, publication & batch PDF/ZIP generation
│   ├── admin-operations.php         # Redirects to admin-report-cards.php
│   ├── admin-analytics.php          # Teacher performance & review turnaround analytics
│   ├── admin-student-analytics.php  # School-wide student academic analytics
│   ├── superadmin-dashboard.php     # Executive system health, user/year overview, backup & error status
│   ├── admin-accounts.php           # User account provisioning, roles, workspace roles, password resets, duty transfer
│   ├── system-settings.php          # Academic years, classes, sections, subjects, grading bands, exam structures
│   ├── superadmin-report-template.php # Report card branding, layout, signatures & comment bank templates
│   ├── superadmin-voucher-template.php # Optional fee-charge period settings (HTML voucher printing retired)
│   ├── superadmin-results.php       # Historical results browser & administrative overrides across years
│   ├── superadmin-audit.php         # Immutable audit log explorer
│   └── superadmin-backups.php       # Manual backups, restore rehearsal, and destructive database restore
│
├── [Campus & Office Pages]
│   ├── campus-workspace.php         # Dynamic hub for Principal, Curriculum Team (overview/coverage/recent/feedback), Accounts, Admissions, and HR
│   ├── admission-applications.php   # Inquiry-to-enrollment pipeline, document verification, registration proof
│   ├── fee-structure.php            # Reusable Fee Structures (custom IDs), default/monthly rates, student assignments & arrangements
│   ├── fee-challans.php             # Admission fee challans, payment verification, CSV exports
│   ├── accounts-reconciliation.php  # Student Fee Register (monthly billing, receipts, allocations) & 1Bill CSV reconciliation
│   ├── hr-staff.php                 # HR staff personnel profiles & employment metadata
│   └── staff-payroll.php            # Salary history, recurring adjustments, batch payroll workflow & automation
│
├── app/                             # Backend core & domain traits
│   ├── bootstrap.php                # .env loader, Asia/Karachi timezone, HTTPS enforcement, strict session cookies
│   ├── database.php                 # Singleton PDO connection factory (utf8mb4, real prepared statements)
│   ├── http.php                     # HttpError exception, JSON/UTC serializer, formula-safe UTF-8 BOM CSV streamer
│   ├── auth.php                     # 8 roles, workspace switching, CSRF tokens, DB-backed login rate limiting
│   ├── page-guard.php               # Per-script role matrix, request lock acquisition, forced password-change redirect
│   ├── rate-limiter.php             # Per-user/resource 60s sliding-window API rate limiter
│   ├── database-backups.php         # Shared/exclusive file locks, repeatable-read gzipped JSONL snapshots, rehearsal & restore
│   ├── api-controller.php           # Central API router & core academic/admin/results/report-card handlers (~6.2k lines)
│   ├── student-exceptions.php       # In-memory resolver for student exemptions, exclusions & attendance adjustments
│   ├── exception-controller.php     # Exceptional case CRUD & dependent result recalculation
│   ├── operations-controller.php    # Operations sub-router (uses OperationsSchool & OperationsTools)
│   ├── operations-school.php        # Notices, support notes, calendar/attendance periods, cached backup health alerts
│   ├── operations-tools.php         # Exam structure change-impact previews & bulk marks import validation/commit
│   ├── planner-controller.php       # Curriculum planner sharing, offerings, teacher feedback, Python page render & viewer grants
│   ├── personnel-controller.php     # Student family profiles, CNIC/phone validation, student photos, HR staff profiles
│   ├── profile-photo.php            # Image decoding, resizing/normalization & blob storage helper
│   ├── admissions-dashboard.php     # Admissions KPIs, recent activity labels & unified applicant/student search
│   ├── admission-applications.php   # APP-###### lifecycle, 6-doc checklist, registration payment proof, enrollment
│   ├── admission-fees.php           # Admission challan state machine (draft/requested/issued/paid), payment verification
│   ├── fee-exports.php              # Filtered CSV export for admission fee challans
│   ├── fee-structure.php            # Legacy class/section fee structure compatibility endpoints
│   ├── fee-plans.php                # Reusable student fee plans (custom codes), default/month rates & student assignments
│   ├── fee-arrangements.php         # Per-student component discounts (fixed/%), unpaid bill revisions & installment schedules
│   ├── student-fee-register.php     # Monthly fee proposals, bill generation, late fees, charge-line receipts & reversals
│   ├── accounts-reconciliation.php  # 1Bill reference deduplication, receipt evidence blobs & CSV bank statement matching
│   ├── accounts-automation.php      # Scheduled daily payroll/accounts automation runner & dashboard status
│   └── payroll.php                  # Staff salary history, recurring allowances/deductions/tax, batch review & payout tracking
│
├── components/                      # Frontend JS modules, shared HTML partials & server-rendered UI snippets
├── assets/                          # Compiled CSS, domain stylesheets, Jameel Noori Nastaleeq font, bundled JS vendors
├── database/                        # Base schemas (schema.sql, schema_new.sql, bmss.sql) & migrations/ (001..052)
├── bin/                             # CLI tools: migrate.php, backup.php, create-super-admin.php, render-planner-page.py, PS1 tasks, student fixtures
├── deploy/                          # Production Apache vhost & .env templates (apache-public.conf.example, windows-production.env.example)
├── viewer-app/                      # .NET 8 C# source & Inno Setup script for PlannerVaultViewer
└── viewer-download/                 # Distributable PlannerVaultViewerSetup.exe
```

---

## 4. Security, Authentication & Concurrency Architecture

### 4.1 Environment & Transport Security
- **Direct-Connection Trust Model:** `app/bootstrap.php` and `app/auth.php` explicitly ignore spoofable proxy headers (`X-Forwarded-For`, `X-Forwarded-Proto`). TLS is detected strictly via `$_SERVER['HTTPS']`, and client IP throttling uses `$_SERVER['REMOTE_ADDR']`.
- **Production Hardening:** When `APP_ENV=production`, non-CLI HTTP requests abort immediately with `403 HTTPS is required for this portal.`, PHP error display is disabled, and session cookies enforce `Secure`, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, and `use_only_cookies=1`.
- **Content Security Policy & Apache Lockdown:** `.htaccess` blocks direct web access to internal directories and sensitive files, disables directory indexing, sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, and applies a restrictive CSP. *(Note: Ensure lowercase `spec\.md` is also matched in `.htaccess` `<FilesMatch>` on public case-sensitive regex setups before production exposure.)*

### 4.2 Session Integrity, CSRF & Throttling
- **Live Session Revalidation (`Auth::refreshUser`):** Every guarded page load and API request re-queries `users` and verifies:
  1. `is_active = 1`
  2. `credential_stamp` matches `SHA-256(password_hash)` (changing a password immediately invalidates other sessions and active PlannerVault viewer tokens)
  3. `restore_epoch` matches `DatabaseBackups::sessionEpoch()` (restoring a backup immediately signs out every user across the portal)
- **Forced Password Change:** Users flagged with `must_change_password = 1` are redirected to `password-change.php` on all pages and blocked (`403`) from non-auth API calls until changed.
- **CSRF Protection:** All mutating requests (`POST`, `PUT`, `PATCH`, `DELETE`) require a valid 64-hex `X-CSRF-Token` header verified via `hash_equals`.
- **Dual-Bucket Login Throttling:** `login_attempt_limits` enforces a 15-minute lockout after **5 failed attempts per username** or **30 failed attempts per client IP**, with a 180ms failure delay.
- **API Sliding-Window Rate Limiting:** `RateLimiter` (`rate_limits` table) caps authenticated API traffic to **100 requests / 60s** per user per top-level resource (and **300 requests / 60s** for `student-fees/photo` roster avatars).

### 4.3 Maintenance File Locking & Safe CSV Exports
- **Reader/Writer Portal Lock:** `DatabaseBackups::acquireRequestLock()` acquires a non-blocking shared `flock` (`LOCK_SH`) on `portal.lock` inside `BACKUP_DIR` for normal requests, and an exclusive `LOCK_EX` for `backups/restore` and `operations/imports/commit` (returning `503` with `Retry-After: 5` during maintenance). Long-lived SSE streams (`teacher-events`) and PDF renders release session/request locks while waiting or rendering so teachers are never blocked.
- **CSV Formula Injection Prevention:** `Http::csv()` prepends a UTF-8 BOM (`\xEF\xBB\xBF`) for Excel/Urdu compatibility and prefixes any cell starting with `=`, `+`, `@`, or non-numeric `-` with a leading apostrophe (`'`).

---

## 5. Role-Based Access Control (8 Roles)

| Role Key | Display Label | Switchable Workspace? | Core Responsibilities |
| :--- | :--- | :--- | :--- |
| `super_admin` | Super Admin | No | Full system control: user provisioning, teacher duty transfers/replacements, academic catalog & exam structure versioning, grading scales, report templates, historical results, audit log, and database backups/restores. |
| `admin` | Admin | No | Academic operations: final approval of marks, teacher assignments/rollover, student management, exam attendance cases, student exceptional cases, finalized report-card publication, and teacher/student analytics. |
| `teacher` | Teacher | No | Assigned subject marks & comments entry, homeroom assessment attendance, Subject Team Lead peer reviews (when designated), report-card previews, grade analytics, and viewing assigned curriculum planners. |
| `principal` | Principal / Headmaster / Headmistress | No | Campus executive workspace (`campus-workspace.php`) and read-only visibility into non-draft staff payroll batches (`staff-payroll.php`). |
| `curriculum_team` | Curriculum Team | No | Curriculum workspace (coverage metrics, gap detection, recent shares, teacher feedback charts) and uploading/targeting/withdrawing protected PDF planners (`planners.php`). |
| `accounts` | Accounts | Yes (`user_workspace_roles`) | Accounts dashboard, reusable Fee Structures (`fee-structure.php`), discounts & installment schedules, Admission Fee Challans, Student Fee Register & 1Bill CSV reconciliation, and Payroll preparation/disbursement. |
| `admission_officer` | Admission Officer | Yes (`user_workspace_roles`) | Admissions dashboard, inquiry-to-enrollment application pipeline, document verification, registration payment proofs, Student Management, and requesting Admission Fee Challans. |
| `hr` | HR | Yes (`user_workspace_roles`) | HR workspace, staff personnel profiles (`hr-staff.php`), and reviewing assigned payroll batches (`staff-payroll.php`). |

> **Workspace Switching:** Users whose primary role is in `['admission_officer', 'accounts', 'hr']` can be granted secondary office roles in `user_workspace_roles` and switch active workspaces seamlessly via `POST api.php?path=auth/workspace` (audited as `workspace_switched`).

---

## 6. Core Domain Specifications & Workflows

### 6.1 Academic Catalog, Exam Structures & Grading Engine
- **Academic Years:** Managed with statuses (`planned`, `active`, `archived`). Archived years are read-only; teachers can view historical years only if they held an assignment in that year.
- **Subjects:** Support two `grading_mode` types:
  - `marks` — numeric formative/summative entry mapped to configurable `numeric_grade_bands`.
  - `grade` — direct qualitative grade selection from `subject_grade_options`.
- **Versioned Exam Structures (`exam_structure_versions` & `assessments`):**
  - Structures are versioned per `(academic_year_id, class_id)`. Each assessment carries a `stable_key` across versions.
  - Removing a `stable_key` from the latest structure version soft-disables that assessment (and transitively blocks calculated/blended assessments that depend on it) without deleting historical data, enabling lossless restoration.
  - Supports direct entry assessments (formative + summative max marks), **calculated assessments** (`assessment_calculation_sources` + provenance in `result_calculation_inputs`), and **overall blends** (`assessment_overall_blend_sources` + `result_overall_blend_inputs`).
  - When a structure edit changes max marks after results exist, `result_structure_conflicts` tracks and resolves impacted result sets.

### 6.2 Teacher Assignments, Team Lead SLA & Duty Handover
- **Assignments (`admin-teachers.php`):** Manages active-year `teacher_assignments` (per `subject_offering`), `homeroom_assignments` (HRT per section), `temporary_homeroom_coverages` (dated cover windows), and `teacher_subject_leads` (per class + subject).
- **Bulk Operations:** Supports workload counters, conflict warnings, atomic CSV import/export (`class_name,section_name,subject_name,teacher_username`), and safe empty-slot rollover into the active year.
- **Two-Tier Result Approval Routing:**
  - *Standard Teacher Submission:* `draft` → `submitted` (routes to assigned Subject Team Lead) → Lead approves (`team_approved` / forwarded to Admin) or returns (`returned`) → Admin gives final approval (`approved`) or returns.
  - *Subject Lead Self-Submission:* Automatically bypasses self-review and routes directly to Admin.
  - *SLA Tracking:* Team Lead review queues track a **2-business-day target** (excluding weekends), flagging due-soon and overdue submissions and reporting reviewer turnaround averages.
- **Replace / Transfer Teacher Workflow:**
  - Before deactivating an active teacher or changing their role, Super Admin transfers active subject duties (including editable draft/returned result sets with revision history), homeroom duties (including temporary coverages), and subject-lead assignments to one or more replacement teachers.
  - Submitted and approved result sets retain original teacher attribution, while pending submissions affected by lead changes follow handover review rules. Every transfer is previewed before confirmation and recorded in `audit_logs` with actor display-name snapshots.

### 6.3 Marks Entry, Attendance, Exceptional Cases & Live SSE
- **Revisioned Result Sets:** Every save/submission creates or updates `result_sets`, `result_revisions`, `student_result_rows` (including English and Nastaleeq Urdu teacher comments from `report_card_comment_templates`), and `result_approvals`.
- **Latest Logical Version Selection:** Submission trackers and report cards evaluate `latestLogicalResultSql()` so newer saved structure-version results supersede older versions for the same `(offering_id, stable_key)`. Drafts and lead-pending submissions remain read-only in Admin review views.
- **Assessment Attendance (`attendance.php` & `admin-exam-attendance.php`):** Homeroom teachers record total/attended school days per assessment (`assessment_attendance_rows`), while Admin adjudicates special exam-attendance cases (`exam_attendance_cases`).
- **Student Exceptional Cases (`admin-exceptional-cases.php`):** Supports `subject_exemption`, `assessment_exclusion`, and `attendance_adjustment` (custom `eligible_days`). Active cases automatically zero out `eligible_maximum`, mark `exam_attendance = 'exempt'`, and trigger recalculation of dependent calculated/blended results.
- **Live Teacher Notifications (`teacher-events`):** 20-second non-blocking Server-Sent Events loop pushing `teacher-state` SHA-256 stamps whenever result statuses, review notes, assignments, or student exception cases change, or `access-ended` on session/role revocation.

### 6.4 Report Cards, SOR Withholding & School Operations
- **Report Card Release Rules (`report-cards.php`, `admin-report-cards.php`):**
  - Only **Admin-approved (`approved`)** results appear on finalized report cards.
  - Missing active-roster student rows or pending approvals block section release.
  - Incomplete **SOR (struck-off roll / non-active)** student cards are counted and withheld individually without blocking the remaining approved cards in that section.
- **Templates & Client-Side Export:** `superadmin-report-template.php` configures headers, watermarks, grading legends, and signatories; `html2canvas` + `jsPDF` + `JSZip` generate printable PDFs and bulk section ZIPs.
- **Operations & Cached Backup Health (`app/operations-school.php`, `app/operations-tools.php`):**
  - Provides staff notices (`staff_notice_receipts`), student support notes, exam change-impact previews (`operations_previews`), and validated bulk mark imports.
  - The global notices banner caches verified backup health metadata (`noticeStatus`) for up to **1 hour**, invalidating automatically on snapshot creation, schedule updates, or job state changes while preserving full byte-verification on cold checks, backup listings, and restores.

### 6.5 Student Records, Data Validation & Admissions Pipeline
- **Strict Identity & Contact Standards:**
  - **Admission Numbers:** Enforced everywhere (UI forms, API, Excel bulk import) as `BES-##-####` (e.g., `BES-24-0213`, Benchmark Education System). Changes are tracked in `student_admission_number_history`.
  - **Phone Numbers:** All student, father, mother, legal-guardian, and emergency-contact numbers must match Pakistan local mobile format `03XXXXXXXXX` (11 digits, no hyphens/spaces/country code).
  - **Family CNICs:** Optional 13-digit CNICs for father, mother, legal guardian, and emergency contact; accepts `#####-#######-#` or raw 13 digits and stores normalized 13 digits (`student_family_profiles`). Supports deceased/unavailable parent scenarios with designated legal guardians.
  - **Bulk Excel Import:** Generates an ExcelJS template with per-column data validations/dropdowns and re-validates every cell server-side atomically before committing.
- **Admission Applications (`admission-applications.php`):**
  - Numbered `APP-000001` (`APP-######`), progressing through `inquiry` → `applied` → `review` → `accepted` / `waitlisted` / `closed` → `enrolled`.
  - Tracks a 6-item required document verification checklist (SLC, Result Sheet, attested B-Form, Father CNIC, Mother CNIC, Passport Photos) with optional provisional enrollment deadlines (`provisional_until`, `provisional_reason`) auto-cleared once all required documents are verified.
  - Supports cash (`office`) and `bank_transfer` registration fee collection with SHA-256 payment-signature-bound JPG/PNG/PDF proof uploads (`admission_registration_proofs`, up to 3 MB).

### 6.6 Fee Structures, Arrangements, Challans, Register & 1Bill Reconciliation
- **Reusable Student Fee Structures (`fee-structure.php` / `app/fee-plans.php`):**
  - Accounts defines reusable `fee_plans` with custom alphanumeric Structure IDs (`code`, e.g., `STD-2026-A`) and names.
  - Stores PKR minor-unit amounts (`fee_plan_rates`) across components (Registration, Admission, Security, Annual, Tuition, ICT, LMS, Adjustment, etc.) as either a **Default** rate (`effective_from` onward) or a **Monthly Exception** (`rate_kind = 'month'`).
  - Students are explicitly assigned to a structure from an effective month (`student_fee_plan_assignments`) with optimistic revision checks (`expected_assignments`); class/section rates are never used as an implicit billing fallback.
- **Per-Student Fee Arrangements (`app/fee-arrangements.php`):**
  - **Discounts (`student_fee_discounts`):** Fixed PKR or basis-point percentage discounts per fee component over a date range, including audited application/revision against existing unpaid bills.
  - **Installment Plans (`student_fee_installment_plans`):** Splits one-time/annual components or reschedules unpaid arrears from an origin bill (`origin_bill_id`) across dated monthly installments; schedules lock once billed.
- **Admission Fee Challans (`fee-challans.php` / `app/admission-fees.php`):**
  - Workflow: Admission Officer requests challan → Accounts issues challan (with 1Bill invoice number & due date) → Accounts verifies payment (1Bill, bank transfer, cash, etc., with optional receipt evidence blob) → Admission confirmed & filtered CSV export available (`app/fee-exports.php`). *(Legacy HTML voucher templates and print routes were retired in Migration 033 and return `410`.)*
- **Student Fee Register & 1Bill Reconciliation (`accounts-reconciliation.php` / `app/student-fee-register.php`):**
  - Historical enrollment-aware billing roster (`student_enrollment_history`) proposes and generates monthly `student_fee_bills`, preventing double-charging across registration, admission challans, and installments via `student_fee_claims`.
  - Computes dynamic late fees (`late_fee_policy_minor` / `fine_minor` / `retained_fine_minor`) after `due_on`, tracks per-line payment allocations in `student_fee_receipts` (with reversal support), and reconciles uploaded **1Bill bank statement CSVs** (`preview` → `confirm`) with global reference deduplication (`one_bill_payment_references`).

### 6.7 HR Staff Profiles & Payroll
- **Personnel Profiles (`hr-staff.php`):** Stores extended employee records (`staff_profiles`) linked to `users` (`employee_number`, designation, joining date, contact/CNIC metadata).
- **Payroll Engine (`staff-payroll.php` / `app/payroll.php`):**
  - Effective-month `staff_salary_history` and `payroll_recurring_adjustments` (allowance, deduction, tax) plus per-batch adjustments (advance, attendance).
  - Enforces **maker-checker separation of duties**: the Accounts preparer and the designated Accounts/HR `reviewer_id` must be different active users. Principal and assigned HR reviewers inspect non-draft batches (with payment references redacted outside Accounts).
  - Supports scheduled monthly auto-draft generation (day 20–28 or last day of month) executed via `AccountsAutomation`.

### 6.8 Curriculum Planners & PlannerVault Protected Viewer
- **Planner Sharing & Coverage (`planners.php`, `campus-workspace.php`):**
  - Curriculum Team (or Super Admin) uploads PDF planners (stored outside public web access) targeted to specific `subject_offerings` (or class-wide scopes) and monitors section-by-section coverage gaps and 5-question teacher satisfaction ratings (`usefulness`, `clarity`, `alignment`, `timing`, `materials`, 1–5 scale, optional anonymous comments).
- **DRM-Style Delivery Architecture:**
  - Curriculum managers can preview watermarked pages inline; Teachers and Admins open planners exclusively via **PlannerVaultViewer**.
  - Clicking open issues a **2-minute single-use `launch` token** (`campus_planner_viewer_grants`), invoking the desktop app via custom URI protocol.
  - `PlannerVaultViewer` redeems the launch token at `planner-viewer-api.php?action=redeem` for a **4-hour `session` token**, enables Win32 window capture protection (`SetWindowDisplayAffinity`), installs a foreground keyboard hook blocking print/capture shortcuts, disables WebView2 DevTools/context menus/accelerators, fetches server-rendered watermarked JPEG pages (`action=page`), pings `action=heartbeat` every 15s (75s offline grace), and deletes the grant immediately on window close or planner withdrawal.

---

## 7. API Surface Summary

### 7.1 Main Portal API (`api.php?path=<resource>/...`)
| Resource Prefix | Allowed Roles | Primary Capabilities |
| :--- | :--- | :--- |
| `auth/*` | Public / All | `csrf`, `login`, `logout`, `me`, `password-change`, `workspace` (role switch) |
| `bootstrap` | Authenticated | Active/selected academic year, classes, sections, subjects, grade options, exam structures, user session context |
| `school/*` | `super_admin` (writes), Staff (reads) | Academic years, classes, sections, subjects, grading scale (`numeric_grade_bands`) |
| `admin/*` | `admin`, `super_admin` | Dashboard tracker, user accounts (`super_admin`), teacher assignments, CSV import, rollover, teacher replacement/handover |
| `teachers/*` | `teacher`, `admin`, `super_admin` | Assigned offerings, homeroom rosters, team-lead review queues & SLA stats |
| `teacher-events` | `teacher` | Non-blocking SSE live state notifications |
| `exams/*` | `admin`, `super_admin`, `teacher` | Versioned exam structures, assessment dependencies, conflict checks |
| `results/*` | `teacher`, `admin`, `super_admin` | Marks/grades/comments save, submit, team-lead review, admin approve/return, historical results |
| `attendance/*` | `teacher`, `admin`, `super_admin` | Per-assessment homeroom attendance & admin exam-attendance cases |
| `exceptional-cases/*` | `admin`, `super_admin` | Subject exemptions, assessment exclusions, attendance eligibility overrides |
| `report-cards`, `report-template` | `teacher`, `admin`, `super_admin` | Report card data assembly, SOR withholding checks, template configuration (`super_admin`) |
| `analytics` | `teacher`, `admin`, `super_admin` | Subject, class, student, and teacher performance analytics |
| `students/*` | `admin`, `super_admin`, `admission_officer`, `teacher` (read) | Student CRUD, section moves, family CNIC profiles, profile photos, Excel bulk import |
| `staff-profiles/*` | `hr`, `super_admin` | HR staff personnel directory & profile updates |
| `applications/*` | `admission_officer` | Admission applications CRUD, registration payment proof upload/view, document checklist, enrollment |
| `fee-challans/*` | `accounts`, `admission_officer`, `admin`, `super_admin` | Admission fee challan requests, issuance, payment verification, receipt download, CSV export |
| `fee-plans/*` | `accounts` | Reusable fee structures (custom IDs), default/month rates, student assignments, discounts & installments (`fee-plans/arrangements`) |
| `fee-structure/*`, `fee-charge-periods` | `accounts`, `super_admin` | Class/section fee structure defaults & optional voucher charge period windows |
| `student-fees/*` | `accounts` | Student Fee Register billing proposals, monthly bill generation, charge-line receipts, reversals, roster photos |
| `accounts-reconciliation/*` | `accounts` | 1Bill bank CSV statement `preview` and `confirm` batch payment matching |
| `accounts-dashboard` | `accounts`, `admission_officer` | Office workspace KPIs, automation status, recent admissions/accounts activity |
| `payroll/*` | `accounts`, `hr`, `principal` | Payroll setup, reviewer assignment, auto-schedule, salary history, recurring items, batch generation & approval |
| `planners/*` | `curriculum_team`, `teacher`, `admin`, `super_admin` | Planner upload/share, withdrawal, inline render (`curriculum_team`/`super_admin`), viewer launch token, teacher feedback |
| `operations/*` | `teacher`, `admin`, `super_admin` | Staff notices, cached backup alerts, support notes, change-impact preview, bulk marks import |
| `preferences` | Authenticated | User UI preferences persistence |
| `audit` | `super_admin` | Filtered immutable audit log queries |
| `backups/*` | `super_admin` | Snapshot listing, manual backup `create`, clone `rehearse`, password-verified `restore` |

### 7.2 Planner Viewer API (`planner-viewer-api.php?action=<action>`)
- `POST ?action=redeem` — Exchanges single-use 2-minute `launch` token for 4-hour `session` token + planner metadata.
- `GET ?action=page&number=N` (`X-Session` header) — Renders and streams watermarked JPEG for page `N` (`X-Page-Count` header).
- `POST ?action=heartbeat` (`X-Session` header) — Validates active grant (or deletes grant immediately when `closing=1`).
- `POST ?action=rendered` / `POST ?action=event` — Audits `planner_opened` and viewer security telemetry.

---

## 8. Database Schema Inventory

The database uses **InnoDB** across all tables (`database/bmss.sql` baseline + sequential migrations `database/migrations/001-*.sql` through `052-*.sql` tracked in `schema_migrations`).

- **Identity, Security & System:** `users`, `user_workspace_roles`, `user_preferences`, `login_attempt_limits`, `rate_limits`, `audit_logs`, `application_errors`, `schema_migrations`.
- **Academic Structure & Roster:** `academic_years`, `classes`, `sections`, `subjects`, `subject_grade_options`, `numeric_grade_bands`, `subject_offerings`, `teacher_assignments`, `teacher_profiles`, `teacher_subject_leads`, `homeroom_assignments`, `temporary_homeroom_coverages`, `students`, `student_family_profiles`, `student_photos`, `student_enrollments`, `student_enrollment_history`, `student_admission_number_history`, `student_support_notes`.
- **Assessments, Marks, Attendance & Reports:** `exam_structure_versions`, `assessments`, `assessment_calculation_sources`, `assessment_overall_blend_sources`, `result_sets`, `result_revisions`, `student_result_rows`, `result_calculation_inputs`, `result_overall_blend_inputs`, `result_approvals`, `result_structure_conflicts`, `assessment_attendance`, `assessment_attendance_rows`, `exam_attendance_cases`, `student_exception_cases`, `report_card_templates`, `report_card_comment_templates`, `report_publications`, `report_jobs`, `report_job_items`.
- **School Operations & Curriculum Planners:** `operations_previews`, `school_calendar_days`, `school_attendance_periods`, `staff_notice_receipts`, `campus_planners`, `campus_planner_classes`, `campus_planner_offerings`, `campus_planner_viewer_grants`, `campus_planner_feedback`.
- **Admissions, Fee Plans, Register & Accounts:** `admission_applications`, `admission_application_documents`, `admission_registration_proofs`, `admission_fee_challans`, `admission_fee_payments`, `fee_plans`, `fee_plan_rates`, `student_fee_plan_assignments`, `student_fee_discounts`, `student_fee_installment_plans`, `student_fee_bills`, `student_fee_claims`, `student_fee_receipts`, `one_bill_payment_references`, `voucher_charge_periods`, `monthly_fee_rates`, `section_fee_rates`, `class_fee_structures`, `section_fee_structures`, `class_fee_defaults`, `section_fee_defaults`, `accounts_automation_status`.
- **HR & Payroll:** `staff_profiles`, `staff_salary_history`, `payroll_settings`, `payroll_recurring_adjustments`, `payroll_batches`, `payroll_entries`.
- **Retired Tables (Removed via Migrations):** `student_attendance_summaries`, `report_periods`, `report_period_definitions` (dropped in `008`), `fee_voucher_templates` (dropped in `033`), `monthly_fee_vouchers`, `monthly_fee_payments`, `monthly_fee_settings` (dropped in `036` in favor of `student_fee_bills` / Student Fee Register).

---

## 9. Setup, Build, Backup & Deployment Reference

### 9.1 Local Development (XAMPP on Windows)
1. Copy `.env.example` to `.env` and configure MariaDB credentials (`DB_NAME=bmss`, `APP_TIMEZONE=Asia/Karachi`), `BACKUP_DIR` (outside webroot), `PLANNER_PYTHON`, and `PLANNER_FONT`.
2. For a clean install, create an empty `bmss` database (`utf8mb4_unicode_ci`) and import `database/bmss.sql` (do **not** re-import over an existing database), then apply all pending migrations up to `052` via:
   ```powershell
   C:\xampp\php\php.exe bin\migrate.php
   ```
   *(Preserve exact migration file contents and line endings; `bin/migrate.php` verifies raw SHA-256 checksums against `schema_migrations`.)*
3. Provision the initial Super Admin account if none exists:
   ```powershell
   C:\xampp\php\php.exe bin\create-super-admin.php <username> "<Display Name>" <password>
   ```
4. Rebuild frontend CSS or bundled vendor JS libraries when needed:
   ```powershell
   npm ci
   npm run build:css
   npm run build:vendor
   ```

### 9.2 Backups, Rehearsal & Scheduled Tasks
- **CLI Backup Runner (`bin/backup.php`):** Supports `--daily`, `--checkpoint`, and `--rehearse <backup-id>`.
  - Snapshots (`bmjs-database-v1` `.snapshot.gz`) capture `REPEATABLE READ` table schemas and base64-encoded rows with a trailing SHA-256 integrity footer, verified byte-for-byte before publishing.
  - `--rehearse` clones the snapshot into a disposable `bmjs_rehearsal_*` schema (using optional `DB_REHEARSAL_USER` / `DB_REHEARSAL_PASSWORD`), verifies all InnoDB foreign keys, and drops the clone.
  - Private uploaded planner PDFs reside on disk separately from MariaDB and must be included in filesystem backups alongside `BACKUP_DIR`.
- **Windows Scheduled Tasks (`bin/install-scheduled-tasks.ps1`):** Registers unattended Pakistan Standard Time tasks for **00:00 daily database backups** and **03:00 (+ startup catch-up) daily accounts/payroll automation**.

### 9.3 Public Windows/Apache Deployment Requirements
- Run a dedicated public Apache instance (`deploy/apache-public.conf.example`) separate from XAMPP's dev dashboard/phpMyAdmin aliases, with publicly trusted TLS, HTTP→HTTPS redirect, HSTS, `APP_ENV=production` (`deploy/windows-production.env.example`), `display_errors=Off`, `expose_php=Off`, `upload_max_filesize=20M`, `post_max_size=25M`, and private NTFS ACLs on `.env`, session storage, planner storage, and `BACKUP_DIR`.
- Use least-privilege DB accounts: `SELECT, INSERT, UPDATE, DELETE` for the web runtime user, separate DDL credentials for `bin/migrate.php`, and scoped `bmjs_rehearsal_*` privileges for backup rehearsals. Keep port `3306` bound to `127.0.0.1`.
- Rebuild `PlannerVaultViewer` (`viewer-app/`) with `plannervaultviewer.config.json` pointing `ApiEndpoints` to the production `https://<domain>/planner-viewer-api.php` endpoint before distributing the installer.

---

## 10. Living Change Log & Project Status

> **Maintenance Rule:** Every change made to `bmss-portal` from this point forward must be recorded below with its date, summary, affected files, and any migration/operational notes, while keeping sections 1–9 updated whenever architecture, routes, or schemas evolve.

### 2026-12-18 — Documentation Consolidation & Uncommitted Release Baseline
- **Documentation Consolidation:**
  - Removed fragmented legacy markdown files (`README.md`, `RELEASE_LIST.md`, `deploy/windows-deployment.md`).
  - Created `spec.md` consolidating full system architecture, domain workflows, RBAC matrix, API surface, schema inventory (`001`–`052`), deployment runbook, and living changelog.
- **Current Working-Tree Enhancements (In Progress / Uncommitted in Git):**
  - *Submission Tracker & Review Isolation* (`app/api-controller.php`, `admin-dashboard.php`, `components/admin-dashboard-live.js`): Selects the latest saved logical version per `(offering_id, stable_key)`, loads student rows lazily on review, and enforces read-only viewing for teacher drafts and submissions awaiting Subject Team Lead review.
  - *Granular SOR Report-Card Withholding* (`app/api-controller.php`, `components/admin-report-cards.js`, `components/teacher-report-cards.js`): Incomplete SOR cards are counted and withheld individually so other approved cards in the section remain downloadable, while missing active-roster rows and pending approvals continue to block release.
  - *Replace Teacher Workflow* (`admin-teachers.php`, `components/admin-teachers.js`, `app/api-controller.php`): Added `Teacher Assignments > Replace teacher` modal and transactional handover flow with preview/confirmation for active subject duties (with editable work), homeroom + temporary coverages, team-lead duties, and optional account deactivation.
  - *Cached Backup Health Notices* (`app/database-backups.php`, `app/operations-school.php`): Cached verified backup notice metadata for up to 1 hour with automatic invalidation on snapshot, schedule, or job changes.
  - *Audit Actor Display-Name Snapshots* (`app/api-controller.php`, `app/admissions-dashboard.php`): Audit details now snapshot the actor's display name at event time while falling back to the live account name for older audit rows.
