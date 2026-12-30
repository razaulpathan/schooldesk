# SchoolDesk — Complete School Management System (PHP 8+ & MySQL)

SchoolDesk is a production-ready, multi-tenant School Management SaaS built with **PHP 8+**, **MySQL / MariaDB (PDO prepared statements)**, **HTML5**, **CSS3**, **Vanilla JavaScript**, **Chart.js**, and **Lucide Icons**. It requires **no Node.js** or Composer build step and is ready for Apache, cPanel, and shared PHP hosting.

---

## Core Architecture & Features

- **4 Isolated User Roles**:
  - **Super Admin**: Manage schools (create, edit, delete, activate/deactivate), subscription plans, platform analytics, and system settings.
  - **School Admin**: Live MySQL dashboard + 4 Chart.js charts, Students & Profiles & ID cards, Parents, Teachers & Staff & ID cards, Classes/Sections/Sessions/Promotions, Attendance (daily, bulk, edit protection, calendar, teacher attendance), Fees & Immutable Payments & PDF Receipts, Examinations & Report Cards, Conflict-Free Timetable, Homework, Notices & Events, Expenses (Income vs Expense), Library, Transport, 9 Reports (CSV/PDF/Print), and School Settings.
  - **Teacher**: Assigned classes & rosters, mark daily attendance (with duplicate lock protection), create homework + attachments, enter marks with automatic grading, and view teaching timetable.
  - **Parent**: Multi-child account switching, child profile & ID card, attendance log, pending/paid fees & PDF receipt downloads, published exam results & PDF report cards, homework deadlines & attachments, class timetable, and school announcements.
- **Security**:
  - `password_hash()` / `password_verify()` (bcrypt)
  - PDO prepared statements with `ATTR_EMULATE_PREPARES => false`
  - CSRF token verification across all POST forms and AJAX endpoints
  - Login rate limiting (5 failed attempts per 15 minutes)
  - Strict multi-school `school_id` data isolation & role-based access control
  - Secure file upload MIME verification (`finfo`), randomized filenames, and `.htaccess` script execution prevention in `/uploads`, `/config`, `/database`, `/includes`
  - Transactional financial locking (`SELECT ... FOR UPDATE`) for fee payments and library stock

---

## Project Structure

```
/schooldesk
├── .htaccess
├── index.php
├── login.php
├── logout.php
├── install.php               # 6-step browser installation wizard
├── /config
│   ├── app.php
│   ├── database.php
│   └── db_config.example.php
├── /includes
│   ├── auth.php
│   ├── functions.php
│   ├── header.php
│   ├── sidebar.php
│   └── footer.php
├── /modules
│   ├── SimplePdf.php         # Zero-dependency pure PHP PDF generator
│   └── download.php          # Authenticated attachment & receipt downloader
├── /api
│   ├── dashboard.php
│   ├── notifications.php
│   ├── students.php
│   └── timetable.php
├── /super-admin
├── /admin
├── /teacher
├── /parent
├── /database
│   ├── schema.sql            # Normalized 42-table MySQL schema
│   ├── defaults.sql          # Production-safe roles, permissions & plans
│   └── seed.sql              # Optional demo school dataset
├── /assets
│   ├── /css/app.css
│   ├── /js/app.js
│   ├── /images/default-logo.svg
│   └── /vendor/              # Self-hosted Chart.js & Lucide UMD bundles
└── /uploads/
```

---

## Installation Guide

### Option A: Browser Installation Wizard (Recommended)

1. Upload the `schooldesk/` folder to your web server (e.g., `public_html/` or `public_html/schooldesk/`).
2. Ensure `/config` and `/uploads` (and subdirectories) are writable by PHP (`0755`).
3. Create an empty MySQL database and database user in **cPanel > MySQL Databases** (or phpMyAdmin).
4. If deploying from a pre-configured local workspace, remove `config/installed.lock` and `config/db_config.php` if they exist.
5. Open `https://yourdomain.com/install.php` (or `/schooldesk/install.php`) in your browser and follow the **6 steps**:
   - Step 1: PHP 8+ & Extension Check
   - Step 2: Enter MySQL Hostname, Database, Username, Password
   - Step 3: Test Database Connection
   - Step 4: Automatic Schema & Defaults Creation
   - Step 5: Create Super Admin Account (optionally load demo data for evaluation)
   - Step 6: Lock Installer (`config/installed.lock`) & Redirect to Login

### Option B: Manual phpMyAdmin & cPanel Deployment

1. Create a MySQL database and user in cPanel, assigning **All Privileges** to the user.
2. Open **phpMyAdmin**, select your database, and import `database/schema.sql`.
3. Import `database/defaults.sql` (for clean production) OR `database/seed.sql` (for local demo accounts and sample data).
4. Copy `config/db_config.example.php` to `config/db_config.php` and fill in your MySQL credentials.
5. Create an empty `config/installed.lock` file so the installer stays locked.
6. Ensure `mod_rewrite` is enabled on Apache (already standard on cPanel shared hosting) and PHP version is set to **8.0+** in **cPanel > MultiPHP Manager**.

---

## Local Demo Login Credentials (When `database/seed.sql` is Loaded)

| Role | Email | Password | Notes |
|---|---|---|---|
| **Super Admin** | `superadmin@schooldesk.app` | `Admin@1234` | Manages Oakridge & Riverdale tenants |
| **School Admin** | `admin@oakridge.edu` | `School@1234` | Oakridge International Academy |
| **School Admin (2nd Tenant)** | `admin@riverdale.edu` | `School@1234` | Riverdale Public School (isolated tenant) |
| **Teacher** | `elena.vance@oakridge.edu` | `Teacher@1234` | Assigned to Grade 6-A, Grade 7-A, Grade 8-A |
| **Parent (2 Children)** | `priya.sharma@parent.edu` | `Parent@1234` | Linked to Aarav & Ananya Sharma |

---

## Security Checklist for Production

- Never expose `config/`, `database/`, `includes/`, or `modules/` directly (protected via `.htaccess`).
- Keep `config/installed.lock` present after installation.
- Use HTTPS (SSL via cPanel AutoSSL / Let's Encrypt) so session cookies automatically use the `Secure` attribute.
- Change all seeded demo passwords immediately if `seed.sql` was used in staging.
