-- SchoolDesk Complete Demo Seed Dataset
-- Includes realistic multi-school records for local testing and evaluation.
-- Passwords:
--   Super Admin: superadmin@schooldesk.app / Admin@1234
--   School Admin (Oakridge): admin@oakridge.edu / School@1234
--   School Admin (Riverdale): admin@riverdale.edu / School@1234
--   Teacher 1 (Oakridge): elena.vance@oakridge.edu / Teacher@1234
--   Teacher 2 (Oakridge): marcus.chen@oakridge.edu / Teacher@1234
--   Parent 1 (Oakridge, 2 kids): priya.sharma@parent.edu / Parent@1234
--   Parent 2 (Oakridge, 1 kid): david.miller@parent.edu / Parent@1234

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Roles, Permissions, Plans, System Settings
INSERT INTO `roles` (`id`, `slug`, `name`, `description`) VALUES
(1, 'super_admin', 'Super Admin', 'Platform-wide administrator managing schools, plans, analytics, and system settings'),
(2, 'school_admin', 'School Admin', 'Full administrative control over a single school tenant'),
(3, 'teacher', 'Teacher', 'Class teacher and subject instructor managing attendance, homework, marks, and timetable'),
(4, 'parent', 'Parent', 'Parent or guardian viewing linked children profiles, attendance, fees, homework, and results')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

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
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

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

-- 2. Schools (2 tenants for multi-school isolation proof)
INSERT INTO `schools` (`id`, `name`, `code`, `email`, `phone`, `address`, `website`, `plan_id`, `subscription_status`, `subscription_expires_at`, `is_active`) VALUES
(1, 'Oakridge International Academy', 'OAK-001', 'office@oakridge.edu', '+1 (555) 234-8910', '420 Oakridge Campus Blvd, Springfield, IL 62704', 'https://oakridge.edu', 2, 'active', DATE_ADD(CURDATE(), INTERVAL 240 DAY), 1),
(2, 'Riverdale Public School', 'RIV-002', 'hello@riverdale.edu', '+1 (555) 892-1140', '88 Riverdale Drive, Austin, TX 78701', 'https://riverdale.edu', 1, 'trial', DATE_ADD(CURDATE(), INTERVAL 25 DAY), 1);

-- 3. Users
INSERT INTO `users` (`id`, `school_id`, `role_id`, `full_name`, `email`, `username`, `password_hash`, `phone`, `is_active`, `last_login_at`) VALUES
(1, NULL, 1, 'Alex Mercer (Super Admin)', 'superadmin@schooldesk.app', 'superadmin', '$2y$10$fljndHC6jrXlTMl5YDoxmO1J6NL2u1tlSU4BEmr2xBlXc3BorchbC', '+1-555-0100', 1, NOW()),
(2, 1, 2, 'Claire Bennett', 'admin@oakridge.edu', 'oakridge_admin', '$2y$10$xuifd98b9nckfMJKDu5BTOWwpNSu8Xmn8XISmwEuH15ChSVFd24M2', '+1-555-234-8911', 1, NOW()),
(3, 2, 2, 'Samuel Brooks', 'admin@riverdale.edu', 'riverdale_admin', '$2y$10$xuifd98b9nckfMJKDu5BTOWwpNSu8Xmn8XISmwEuH15ChSVFd24M2', '+1-555-892-1141', 1, NULL),
(4, 1, 3, 'Elena Vance', 'elena.vance@oakridge.edu', 'evance', '$2y$10$500Y73LofN64S0e6hZfNt.tuy3jRCj/dzNbu2/F3T5/nWWdgryoce', '+1-555-234-8921', 1, NOW()),
(5, 1, 3, 'Marcus Chen', 'marcus.chen@oakridge.edu', 'mchen', '$2y$10$500Y73LofN64S0e6hZfNt.tuy3jRCj/dzNbu2/F3T5/nWWdgryoce', '+1-555-234-8922', 1, NOW()),
(6, 1, 3, 'Sophia Patel', 'sophia.patel@oakridge.edu', 'spatel', '$2y$10$500Y73LofN64S0e6hZfNt.tuy3jRCj/dzNbu2/F3T5/nWWdgryoce', '+1-555-234-8923', 1, NULL),
(7, 1, 4, 'Priya Sharma', 'priya.sharma@parent.edu', 'psharma', '$2y$10$YhTcwLWqWAHrhGmUakil2e898HPEn3E4qwa22UWt9B8tzNK4CbA8O', '+1-555-401-2201', 1, NOW()),
(8, 1, 4, 'David Miller', 'david.miller@parent.edu', 'dmiller', '$2y$10$YhTcwLWqWAHrhGmUakil2e898HPEn3E4qwa22UWt9B8tzNK4CbA8O', '+1-555-401-2202', 1, NULL),
(9, 2, 3, 'Grace Lin', 'grace.lin@riverdale.edu', 'glin', '$2y$10$500Y73LofN64S0e6hZfNt.tuy3jRCj/dzNbu2/F3T5/nWWdgryoce', '+1-555-892-1145', 1, NULL);

