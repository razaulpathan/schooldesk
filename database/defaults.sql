-- SchoolDesk Essential Production Defaults (Roles, Permissions, Plans, System Settings)
-- Safe for clean production installation (contains zero fake school/student/fee data).

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;

INSERT INTO `roles` (`id`, `slug`, `name`, `description`) VALUES
(1, 'super_admin', 'Super Admin', 'Platform-wide administrator managing schools, plans, analytics, and system settings'),
(2, 'school_admin', 'School Admin', 'Full administrative control over a single school tenant'),
(3, 'teacher', 'Teacher', 'Class teacher and subject instructor managing attendance, homework, marks, and timetable'),
(4, 'parent', 'Parent', 'Parent or guardian viewing linked children profiles, attendance, fees, homework, and results')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

INSERT INTO `permissions` (`id`, `slug`, `module`, `description`) VALUES
(1, 'platform.manage', 'super_admin', 'Manage registered schools, plans, and platform settings'),
(2, 'dashboard.admin', 'dashboard', 'View school admin dashboard and analytics'),
(3, 'students.manage', 'students', 'Create, edit, archive, export students and ID cards'),
(4, 'teachers.manage', 'teachers', 'Manage teachers, staff, salaries, and employee ID cards'),
(5, 'academics.manage', 'academics', 'Manage classes, sections, subjects, sessions, and promotions'),
(6, 'attendance.mark', 'attendance', 'Mark and view daily student attendance'),
(7, 'attendance.edit', 'attendance', 'Edit historical student attendance and teacher attendance'),
(8, 'fees.manage', 'fees', 'Manage fee categories, structures, assignments, and record payments'),
(9, 'exams.manage', 'exams', 'Create examinations, schedules, and manage grading rules'),
(10, 'marks.enter', 'exams', 'Enter and update student marks for assigned classes'),
(11, 'homework.manage', 'homework', 'Create homework assignments and attachments'),
(12, 'timetable.manage', 'timetable', 'Create and edit school timetable schedules'),
(13, 'timetable.view', 'timetable', 'View assigned or class timetable'),
(14, 'announcements.manage', 'announcements', 'Create, edit, and delete announcements and notices'),
(15, 'expenses.manage', 'expenses', 'Record and export school expenses'),
(16, 'library.manage', 'library', 'Manage books catalog, issues, returns, and fines'),
(17, 'transport.manage', 'transport', 'Manage vehicles, routes, and student transport'),
(18, 'reports.view', 'reports', 'View and export school reports'),
(19, 'settings.manage', 'settings', 'Configure school settings and grading rules'),
(20, 'parent.portal', 'parent', 'Access linked children portal views and receipts')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(1, 1),
(2, 2),(2, 3),(2, 4),(2, 5),(2, 6),(2, 7),(2, 8),(2, 9),(2, 10),(2, 11),(2, 12),(2, 13),(2, 14),(2, 15),(2, 16),(2, 17),(2, 18),(2, 19),
(3, 6),(3, 10),(3, 11),(3, 13),
(4, 20);

INSERT INTO `subscription_plans` (`id`, `name`, `slug`, `price_monthly`, `price_yearly`, `max_students`, `max_teachers`, `features_json`, `is_active`) VALUES
(1, 'Starter', 'starter', 29.00, 290.00, 250, 25, '{"modules":["students","attendance","fees","exams","homework","notices"],"support":"Email"}', 1),
(2, 'Growth', 'growth', 69.00, 690.00, 1000, 80, '{"modules":["all_core","library","transport","expenses","reports","parent_portal"],"support":"Priority"}', 1),
(3, 'Enterprise', 'enterprise', 149.00, 1490.00, 5000, 350, '{"modules":["unlimited","multi_session","custom_branding","priority_sla"],"support":"Dedicated"}', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `price_monthly` = VALUES(`price_monthly`);

INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('platform_name', 'SchoolDesk'),
('platform_tagline', 'Modern School Management SaaS'),
('support_email', 'support@schooldesk.app'),
('default_currency_symbol', '$'),
('default_currency_code', 'USD'),
('allow_school_registration', '0'),
('maintenance_mode', '0'),
('session_timeout_minutes', '120')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

SET FOREIGN_KEY_CHECKS = 1;
