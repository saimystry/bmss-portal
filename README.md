# BMSS Portal

PHP/MariaDB school portal for assessments, attendance, reports, admissions, fees, payroll, and curriculum planners. Apache serves the PHP pages directly; Node is used only to build frontend assets.

## Local setup

1. Start Apache and MariaDB in XAMPP. Configure `.env` using `.env.example`.
2. Create an empty `bmss` database with `utf8mb4_unicode_ci` collation in phpMyAdmin, then import `database/bmss.sql`. This fresh-install export creates 72 tables and includes the school catalog, default grading scale and 10 fictional students. Do not import it over an existing installation.
3. Check pending migrations with `php bin/migrate.php` using a schema migration account, then use the restricted application account for normal requests. The current export records all 34 migrations. The runner checks raw file checksums, including line endings; preserve migration files after application.
4. Open `http://localhost/bmss-portal/`. No login accounts are seeded. When needed, provision the first account with `php bin/create-super-admin.php <username> <display-name> <password>`.

For an existing database, back it up and apply pending migrations instead of reimporting the export. `database/schema.sql` is the base schema, not a replacement for the full migration history.

## Assets and planner viewer

Run `npm ci`, `npm run build:css`, and `npm run build:vendor` when rebuilding assets. Keep the bundled library licenses. Planner page rendering requires the Python runtime and font configured in `.env`, with Pillow and pypdfium2 installed. The Windows viewer source is in `viewer-app`; its allowed endpoint must match this portal's `planner-viewer-api.php` URL. The distributed installer is in `viewer-download`.

## Windows public deployment

Follow [the Windows deployment guide](deploy/windows-deployment.md) for a separate Apache instance, HTTPS, service permissions, backups and daily accounts scheduling. Production refuses HTTP and does not trust forwarding headers. Voucher printing/HTML templates have been replaced by filtered CSV exports; fee charge settings and payment workflows remain available.