-- 4. Academic Sessions & School Settings
INSERT INTO `academic_sessions` (`id`, `school_id`, `name`, `start_date`, `end_date`, `is_current`) VALUES
(1, 1, '2026-2027', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 180 DAY), '%Y-%m-01'), DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 180 DAY), '%Y-%m-28'), 1),
(2, 1, '2025-2026', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 545 DAY), '%Y-%m-01'), DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 185 DAY), '%Y-%m-28'), 0),
(3, 2, '2026-2027', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 150 DAY), '%Y-%m-01'), DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 210 DAY), '%Y-%m-28'), 1);

INSERT INTO `school_settings` (`school_id`, `academic_session_id`, `currency_symbol`, `currency_code`, `date_format`, `receipt_prefix`, `receipt_footer`, `authorized_signatory`, `admission_prefix`, `employee_prefix`, `late_fee_per_day`, `grading_rules_json`, `timetable_periods_json`) VALUES
(1, 1, '$', 'USD', 'M d, Y', 'OAK-RCPT', 'Thank you for partnering with Oakridge International Academy. Official computer-generated receipt.', 'Claire Bennett, Principal', 'OAK', 'OAK-EMP', 5.00,
'[{"grade":"A+","min":90,"max":100,"gpa":4.0,"pass":true,"remark":"Outstanding"},{"grade":"A","min":80,"max":89.99,"gpa":3.7,"pass":true,"remark":"Excellent"},{"grade":"B+","min":70,"max":79.99,"gpa":3.3,"pass":true,"remark":"Very Good"},{"grade":"B","min":60,"max":69.99,"gpa":3.0,"pass":true,"remark":"Good"},{"grade":"C","min":50,"max":59.99,"gpa":2.3,"pass":true,"remark":"Satisfactory"},{"grade":"D","min":35,"max":49.99,"gpa":1.5,"pass":true,"remark":"Needs Improvement"},{"grade":"F","min":0,"max":34.99,"gpa":0.0,"pass":false,"remark":"Fail"}]',
'[{"period":1,"start":"08:30","end":"09:15","is_break":false},{"period":2,"start":"09:15","end":"10:00","is_break":false},{"period":3,"start":"10:00","end":"10:20","is_break":true,"label":"Morning Break"},{"period":4,"start":"10:20","end":"11:05","is_break":false},{"period":5,"start":"11:05","end":"11:50","is_break":false},{"period":6,"start":"11:50","end":"12:35","is_break":false}]'),
(2, 3, '$', 'USD', 'M d, Y', 'RIV-RCPT', 'Riverdale Public School official receipt.', 'Samuel Brooks, Principal', 'RIV', 'RIV-EMP', 2.50,
'[{"grade":"A","min":85,"max":100,"gpa":4.0,"pass":true,"remark":"Distinction"},{"grade":"B","min":70,"max":84.99,"gpa":3.2,"pass":true,"remark":"Merit"},{"grade":"C","min":50,"max":69.99,"gpa":2.5,"pass":true,"remark":"Pass"},{"grade":"F","min":0,"max":49.99,"gpa":0.0,"pass":false,"remark":"Fail"}]',
'[{"period":1,"start":"08:30","end":"09:15","is_break":false},{"period":2,"start":"09:15","end":"10:00","is_break":false}]');

-- 5. Teachers & Staff
INSERT INTO `teachers` (`id`, `school_id`, `user_id`, `employee_id`, `first_name`, `last_name`, `email`, `phone`, `gender`, `dob`, `qualification`, `specialization`, `joining_date`, `salary`, `address`, `status`) VALUES
(1, 1, 4, 'OAK-EMP-001', 'Elena', 'Vance', 'elena.vance@oakridge.edu', '+1-555-234-8921', 'female', '1989-04-12', 'M.Sc Mathematics, B.Ed', 'Mathematics & Calculus', DATE_SUB(CURDATE(), INTERVAL 900 DAY), 4800.00, '18 Maple Street, Springfield', 'active'),
(2, 1, 5, 'OAK-EMP-002', 'Marcus', 'Chen', 'marcus.chen@oakridge.edu', '+1-555-234-8922', 'male', '1986-09-21', 'M.Sc Physics', 'Physics & STEM Lab', DATE_SUB(CURDATE(), INTERVAL 760 DAY), 4650.00, '74 Cedar Lane, Springfield', 'active'),
(3, 1, 6, 'OAK-EMP-003', 'Sophia', 'Patel', 'sophia.patel@oakridge.edu', '+1-555-234-8923', 'female', '1992-02-08', 'M.A English Literature', 'English & Communications', DATE_SUB(CURDATE(), INTERVAL 520 DAY), 4300.00, '91 Birch Ave, Springfield', 'active'),
(4, 2, 9, 'RIV-EMP-001', 'Grace', 'Lin', 'grace.lin@riverdale.edu', '+1-555-892-1145', 'female', '1990-11-19', 'B.Ed Science', 'General Science', DATE_SUB(CURDATE(), INTERVAL 400 DAY), 4100.00, '212 Austin Pkwy, Austin', 'active');

INSERT INTO `staff` (`id`, `school_id`, `employee_id`, `full_name`, `designation`, `department`, `email`, `phone`, `joining_date`, `salary`, `address`, `status`) VALUES
(1, 1, 'OAK-STF-001', 'Robert Alvarez', 'Senior Accountant', 'Finance & Billing', 'accounts@oakridge.edu', '+1-555-234-8950', DATE_SUB(CURDATE(), INTERVAL 820 DAY), 3800.00, '104 Pine Road, Springfield', 'active'),
(2, 1, 'OAK-STF-002', 'Hannah Brooks', 'Head Librarian', 'Library', 'library@oakridge.edu', '+1-555-234-8951', DATE_SUB(CURDATE(), INTERVAL 640 DAY), 3200.00, '56 Willow Court, Springfield', 'active');

