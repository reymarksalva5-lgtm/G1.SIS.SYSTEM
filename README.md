# Cent.SIS — Student Information System

A Student Information System for an elementary school (**Kindergarten to Grade 6**), built with plain
**PHP, MySQL, HTML, CSS and JavaScript**. No framework and no Composer packages, so every file can be
read, understood and changed.

> The old static prototype (HTML + browser storage, no database) is kept in `legacy-prototype/` for reference only.

---------------------------------------------------------------------

## 1. What you need

| Software | Notes |
|---|---|
| **XAMPP** (Apache + MySQL/MariaDB + PHP 8.0 or newer) | https://www.apachefriends.org — Windows, macOS or Linux |
| A web browser | Chrome, Edge or Firefox |

The fonts (Inter and Source Serif 4) load from Google Fonts. If the computer is offline, the system still
works and simply uses Georgia / system fonts.

## 2. Installation (XAMPP, step by step)

1. **Install XAMPP** and open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache** and next to **MySQL**. Both should turn green.
3. **Copy this whole project folder** into XAMPP's web folder:
   - Windows: `C:\xampp\htdocs\Cent.test.SIS`
   - macOS/Linux: `/opt/lampp/htdocs/Cent.test.SIS` (or `/Applications/XAMPP/htdocs/…`)
4. **Create the database with phpMyAdmin**
   1. Open **http://localhost/phpmyadmin**
   2. Click the **Import** tab.
   3. Click **Choose File** → select `database/cent_sis.sql` → scroll down → click **Import**.
      This creates the database `cent_sis`, all tables, the grade levels (Kindergarten–Grade 6), subjects, school years and the administrator account.
   4. *(Optional, recommended for testing)* Import `database/cent_sis_sample_data.sql` the same way.
      It adds 58 fictional students, 10 teachers, 8 sections, weekly schedules for each section, grades, attendance and 3 online applications. Sample section schedules are published for faculty advisers. Import this sample file only once; importing it again will cause duplicate-record errors.
