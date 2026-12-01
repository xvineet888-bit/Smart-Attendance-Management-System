# Smart Attendance Management System

A PHP and MySQL college attendance application with admin, teacher and student portals, OTP and voice-assisted attendance, analytics, leave requests, exam schedules and printable ID/admit cards.

## Screenshots

Dark-mode interface captured from the local application.

### Sign-in page

![Sign-in page](docs/screenshots/login.webp)

### Teacher dashboard

![Teacher dashboard](docs/screenshots/teacher-dashboard.webp)

### Attendance analytics

![Attendance analytics](docs/screenshots/attendance-analytics.webp)

### Live OTP session

![Live OTP session](docs/screenshots/live-otp.webp)

## Features

| Role | Capabilities |
| --- | --- |
| Admin | User and subject management, CSV import, analytics, defaulter reports, exam scheduling |
| Teacher | Attendance registers, OTP generation, voice-assisted attendance, leave review |
| Student | OTP attendance, attendance history, leave requests, ID and admit cards |

## Technology stack

PHP 8.2+, MySQL/MariaDB, HTML, CSS, JavaScript, Chart.js, Web Speech API and PWA service worker.

## Local installation (XAMPP)

1. Install PHP 8.2+ with mysqli/mysqlnd and fileinfo, and MySQL or MariaDB. Start Apache and MySQL.
2. Copy this directory into `htdocs/attendance_system2`.
3. Create an empty `attendance_db` database in phpMyAdmin and import `database.sql` once. Do not import over an existing database without a backup and migration.
4. Set `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` in the server environment if different from local XAMPP defaults. For production set `APP_ENV=production` and all four database variables explicitly; a non-root account and nonempty password are required. Use HTTPS. Environment variables must be configured in the PHP process, not merely saved in a file.
5. In Windows Command Prompt, enter the project directory, set `ADMIN_PASSWORD` to a unique password of at least 12 characters, and run `C:\xampp\php\php.exe setup_admin.php admin@example.com`. Clear the environment variable afterward (`set ADMIN_PASSWORD=`).
6. Visit `http://localhost/attendance_system2/` and sign in. Add subjects, teachers and students from the admin dashboard.

## Upgrading an existing installation

Back up the existing database and files. Do not import the fresh-install schema over existing records. For installations with the original schema, run `migrations/001_security_tables.sql` in the existing database to add the two security tables if missing. Check that `leave_requests` has `start_date` and `end_date` columns before upgrading; older variants may require a separate migration. Never commit database exports, student CSV files or private uploads.

## Configuration and limitations

- Set `ATTENDANCE_STORAGE` to a writable directory **outside the web document root**. The default sibling directory is suitable only when the project itself is the document root; for XAMPP explicitly use e.g. `C:\xampp\attendance-private` in Apache's environment. Do not expose this directory via aliases.
- Password reset requires `APP_URL` (trusted absolute HTTPS application URL), `MAIL_FROM`, and a working PHP mail transport. CSV-imported accounts have random unknown passwords and need a reset link before login.
- Low-attendance email alerts are still placeholders and explicitly report that no message was sent.
- Teachers currently have institution-wide access, as in the original project; there is no teacher-to-class assignment model. Configure access policies before using real student data.
- Voice recognition depends on browser support. Charts, PDF export and client-side QR generation use external JavaScript libraries. Offline mode caches only public static assets, not private records.
- GitHub hosts the source; GitHub Pages cannot run PHP/MySQL. Use PHP hosting for a live demo.

## Verification

PHP syntax checks were run on all PHP files. The repository owner reported successful local logins for all three roles and OTP attendance submission during the upgrade. Full database integration, browser security tests, mail delivery and production deployment have not been independently verified. Before public deployment test all three roles, attendance and OTP expiry, reset-token reuse, leave upload/download authorization, CSRF rejection, exam publishing and PWA offline behavior. Use synthetic student data only.

No license has been selected; the repository owner should choose one before granting reuse rights.

## Interface and existing local installations

The refreshed interface adds role-specific collapsible navigation, a saved light/dark preference, searchable tables and password visibility controls. Existing attendance calculations, forms and printable cards are retained. The interface uses local CSS and JavaScript; existing chart/PDF libraries still use their original CDN links.

### Restore old profile pictures (XAMPP)

1. Keep the original backup and existing `attendance_db`. Do not import the fresh schema over existing records. Apply the migration only if its tables are missing, after backing up the database.
2. Create `C:\xampp\attendance-private` (outside `htdocs`). Copy the image files from the old `uploads` folder directly into it, preserving their exact filenames. Do not copy scripts or other files. Existing database avatar references are retained. If you configured `ATTENDANCE_STORAGE`, use that directory instead.
3. Keep the real CSV outside `htdocs`, e.g. `C:\xampp\attendance-private\students.csv`. Do not re-import existing students merely to restore the CSV. Use the fictional example for repository documentation.
4. Sign in and check My Profile. Legacy JPEG, PNG, GIF and WebP images are served only after authentication and authorization; new uploads retain the stricter JPEG/PNG validation.

Never commit the real CSV, uploads, private storage, database dumps or backups. The repository archive does not include them. Keep backups outside the web root.

## Repository privacy

This distribution intentionally excludes all legacy uploads and real student CSV files. Keep those files and live database backups outside the repository and preferably outside Apache's document root. The only included CSV is a fictional example. Do not replace a working local installation with this archive merely to publish source code. Old leave proofs require their original filenames in protected storage; missing legacy attachments have not been verified or restored. The latest UI and attachment changes passed syntax checks, but full browser and security regression tests remain outstanding.