-- 6. Classes, Sections, Subjects
INSERT INTO `classes` (`id`, `school_id`, `name`, `numeric_level`, `capacity`, `description`) VALUES
(1, 1, 'Grade 6', 6, 60, 'Middle School Foundation Year 6'),
(2, 1, 'Grade 7', 7, 60, 'Middle School Intermediate Year 7'),
(3, 1, 'Grade 8', 8, 60, 'Middle School Senior Year 8'),
(4, 1, 'Grade 9', 9, 60, 'High School Preparatory Year 9'),
(5, 2, 'Grade 5', 5, 45, 'Riverdale Elementary Year 5');

INSERT INTO `sections` (`id`, `school_id`, `class_id`, `name`, `room_number`, `capacity`, `class_teacher_id`) VALUES
(1, 1, 1, 'A', 'Room 101', 30, 1),
(2, 1, 1, 'B', 'Room 102', 30, 3),
(3, 1, 2, 'A', 'Room 201', 30, 2),
(4, 1, 3, 'A', 'Room 301', 30, 1),
(5, 1, 4, 'A', 'Room 401', 30, 2),
(6, 2, 5, 'A', 'R-101', 30, 4);

INSERT INTO `subjects` (`id`, `school_id`, `name`, `code`, `type`, `description`) VALUES
(1, 1, 'Mathematics', 'MATH-101', 'core', 'Algebra, Geometry, and Quantitative Reasoning'),
(2, 1, 'Science', 'SCI-102', 'core', 'Physics, Chemistry, and Life Sciences'),
(3, 1, 'English Language', 'ENG-103', 'core', 'Reading Comprehension, Writing, and Literature'),
(4, 1, 'Computer Science', 'CS-104', 'practical', 'Algorithms, Digital Literacy, and Coding'),
(5, 1, 'Social Studies', 'SOC-105', 'core', 'History, Geography, and Civics'),
(6, 2, 'General Science', 'RIV-SCI', 'core', 'Riverdale Elementary Science');

INSERT INTO `class_subjects` (`school_id`, `class_id`, `section_id`, `subject_id`, `teacher_id`) VALUES
(1, 1, 1, 1, 1),
(1, 1, 1, 2, 2),
(1, 1, 1, 3, 3),
(1, 1, 1, 4, 2),
(1, 2, 3, 1, 1),
(1, 2, 3, 2, 2),
(1, 2, 3, 3, 3),
(1, 3, 4, 1, 1),
(1, 3, 4, 2, 2),
(1, 3, 4, 3, 3),
(2, 5, 6, 6, 4);

-- 7. Parents & Students
INSERT INTO `parents` (`id`, `school_id`, `user_id`, `father_name`, `mother_name`, `guardian_name`, `email`, `phone`, `alternate_phone`, `occupation`, `address`) VALUES
(1, 1, 7, 'Rajesh Sharma', 'Priya Sharma', 'Priya Sharma', 'priya.sharma@parent.edu', '+1-555-401-2201', '+1-555-401-2299', 'Software Architect', '312 Sunset Ridge, Springfield, IL'),
(2, 1, 8, 'David Miller', 'Laura Miller', 'David Miller', 'david.miller@parent.edu', '+1-555-401-2202', '+1-555-401-2288', 'Civil Engineer', '88 Meadowbrook Ave, Springfield, IL'),
(3, 1, NULL, 'Omar Hassan', 'Nadia Hassan', 'Nadia Hassan', 'nadia.hassan@example.com', '+1-555-401-2203', NULL, 'Pharmacist', '19 Oak Park Lane, Springfield, IL'),
(4, 1, NULL, 'Thomas Wright', 'Rebecca Wright', 'Rebecca Wright', 'rebecca.wright@example.com', '+1-555-401-2204', NULL, 'Business Owner', '510 Westview Dr, Springfield, IL');