5. **Check the database settings** in `config.php`. XAMPP's defaults are already filled in:

   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'cent_sis');
   define('DB_USER', 'root');
   define('DB_PASS', '');      // empty on a fresh XAMPP
   ```
6. **Open the system:** **http://localhost/Cent.test.SIS/**

> Re-importing `cent_sis.sql` **erases** the `cent_sis` database and starts fresh.

**Do not import every `.sql` file in the `database` folder as a batch.** For a fresh install, import `cent_sis.sql` and optionally `cent_sis_sample_data.sql`. For an existing install, select the `cent_sis` database in phpMyAdmin and import only the migrations for features it does not already have. Never import `cent_sis.sql` over an existing installation; it deletes and recreates the database.

If you already have Cent.SIS installed, import `database/migration_student_portal.sql` into the existing `cent_sis` database to add student accounts and application username fields. It is safe to re-import if it was only partly applied or those fields already exist. Pending applications submitted before this update need to be submitted again to include a portal username.

To enable the principal portal on an existing installation, import `database/migration_principal_portal.sql` after `database/migration_student_portal.sql` (if that migration is needed). New installations include the principal role and announcements table in `database/cent_sis.sql`.

To enable faculty account requests on an existing installation, also import `database/migration_faculty_account_requests.sql` once. New installations include the faculty request table in `database/cent_sis.sql`.

To enable private status-code lookups and approval notices on an existing installation, import `database/migration_request_status_notifications.sql` after the enrollment and faculty request tables are installed. New installations include these fields in `database/cent_sis.sql`. Applicants receive a private status code once after submitting; they must save it to check pending, approved, or rejected requests. Approved students and faculty see a notice after signing in, which remains until they choose **Continue to portal**.

To enable class schedules on an existing installation, select the `cent_sis` database in phpMyAdmin and import `database/migration_schedules.sql`. It creates the schedules table only if it does not already exist. The existing database must include the `section_subjects` table. New installations include the schedules table in `database/cent_sis.sql`, so no migration is needed for them.

To let administrators share schedules with section advisers in the faculty portal, import `database/migration_schedule_publication.sql` once after schedules are enabled. New installations include the publication table in `database/cent_sis.sql`.

To enable subject-specific attendance on an existing installation, import `database/migration_subject_attendance.sql` after selecting the `cent_sis` database in phpMyAdmin. It keeps existing records as daily attendance without a subject and allows one record per student, subject, and date. New installations include this schema in `database/cent_sis.sql`.

To enable student excuse letters on an existing installation, import `database/migration_excuse_letters.sql` into the `cent_sis` database. If you already imported an earlier version of this migration, import it again to add unread tracking. New installations include the excuse-letter tables in `database/cent_sis.sql`. Students can submit a letter with an image attachment to all subject teachers assigned to their current section; teachers can view only letters addressed to them. The faculty sidebar shows an unread count, and opening a letter marks it as read. Excuse-letter images are stored privately and served through an access-checked page.

## 3. Default accounts

| Role | Username | Password | Can do |
|---|---|---|---|
| Administrator | `admin` | `Admin@12345` | Everything |
| Principal | `principal` | `principal` | Read-only school records, announcements, and password resets for student, teacher, and registrar accounts |
| Registrar *(sample data)* | `registrar` | `Registrar@12345` | Students, enrollment, applications, promotion, sections, teachers (view), reports |
| Teacher *(sample data)* | `teacher1` … `teacher10` | `Teacher@12345` | Own classes only: grades and subject attendance for assigned subjects |
| Student *(sample data)* | `student001` … `student058` | `student12345` | Student portal: own profile, enrollment, classes, grades and attendance |

Demo enrollment applications also use `student12345` as the student portal password.

The principal account is created the first time `principal` signs in to the Principal Portal with password `principal`. Change this default password after setup. The administrator can change the principal password from User Accounts.

**Change the administrator password right after your first login** (click your name at the bottom of the sidebar).

Families apply at **http://localhost/Cent.test.SIS/apply.php** and provide a portal username and password. The account is created only when an administrator or registrar approves the application. After applying, families receive a private status code to check pending, approved, or rejected results on the landing page. Approved students and faculty see a notice after signing in; it remains until they continue to their portal. Students can sign in from the portal chooser and see their own profile, enrollment history, class subjects and teachers, grades, today's attendance with a live clock, and weekly schedule with a PDF download. The **Attendance Records** sidebar page keeps the full history grouped by subject with the date and submitting teacher. Students can also submit an excuse letter with an image to their section's subject teachers, and can change their password from My account.

The landing page's **Sign in** links open a portal chooser. Faculty without accounts can request one from the Faculty Portal sign-in page; an administrator must approve the request before the faculty login is activated. Approval creates a linked teacher record and automatically assigns an employee number; an administrator can assign that teacher's classes afterward. Admin, faculty, and student sign-in are separated by account role.

## 4. What the system does

| Module | Where | Who |
|---|---|---|
| Dashboard (totals, students per grade, recent activity) | `dashboard.php` | Admin, Registrar, Teacher, Principal |
| Principal records, read-only | `principal_records.php` | Principal |
| Principal announcements for staff and administrators | `principal_announcements.php`, `dashboard.php` | Principal posts; Admin, Registrar and Teacher view |
| Principal password resets for student, teacher and registrar accounts | `principal_passwords.php` | Principal |
| Students: register, view, edit, search/filter, archive/restore | `students_index.php`, `students_form.php`, `students_view.php` | Admin, Registrar (teachers: view own students) |
| Enrollment per school year, status tracking, duplicate prevention | `enrollment_index.php`, `enrollment_form.php` | Admin, Registrar |
| Online applications → approve creates student + enrollment | `apply.php`, `enrollment_applications.php` | Public / Admin, Registrar |
| Student portal and subject attendance records | `students_portal.php`, `students_attendance.php` | Linked Student |
| Promotion to the next grade (promote / retain / Grade 6 completes) | `enrollment_promote.php` | Admin, Registrar |
| Teachers (profile, login account, advisory & subject load) | `teachers_index.php`, `teachers_form.php`, `teachers_view.php` | Admin (Registrar views) |
| Faculty account requests and approval | `faculty-request.php`, `teachers_requests.php` | Faculty / Admin |
| Grade levels, sections, class lists, student assignment/moves, subject teachers | `sections_index.php`, `sections_view.php`, `sections_form.php` | Admin, Registrar (teachers view own; managers have a move-student shortcut) |
| Grades by subject, quarter and school year | `grades_index.php` | Admin, assigned Teacher (Registrar views) |
| Weekly class schedules, with section, teacher, and room conflict checks | `schedules_index.php` | Admin |
| Class summary and printable **report card** | `grades_summary.php`, `grades_report_card.php` | Admin, Registrar, own-section Teacher |
| Subject attendance, monthly summary, per-student history | `attendance_index.php`, `attendance_summary.php`, `attendance_history.php` | Faculty record attendance for their assigned subjects; Admin and Registrar view reports |
| School years, subjects and curriculum | `settings_school_years.php`, `settings_subjects.php`, `settings_subject_form.php` | Admin |
| User accounts and roles | `users_index.php`, `users_form.php`, `profile.php` | Admin (everyone can change their own password) |

Records are **archived or deactivated, never hard-deleted**, so grades and history stay intact.

## 5. Where is everything? (project map)

```
Cent.test.SIS/
├── index.php                          Public landing page (signed-in users go to dashboard)
├── portals.php                        Choose admin, student, faculty, or principal portal
├── login.php, logout.php              Role-aware sign-in and logout
├── apply.php                          Public enrollment application form
├── faculty-request.php                Faculty login account request form
├── dashboard.php, profile.php
├── config.php                          ← EDIT HERE: database login, school name, passing grade
├── database.php                        Database connection: db()
├── admin_*.php, attendance_*.php, enrollment_*.php, grades_*.php
├── principal_*.php, schedules_*.php, sections_*.php, settings_*.php
├── students_*.php, teachers_*.php, users_*.php
├── includes_bootstrap.php, includes_helpers.php, includes_auth.php, includes_queries.php
├── includes_header.php, includes_footer.php
├── css_style.css, css_login.css        Design system and login styles
├── js_app.js, js_login.js              Page interactions
├── images/                             Logo, favicon, and school photos
├── uploads/
│   ├── profile-pictures/               Public profile images
│   └── excuse-letters/                  Private images served through an access-checked page
├── database/
│   ├── cent_sis.sql                   Structure + starting data (import this first)
│   ├── migration_student_portal.sql   Upgrade an existing database (run once)
│   ├── migration_faculty_account_requests.sql  Add faculty account requests (run once)
│   ├── migration_request_status_notifications.sql  Add private request status codes and approval notices
│   ├── migration_schedules.sql       Add class schedules (run once)
│   ├── migration_schedule_publication.sql  Share schedules with advisers (run once)
│   ├── migration_subject_attendance.sql  Add subject-specific attendance (run once)
│   ├── migration_excuse_letters.sql     Add student excuse letters (run once)
│   ├── migration_principal_portal.sql  Add the principal role and announcements (run once)
│   └── cent_sis_sample_data.sql       Optional demo data
├── legacy-prototype/                  Original static prototype (not used)
└── .htaccess                          Legacy route rewrites and upload protections
```

Active application files and most assets are kept in the project root with their former folder name as a filename prefix. Static images are in `images/`, uploads are in `uploads/`, and the `database/` and `legacy-prototype/` folders remain unchanged. Legacy URLs are rewritten by `.htaccess`.

**How a typical page is built** (open `students_index.php` to see it):

1. `require_once 'includes_bootstrap.php';` – loads everything.
2. `require_role(['admin', 'registrar']);` – blocks anyone else.
3. Read filters, run a **prepared** query (`db()->prepare(...)->execute([...])`).
4. `require 'includes_header.php'` → print HTML using `e($value)` → `require 'includes_footer.php'`.

Every form posts with a hidden CSRF token (`csrf_field()` / `verify_csrf()`).

### Common changes

| I want to… | Edit |
|---|---|
| Change school name / address | `config.php` |
| Change the logo | Replace `images/800993864_1101780865751076_3825643816467572779_n.png` and `images/favicon.png` |
| Change the login background photo | Replace `images/school-gate.jpg` |
| Change theme colors | The `:root { … }` block at the top of `css_style.css` and `css_login.css` |
| Change the passing grade | `PASSING_GRADE` in `config.php` |
| Add a menu item | The `$menu` array in `includes_header.php` |
| Add/remove subjects or change which grade takes what | Administration → Subjects |
| Start a new school year | Administration → School Years → add, then **Set as current**; create sections; run **Promotion** |

## 6. Database design

```
users ──< teachers >── sections >── grade_levels        school_years
  └──< students ──< enrollments (student + school year + grade + section) ──< grades
                          │  └──< section_subjects >── subjects >──< grade_level_subjects >── grade_levels
                          │             └──< schedules
