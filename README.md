# BMSS Portal

PHP/MariaDB school portal for assessments, attendance, reports, admissions, fees, payroll, and curriculum planners. Apache serves the PHP pages directly; Node is used only to build frontend assets.

## Local setup

1. Start Apache and MariaDB in XAMPP. Configure `.env` using `.env.example`.
2. Create an empty `bmss` database with `utf8mb4_unicode_ci` collation in phpMyAdmin, then import `database/bmss.sql`. This fresh-install export creates 72 tables and includes the school catalog, default grading scale and 10 fictional students. Do not import it over an existing installation.
3. Check pending migrations with `php bin/migrate.php` using a schema migration account, then use the restricted application account for normal requests. The current export records all 34 migrations. The runner checks raw file checksums, including line endings; preserve migration files after application.
4. Open `http://localhost/bmss-portal/`. No login accounts are seeded. When needed, provision the first account with `php bin/create-super-admin.php <username> <display-name> <password>`.

For an existing database, back it up and apply pending migrations instead of reimporting the export. `database/schema.sql` is the base schema, not a replacement for the full migration history.

## Student family CNICs and Excel imports

Admission numbers must use `BES-##-####` (for example, `BES-24-0213`): `BES` stands for Benchmark Education System and is followed by any two digits and any four digits. The student form, API, and bulk import all enforce this format.

All student, parent, legal-guardian, and emergency-contact phone numbers must use the local Pakistan mobile format `03XXXXXXXXX`: exactly 11 digits beginning with `03`, without spaces, hyphens, or a country code. The app and bulk-import API validate the same format.

Father, mother, legal guardian, and emergency-contact CNICs are optional. The app accepts 13 digits with or without the standard `#####-#######-#` hyphens and stores the normalized 13 digits. Every data column in the downloadable student template has validation for its applicable format, length, required/conditional status, or dropdown values. This includes admission numbers, dates, emails, CNICs, and active class/section choices. Excel's validation can be bypassed by pasting cells, so the import API revalidates rows before saving any students.

The fictional student seed rows use the current admission-number and phone formats. Migration `038-refresh-demo-student-records.sql` adds synthetic family CNICs and a demo case with both parents unavailable and a legal guardian.

The family CNIC columns are added by `database/migrations/037-student-family-cnics.sql`; apply it through the normal migration runner after backing up an existing database. Keep the base schema exports as historical baselines and do not reimport them over an existing installation.

## Teacher assignment and result approvals

Teacher subject assignments and HRT assignments are managed for the active academic year. Subject leads are assigned per class and subject, so one lead can cover multiple class-subjects while teachers continue to enter their own marks. For other teachers’ submissions, the assigned lead must approve first; Admin then gives final approval. A lead’s own marks go directly to Admin. Only Admin-approved results are included in finalized report cards. Team Lead queues show due-soon and overdue reminders against a two-business-day target (weekends excluded); turnaround averages are reported by reviewer.

When an active teacher is deactivated or changed to another role, the Super Admin must transfer their active subject, HRT, and subject-lead duties first. They may use one replacement for every duty or choose different replacements by duty type. Draft and returned results are handed to the new subject teacher with their revision history; submitted and approved results keep their original ownership. The transfer and any resulting handovers are audited.

The Teacher Assignments workspace supports workload counts, assignment conflict warnings, atomic CSV assignment import/export, HRT coverage gaps, dated temporary HRT coverage, and copying matching assignments into empty slots in the active academic year. The CSV headers are `class_name,section_name,subject_name,teacher_username`. Rollover previews skipped or conflicting assignments and never overwrites existing target assignments. Migration `040-assignment-workflows.sql` adds temporary HRT coverage records and the subject-lead self-review routing snapshot.

## Student fee structures

In Accounts → Fee Structure, create a reusable structure with a unique ID and name, then save its amounts as a default or a monthly exception. Migration `050-custom-fee-structure-ids.sql` preserves the generated IDs of existing structures. Structures can be shared by students in any class or section.

Use Student assignments to select individual students or a filtered group and assign a structure from an effective month in the selected academic year. Later dated assignments are retained. Fee preview uses the assigned structure and flags students with no assignment or no applicable rates; class/section rates are no longer an automatic billing fallback. Existing class/section settings remain stored. Previously generated bills and payment history are preserved, and new bills snapshot the structure ID, name, amounts, and source revisions. Existing students need explicit assignment before new fees are applied. No students or structures are created by the migration.

## Assets and planner viewer

Run `npm ci`, `npm run build:css`, and `npm run build:vendor` when rebuilding assets. Keep the bundled library licenses. Planner page rendering requires the Python runtime and font configured in `.env`, with Pillow and pypdfium2 installed. The Windows viewer source is in `viewer-app`; its allowed endpoint must match this portal's `planner-viewer-api.php` URL. The distributed installer is in `viewer-download`.

## Windows public deployment

Follow [the Windows deployment guide](deploy/windows-deployment.md) for a separate Apache instance, HTTPS, service permissions, backups and daily accounts scheduling. Production refuses HTTP and does not trust forwarding headers. Voucher printing/HTML templates have been replaced by filtered CSV exports; fee charge settings and payment workflows remain available.