INSERT INTO `students` (`id`, `school_id`, `admission_no`, `roll_number`, `first_name`, `last_name`, `gender`, `dob`, `blood_group`, `email`, `phone`, `emergency_contact_name`, `emergency_contact_phone`, `address`, `previous_school`, `previous_class`, `admission_date`, `class_id`, `section_id`, `academic_session_id`, `status`, `notes`) VALUES
(1, 1, 'OAK-2026-0001', '6A-01', 'Aarav', 'Sharma', 'male', '2014-05-14', 'O+', 'aarav.sharma@student.oakridge.edu', '+1-555-401-2201', 'Priya Sharma', '+1-555-401-2201', '312 Sunset Ridge, Springfield, IL', 'Greenwood Primary', 'Grade 5', DATE_SUB(CURDATE(), INTERVAL 175 DAY), 1, 1, 1, 'active', 'Honors math track student'),
(2, 1, 'OAK-2026-0002', '7A-01', 'Ananya', 'Sharma', 'female', '2013-08-22', 'A+', 'ananya.sharma@student.oakridge.edu', '+1-555-401-2201', 'Priya Sharma', '+1-555-401-2201', '312 Sunset Ridge, Springfield, IL', 'Greenwood Primary', 'Grade 6', DATE_SUB(CURDATE(), INTERVAL 175 DAY), 2, 3, 1, 'active', 'Robotics club member'),
(3, 1, 'OAK-2026-0003', '6A-02', 'Liam', 'Miller', 'male', '2014-11-03', 'B+', NULL, '+1-555-401-2202', 'David Miller', '+1-555-401-2202', '88 Meadowbrook Ave, Springfield, IL', 'St. Jude Elementary', 'Grade 5', DATE_SUB(CURDATE(), INTERVAL 140 DAY), 1, 1, 1, 'active', 'Track & Field team'),
(4, 1, 'OAK-2026-0004', '6A-03', 'Zara', 'Hassan', 'female', '2014-03-19', 'AB+', NULL, '+1-555-401-2203', 'Nadia Hassan', '+1-555-401-2203', '19 Oak Park Lane, Springfield, IL', 'Springfield Elementary', 'Grade 5', DATE_SUB(CURDATE(), INTERVAL 95 DAY), 1, 1, 1, 'active', NULL),
(5, 1, 'OAK-2026-0005', '6B-01', 'Noah', 'Wright', 'male', '2014-07-28', 'O-', NULL, '+1-555-401-2204', 'Rebecca Wright', '+1-555-401-2204', '510 Westview Dr, Springfield, IL', 'Northside Academy', 'Grade 5', DATE_SUB(CURDATE(), INTERVAL 42 DAY), 1, 2, 1, 'active', NULL),
(6, 1, 'OAK-2026-0006', '8A-01', 'Maya', 'Collins', 'female', '2012-09-12', 'A-', NULL, '+1-555-401-2205', 'Daniel Collins', '+1-555-401-2205', '240 Elm Street, Springfield, IL', 'Springfield Middle', 'Grade 7', DATE_SUB(CURDATE(), INTERVAL 18 DAY), 3, 4, 1, 'active', 'Merit scholarship recipient'),
(7, 1, 'OAK-2026-0007', '9A-01', 'Ethan', 'Brooks', 'male', '2011-12-05', 'B-', NULL, '+1-555-401-2206', 'Sarah Brooks', '+1-555-401-2206', '17 Lakeview Blvd, Springfield, IL', 'Springfield Middle', 'Grade 8', DATE_SUB(CURDATE(), INTERVAL 7 DAY), 4, 5, 1, 'active', NULL),
(8, 2, 'RIV-2026-0001', '5A-01', 'Chloe', 'Adams', 'female', '2015-04-10', 'O+', NULL, '+1-555-892-9901', 'Mark Adams', '+1-555-892-9901', '45 Barton Springs Rd, Austin, TX', 'Austin Primary', 'Grade 4', DATE_SUB(CURDATE(), INTERVAL 60 DAY), 5, 6, 3, 'active', 'Riverdale tenant isolation sample');

INSERT INTO `parent_students` (`school_id`, `parent_id`, `student_id`, `relationship`, `is_primary`) VALUES
(1, 1, 1, 'Mother', 1),
(1, 1, 2, 'Mother', 1),
(1, 2, 3, 'Father', 1),
(1, 3, 4, 'Mother', 1),
(1, 4, 5, 'Mother', 1);

-- 8. Attendance (Today + past 6 days for rich charts)
INSERT INTO `attendance` (`school_id`, `academic_session_id`, `student_id`, `class_id`, `section_id`, `attendance_date`, `status`, `remarks`, `marked_by`) VALUES
(1, 1, 1, 1, 1, CURDATE(), 'present', NULL, 4),
(1, 1, 2, 2, 3, CURDATE(), 'present', NULL, 5),
(1, 1, 3, 1, 1, CURDATE(), 'late', 'Bus arrived 10 mins late', 4),
(1, 1, 4, 1, 1, CURDATE(), 'present', NULL, 4),
(1, 1, 5, 1, 2, CURDATE(), 'absent', 'Parent called in sick', 6),
(1, 1, 6, 3, 4, CURDATE(), 'present', NULL, 4),
(1, 1, 7, 4, 5, CURDATE(), 'present', NULL, 5),
(1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 4),
(1, 1, 2, 2, 3, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 5),
(1, 1, 3, 1, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 4),
(1, 1, 4, 1, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'leave', 'Medical appointment', 4),
(1, 1, 5, 1, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 6),
(1, 1, 6, 3, 4, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 4),
(1, 1, 7, 4, 5, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'present', NULL, 5),
(1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'present', NULL, 4),
(1, 1, 2, 2, 3, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'present', NULL, 5),
(1, 1, 3, 1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'present', NULL, 4),
(1, 1, 4, 1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'present', NULL, 4),
(1, 1, 5, 1, 2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'present', NULL, 6),
(1, 1, 6, 3, 4, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'late', NULL, 4),
(1, 1, 7, 4, 5, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'absent', NULL, 5),
(1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 4),
(1, 1, 2, 2, 3, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 5),
(1, 1, 3, 1, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'absent', NULL, 4),
(1, 1, 4, 1, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 4),
(1, 1, 5, 1, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 6),
(1, 1, 6, 3, 4, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 4),
(1, 1, 7, 4, 5, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'present', NULL, 5),
(1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 4),
(1, 1, 2, 2, 3, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 5),
(1, 1, 3, 1, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 4),
(1, 1, 4, 1, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 4),
(1, 1, 5, 1, 2, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 6),
(1, 1, 6, 3, 4, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 4),
(1, 1, 7, 4, 5, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'present', NULL, 5),
(2, 3, 8, 5, 6, CURDATE(), 'present', NULL, 9);