guardians ──< students
                                       └─────────────────────────────────────────< attendance
enrollment_applications (public form)      activity_log (dashboard "Recent activity")
```

* `enrollments` has a **unique key on (student, school year)**: a student can never be enrolled twice in the same year.
* `grades` is unique per (enrollment, subject, quarter) with a `CHECK` that grades stay between 0 and 100.
* `attendance` is unique per (enrollment, date, subject); old subject-unspecified records are retained.
* Student accounts are linked to exactly one student record. Student portal queries are scoped to the logged-in account's linked record.
* Sections are unique per (school year, grade level, name). Foreign keys protect related records.
* Passwords are stored with `password_hash()` (bcrypt) and checked with `password_verify()`.

## 7. Security that is built in

* Prepared statements everywhere (SQL injection protection); output escaped with `e()` (XSS protection).
* Server-side validation on every form; the browser checks are only a convenience.
* CSRF token on every POST; session cookie is `HttpOnly` + `SameSite`; session id renewed at login.
* Role checks on every protected page (`require_role`) **and** ownership checks for teachers (they can open only their own sections, subjects and students).
* Student portal pages require the student role and retrieve records only through the authenticated account's student link.
* Enrollment emails contain a single-use password setup link, not a password; setup tokens are stored as hashes and expire after 24 hours.
* Account lock for 2 minutes after 5 wrong passwords; automatic logout after 60 minutes idle.
* Keep `config.php` and `database.php` deployed with PHP execution enabled; these files contain configuration and server-side code.

**Before using it with real pupil data:** set `DEBUG_MODE` to `false`, give MySQL's `root` user a password (and update `DB_PASS`), change all default passwords, delete the sample data, and keep regular database backups (phpMyAdmin → Export).

## 8. Troubleshooting

| Problem | Fix |
|---|---|
| **"Cannot connect to the database"** | MySQL is not started in XAMPP, or `config.php` has the wrong name/user/password. |
| **Unknown database `cent_sis`** | You have not imported `database/cent_sis.sql` yet (step 2.4). |
| **phpMyAdmin import fails or stops** | Make sure you imported `cent_sis.sql` *before* the sample data. For "file too large" errors, raise `upload_max_filesize` in XAMPP's `php.ini` (files here are small, so this is rare). |
| **Apache will not start (port 80 busy)** | Skype, IIS or another server uses the port. Stop it, or change Apache's port in XAMPP (Config → httpd.conf `Listen 8080`) and open `http://localhost:8080/Cent.test.SIS/`. |
| **MySQL will not start (port 3306 busy)** | Another MySQL service is running. Stop it in Windows Services, or change the port in `my.ini`. |
| **Page not found (404)** | The folder is not inside `htdocs`, or the folder name differs. The address must match the folder name. |
| **Pages look unstyled / no icons** | Folder was moved out of `htdocs`, or the browser cache is old (press Ctrl+F5). |
| **"Your session expired or the form was invalid"** | The page was open for a long time. Go back, refresh, and submit again. |
| **Cannot log in** | Check Caps Lock. After 5 wrong tries the account is locked for 5 minutes. To reset: phpMyAdmin → table `users` → set `failed_attempts` = 0 and `locked_until` = NULL. |
| **Forgot the admin password** | Re-import `cent_sis.sql` (erases data!), or in phpMyAdmin run `UPDATE users SET password_hash = '<new hash>' WHERE username='admin'`. Create a hash with `php -r "echo password_hash('NewPass123', PASSWORD_DEFAULT);"`. |
| **White page / PHP errors** | With `DEBUG_MODE` = true errors are displayed. Check `xampp/apache/logs/error.log`. PHP 8.0+ is required. |
| **Teacher sees no classes** | The teacher must be linked to a login (Teachers → Edit), be the section adviser, or be assigned a subject (Sections → open a section → Subjects & teachers). |

## 9. Notes about GitHub

GitHub Pages (the old `.github/workflows/static.yml`) can only host static files. **PHP and MySQL cannot run there.**
This project must be run on XAMPP or on a PHP + MySQL web host. Do not publish the repository as a public static
site while it contains real data or credentials.