INSERT INTO `teacher_attendance` (`school_id`, `teacher_id`, `attendance_date`, `status`, `check_in_time`, `check_out_time`, `marked_by`) VALUES
(1, 1, CURDATE(), 'present', '08:05:00', NULL, 2),
(1, 2, CURDATE(), 'present', '08:12:00', NULL, 2),
(1, 3, CURDATE(), 'present', '08:15:00', NULL, 2);

-- 9. Fee Categories, Structures, Student Fees, Immutable Payments & Receipts
INSERT INTO `fee_categories` (`id`, `school_id`, `name`, `code`, `description`, `is_recurring`) VALUES
(1, 1, 'Monthly Tuition Fee', 'TUITION', 'Standard monthly academic tuition', 1),
(2, 1, 'Admission Fee', 'ADMISSION', 'One-time enrollment and registration fee', 0),
(3, 1, 'Examination Fee', 'EXAM', 'Term and final examination assessment fee', 0),
(4, 1, 'Transport Fee', 'TRANSPORT', 'Monthly school bus transport service', 1),
(5, 1, 'Library Fee', 'LIBRARY', 'Annual library resources and reading club', 0),
(6, 2, 'Riverdale Tuition', 'RIV-TUI', 'Monthly tuition for Riverdale', 1);

INSERT INTO `fee_structures` (`id`, `school_id`, `academic_session_id`, `class_id`, `fee_category_id`, `amount`, `frequency`, `due_day`) VALUES
(1, 1, 1, 1, 1, 350.00, 'monthly', 10),
(2, 1, 1, 2, 1, 380.00, 'monthly', 10),
(3, 1, 1, 3, 1, 420.00, 'monthly', 10),
(4, 1, 1, 4, 1, 460.00, 'monthly', 10),
(5, 1, 1, 1, 3, 75.00, 'one_time', 15),
(6, 1, 1, 2, 3, 75.00, 'one_time', 15);

INSERT INTO `student_fees` (`id`, `school_id`, `academic_session_id`, `student_id`, `fee_category_id`, `fee_structure_id`, `title`, `billing_month`, `due_date`, `base_amount`, `discount_amount`, `scholarship_amount`, `late_fee_amount`, `paid_amount`, `status`, `notes`) VALUES
(1, 1, 1, 1, 1, 1, 'Tuition Fee - 2 Months Prior', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 60 DAY), '%Y-%m'), DATE_SUB(CURDATE(), INTERVAL 50 DAY), 350.00, 0.00, 0.00, 0.00, 350.00, 'paid', 'Cleared on time'),
(2, 1, 1, 1, 1, 1, 'Tuition Fee - Last Month', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '%Y-%m'), DATE_SUB(CURDATE(), INTERVAL 20 DAY), 350.00, 25.00, 0.00, 0.00, 325.00, 'paid', 'Sibling discount applied'),
(3, 1, 1, 1, 1, 1, 'Tuition Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 350.00, 25.00, 0.00, 0.00, 150.00, 'partial', 'Partial installment paid'),
(4, 1, 1, 2, 1, 2, 'Tuition Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 380.00, 0.00, 50.00, 0.00, 330.00, 'paid', 'Robotics merit scholarship'),
(5, 1, 1, 3, 1, 1, 'Tuition Fee - Last Month', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '%Y-%m'), DATE_SUB(CURDATE(), INTERVAL 15 DAY), 350.00, 0.00, 0.00, 20.00, 0.00, 'overdue', 'Overdue with late fee'),
(6, 1, 1, 3, 4, NULL, 'Transport Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 90.00, 0.00, 0.00, 0.00, 0.00, 'pending', 'North Route Bus'),
(7, 1, 1, 4, 1, 1, 'Tuition Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 350.00, 0.00, 0.00, 0.00, 350.00, 'paid', NULL),
(8, 1, 1, 5, 1, 1, 'Tuition Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 350.00, 0.00, 0.00, 0.00, 0.00, 'pending', NULL),
(9, 1, 1, 6, 1, 3, 'Tuition Fee - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 420.00, 0.00, 100.00, 0.00, 320.00, 'paid', 'Academic scholarship'),
(10, 1, 1, 7, 2, NULL, 'Admission Fee', NULL, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 250.00, 0.00, 0.00, 0.00, 250.00, 'paid', 'New admission fee'),
(11, 2, 3, 8, 6, NULL, 'Riverdale Tuition - Current Month', DATE_FORMAT(CURDATE(), '%Y-%m'), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 290.00, 0.00, 0.00, 0.00, 290.00, 'paid', NULL);

INSERT INTO `payments` (`id`, `school_id`, `student_id`, `student_fee_id`, `payment_reference`, `amount`, `payment_method`, `payment_date`, `transaction_ref`, `notes`, `collected_by`) VALUES
(1, 1, 1, 1, 'PAY-OAK-1001', 350.00, 'bank_transfer', DATE_SUB(CURDATE(), INTERVAL 55 DAY), 'TXN-8841201', 'Online bank transfer', 2),
(2, 1, 1, 2, 'PAY-OAK-1002', 325.00, 'upi', DATE_SUB(CURDATE(), INTERVAL 25 DAY), 'UPI-4920193', 'Paid via parent UPI', 2),
(3, 1, 1, 3, 'PAY-OAK-1003', 150.00, 'upi', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'UPI-5529012', 'First installment', 2),
(4, 1, 2, 4, 'PAY-OAK-1004', 330.00, 'bank_transfer', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'TXN-9940120', 'Paid in full', 2),
(5, 1, 4, 7, 'PAY-OAK-1005', 350.00, 'cash', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'CASH-DESK-09', 'Paid at front desk', 2),
(6, 1, 6, 9, 'PAY-OAK-1006', 320.00, 'cheque', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'CHQ-771024', 'Cheque cleared', 2),
(7, 1, 7, 10, 'PAY-OAK-1007', 250.00, 'upi', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'UPI-7741008', 'Admission settlement', 2),
(8, 2, 8, 11, 'PAY-RIV-1001', 290.00, 'cash', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'CASH-01', 'Riverdale isolated payment', 3);

INSERT INTO `payment_receipts` (`id`, `school_id`, `payment_id`, `receipt_number`, `student_id`, `total_fee_snapshot`, `discount_snapshot`, `paid_snapshot`, `balance_snapshot`, `issued_by`, `issued_at`) VALUES
(1, 1, 1, 'OAK-RCPT-2026-0001', 1, 350.00, 0.00, 350.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 55 DAY)),
(2, 1, 2, 'OAK-RCPT-2026-0002', 1, 350.00, 25.00, 325.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 25 DAY)),
(3, 1, 3, 'OAK-RCPT-2026-0003', 1, 350.00, 25.00, 150.00, 175.00, 2, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 1, 4, 'OAK-RCPT-2026-0004', 2, 380.00, 50.00, 330.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, 1, 5, 'OAK-RCPT-2026-0005', 4, 350.00, 0.00, 350.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 1, 6, 'OAK-RCPT-2026-0006', 6, 420.00, 100.00, 320.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(7, 1, 7, 'OAK-RCPT-2026-0007', 7, 250.00, 0.00, 250.00, 0.00, 2, DATE_SUB(NOW(), INTERVAL 6 DAY)),
(8, 2, 8, 'RIV-RCPT-2026-0001', 8, 290.00, 0.00, 290.00, 0.00, 3, DATE_SUB(NOW(), INTERVAL 2 DAY));

-- 10. Examinations, Subjects & Marks
INSERT INTO `examinations` (`id`, `school_id`, `academic_session_id`, `name`, `exam_type`, `start_date`, `end_date`, `description`, `is_published`) VALUES
(1, 1, 1, 'Midterm Assessment 2026', 'midterm', DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 14 DAY), 'Term 1 comprehensive evaluation', 1),
(2, 1, 1, 'Winter Unit Test', 'unit_test', DATE_ADD(CURDATE(), INTERVAL 12 DAY), DATE_ADD(CURDATE(), INTERVAL 16 DAY), 'Upcoming diagnostic evaluation', 0);

INSERT INTO `exam_subjects` (`id`, `school_id`, `exam_id`, `class_id`, `subject_id`, `exam_date`, `start_time`, `end_time`, `room_number`, `max_marks`, `passing_marks`) VALUES
(1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 20 DAY), '09:00:00', '11:00:00', 'Room 101', 100.00, 35.00),
(2, 1, 1, 1, 2, DATE_SUB(CURDATE(), INTERVAL 18 DAY), '09:00:00', '11:00:00', 'Room 101', 100.00, 35.00),
(3, 1, 1, 1, 3, DATE_SUB(CURDATE(), INTERVAL 16 DAY), '09:00:00', '11:00:00', 'Room 101', 100.00, 35.00),
(4, 1, 1, 2, 1, DATE_SUB(CURDATE(), INTERVAL 20 DAY), '09:00:00', '11:00:00', 'Room 201', 100.00, 35.00),
(5, 1, 1, 2, 2, DATE_SUB(CURDATE(), INTERVAL 18 DAY), '09:00:00', '11:00:00', 'Room 201', 100.00, 35.00),
(6, 1, 2, 1, 1, DATE_ADD(CURDATE(), INTERVAL 12 DAY), '09:00:00', '10:30:00', 'Room 101', 50.00, 18.00);

INSERT INTO `marks` (`school_id`, `exam_id`, `exam_subject_id`, `student_id`, `marks_obtained`, `is_absent`, `grade`, `remarks`, `entered_by`) VALUES
(1, 1, 1, 1, 94.00, 0, 'A+', 'Exceptional problem solving', 4),
(1, 1, 2, 1, 88.00, 0, 'A', 'Strong lab concepts', 5),
(1, 1, 3, 1, 85.00, 0, 'A', 'Clear essay structure', 6),
(1, 1, 1, 3, 76.00, 0, 'B+', 'Consistent progress', 4),
(1, 1, 2, 3, 71.00, 0, 'B+', 'Good effort', 5),
(1, 1, 3, 3, 68.00, 0, 'B', 'Keep practicing grammar', 6),
(1, 1, 1, 4, 89.00, 0, 'A', 'Very good work', 4),
(1, 1, 2, 4, 92.00, 0, 'A+', 'Top score in Science', 5),
(1, 1, 3, 4, 81.00, 0, 'A', 'Great comprehension', 6),
(1, 1, 4, 2, 96.00, 0, 'A+', 'First rank in Grade 7 Math', 4),
(1, 1, 5, 2, 91.00, 0, 'A+', 'Excellent practical application', 5);

-- 11. Homework & Submissions
INSERT INTO `homework` (`id`, `school_id`, `academic_session_id`, `class_id`, `section_id`, `subject_id`, `teacher_id`, `title`, `description`, `assigned_date`, `due_date`, `status`) VALUES
(1, 1, 1, 1, 1, 1, 1, 'Linear Equations Practice Set #4', 'Complete exercises 1 through 15 on page 78. Show all algebraic steps clearly in your notebook.', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'active'),
(2, 1, 1, 1, 1, 2, 2, 'Solar System & Gravity Lab Worksheet', 'Write a 1-page summary comparing gravitational pull across the inner planets.', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'active'),
(3, 1, 1, 2, 3, 1, 1, 'Pythagorean Theorem Applications', 'Solve the 10 word problems in worksheet module 6 and sketch diagrams.', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 4 DAY), 'active');

INSERT INTO `homework_submissions` (`school_id`, `homework_id`, `student_id`, `status`, `remarks`, `submitted_at`) VALUES
(1, 1, 1, 'submitted', 'Uploaded early', NOW()),
(1, 1, 3, 'pending', NULL, NULL),
(1, 2, 1, 'pending', NULL, NULL),
(1, 3, 2, 'pending', NULL, NULL);

-- 12. Conflict-Free Weekly Timetable
INSERT INTO `timetable` (`school_id`, `academic_session_id`, `class_id`, `section_id`, `day_of_week`, `period_number`, `start_time`, `end_time`, `is_break`, `break_label`, `subject_id`, `teacher_id`, `room_number`) VALUES
(1, 1, 1, 1, 'Monday', 1, '08:30:00', '09:15:00', 0, NULL, 1, 1, 'Room 101'),
(1, 1, 1, 1, 'Monday', 2, '09:15:00', '10:00:00', 0, NULL, 2, 2, 'Room 101'),
(1, 1, 1, 1, 'Monday', 3, '10:00:00', '10:20:00', 1, 'Morning Break', NULL, NULL, NULL),
(1, 1, 1, 1, 'Monday', 4, '10:20:00', '11:05:00', 0, NULL, 3, 3, 'Room 101'),
(1, 1, 1, 1, 'Tuesday', 1, '08:30:00', '09:15:00', 0, NULL, 3, 3, 'Room 101'),
(1, 1, 1, 1, 'Tuesday', 2, '09:15:00', '10:00:00', 0, NULL, 1, 1, 'Room 101'),
(1, 1, 1, 1, 'Tuesday', 3, '10:00:00', '10:20:00', 1, 'Morning Break', NULL, NULL, NULL),
(1, 1, 1, 1, 'Tuesday', 4, '10:20:00', '11:05:00', 0, NULL, 4, 2, 'STEM Lab'),
(1, 1, 2, 3, 'Monday', 1, '08:30:00', '09:15:00', 0, NULL, 2, 2, 'Room 201'),
(1, 1, 2, 3, 'Monday', 2, '09:15:00', '10:00:00', 0, NULL, 1, 1, 'Room 201');

-- 13. Announcements, Upcoming Events & Notifications
INSERT INTO `announcements` (`school_id`, `title`, `content`, `category`, `target_audience`, `target_class_id`, `event_date`, `is_pinned`, `published_at`, `created_by`) VALUES
(1, 'Annual Science & Robotics Fair 2026', 'Join us in the Main Auditorium for student STEM showcases, robotics demonstrations, and parent innovation booths starting at 10:00 AM.', 'event', 'all', NULL, DATE_ADD(CURDATE(), INTERVAL 6 DAY), 1, NOW(), 2),
(1, 'Parent-Teacher Conference Day', 'Individual 15-minute progress reviews for Grades 6 through 9. Please reserve your slot through the front office.', 'event', 'parents', NULL, DATE_ADD(CURDATE(), INTERVAL 10 DAY), 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 2),
(1, 'Midterm Report Cards Published', 'Term 1 midterm grades and printable PDF report cards are now available in the Parent Portal.', 'notice', 'parents', NULL, NULL, 0, DATE_SUB(NOW(), INTERVAL 2 DAY), 2),
(1, 'Faculty Curriculum Workshop', 'Mandatory curriculum alignment meeting for all teaching staff in Conference Room B at 3:30 PM.', 'general', 'teachers', NULL, DATE_ADD(CURDATE(), INTERVAL 4 DAY), 0, DATE_SUB(NOW(), INTERVAL 1 DAY), 2);

INSERT INTO `notifications` (`school_id`, `user_id`, `type`, `title`, `message`, `link`, `is_read`) VALUES
(1, 2, 'payment', 'Fee Payment Recorded', 'Receipt OAK-RCPT-2026-0005 issued for Zara Hassan ($350.00).', '/admin/fees.php', 0),
(1, 2, 'admission', 'New Admission Registered', 'Ethan Brooks was enrolled in Grade 9 - A.', '/admin/students.php', 0),
(1, 7, 'exam', 'Midterm Report Card Ready', 'Aarav and Ananya Sharma midterm results are published.', '/parent/exams.php', 0),
(1, 7, 'homework', 'New Math Homework Posted', 'Linear Equations Practice Set #4 is due in 3 days.', '/parent/homework.php', 0),
(1, 4, 'announcement', 'Faculty Curriculum Workshop', 'Curriculum alignment workshop scheduled in 4 days.', '/teacher/dashboard.php', 0);

-- 14. Expenses
INSERT INTO `expense_categories` (`id`, `school_id`, `name`, `description`) VALUES
(1, 1, 'Utilities & Campus', 'Electricity, water, internet, and maintenance'),
(2, 1, 'Lab & Classroom Supplies', 'Science equipment, books, stationery'),
(3, 1, 'Staff Payroll', 'Monthly faculty and administrative salaries'),
(4, 1, 'Transport Fuel & Maintenance', 'Bus fuel, servicing, and safety checks');

INSERT INTO `expenses` (`school_id`, `expense_category_id`, `title`, `amount`, `expense_date`, `payment_method`, `reference_no`, `description`, `recorded_by`) VALUES
(1, 1, 'Campus Electricity & Fiber Internet', 640.00, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'bank_transfer', 'UTIL-2026-12', 'Monthly utility settlement', 2),
(1, 2, 'Physics Lab Microscopes & Kits', 485.00, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 'card', 'LAB-9921', 'Grade 7 & 8 practical lab upgrade', 2),
(1, 4, 'School Bus #1 Scheduled Servicing', 310.00, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'upi', 'BUS-SRV-04', 'Brake inspection and oil change', 2);

-- 15. Library Books & Issues
INSERT INTO `books` (`id`, `school_id`, `title`, `author`, `isbn`, `category`, `publisher`, `shelf_location`, `total_quantity`, `available_quantity`) VALUES
(1, 1, 'Conceptual Physics Essentials', 'Paul G. Hewitt', '978-0321909107', 'Science', 'Pearson', 'SCI-A1', 12, 11),
(2, 1, 'Introduction to Algebra', 'Richard Rusczyk', '978-1934124147', 'Mathematics', 'AoPS', 'MTH-B2', 10, 9),
(3, 1, 'To Kill a Mockingbird', 'Harper Lee', '978-0061120084', 'Literature', 'HarperCollins', 'LIT-C4', 15, 15),
(4, 1, 'Clean Code Foundations', 'Robert C. Martin', '978-0132350884', 'Computer Science', 'Prentice Hall', 'CS-D1', 8, 8);

INSERT INTO `book_issues` (`school_id`, `book_id`, `student_id`, `issued_by`, `issue_date`, `due_date`, `return_date`, `status`, `fine_amount`, `fine_paid`, `remarks`) VALUES
(1, 1, 1, 2, DATE_SUB(CURDATE(), INTERVAL 4 DAY), DATE_ADD(CURDATE(), INTERVAL 10 DAY), NULL, 'issued', 0.00, 0, 'Semester project reference'),
(1, 2, 3, 2, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, 'overdue', 6.00, 0, 'Overdue reminder sent');

-- 16. Transport Vehicles, Routes & Student Assignments
INSERT INTO `transport_vehicles` (`id`, `school_id`, `vehicle_number`, `vehicle_model`, `capacity`, `driver_name`, `driver_phone`, `driver_license`, `helper_name`, `status`) VALUES
(1, 1, 'IL-OAK-4021', 'Blue Bird Vision 40-Seater', 40, 'Carlos Mendez', '+1-555-701-8811', 'CDL-992014', 'Kevin Hart', 'active'),
(2, 1, 'IL-OAK-4022', 'Mercedes Sprinter 24-Seater', 24, 'Angela Morris', '+1-555-701-8812', 'CDL-883412', 'Leo Grant', 'active');

INSERT INTO `transport_routes` (`id`, `school_id`, `vehicle_id`, `route_name`, `start_point`, `end_point`, `stops_summary`, `monthly_fee`, `pickup_time`, `drop_time`) VALUES
(1, 1, 1, 'North Ridge Express', 'Sunset Ridge Plaza', 'Oakridge Campus', 'Sunset Ridge -> Meadowbrook Ave -> Oak Park -> Campus', 90.00, '07:35:00', '15:30:00'),
(2, 1, 2, 'Westview Shuttle', 'Westview Mall', 'Oakridge Campus', 'Westview Dr -> Elm Street -> Lakeview -> Campus', 85.00, '07:45:00', '15:35:00');

INSERT INTO `student_transport` (`school_id`, `student_id`, `route_id`, `pickup_stop`, `start_date`, `status`) VALUES
(1, 1, 1, 'Sunset Ridge Plaza', DATE_SUB(CURDATE(), INTERVAL 170 DAY), 'active'),
(1, 3, 1, 'Meadowbrook Ave', DATE_SUB(CURDATE(), INTERVAL 135 DAY), 'active'),
(1, 5, 2, 'Westview Dr', DATE_SUB(CURDATE(), INTERVAL 40 DAY), 'active');

SET FOREIGN_KEY_CHECKS = 1;
