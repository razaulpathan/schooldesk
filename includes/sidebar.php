<?php
declare(strict_types=1);

$role = $user['role_slug'] ?? '';
$menuGroups = [];

if ($role === 'super_admin') {
    $menuGroups = [
        'Platform' => [
            ['key' => 'dashboard', 'label' => 'Platform Analytics', 'icon' => 'layout-dashboard', 'href' => '/super-admin/dashboard.php'],
            ['key' => 'schools',   'label' => 'Schools',            'icon' => 'building-2',       'href' => '/super-admin/schools.php'],
            ['key' => 'plans',     'label' => 'Subscription Plans', 'icon' => 'credit-card',      'href' => '/super-admin/plans.php'],
            ['key' => 'settings',  'label' => 'System Settings',    'icon' => 'settings',         'href' => '/super-admin/settings.php'],
        ],
    ];
} elseif ($role === 'school_admin') {
    $menuGroups = [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => '/admin/dashboard.php'],
        ],
        'People' => [
            ['key' => 'students', 'label' => 'Students',         'icon' => 'graduation-cap', 'href' => '/admin/students.php'],
            ['key' => 'parents',  'label' => 'Parents',          'icon' => 'users',          'href' => '/admin/parents.php'],
            ['key' => 'teachers', 'label' => 'Teachers & Staff', 'icon' => 'briefcase',      'href' => '/admin/teachers.php'],
        ],
        'Academics' => [
            ['key' => 'classes',    'label' => 'Classes & Sections', 'icon' => 'layers',         'href' => '/admin/classes.php'],
            ['key' => 'attendance', 'label' => 'Attendance',         'icon' => 'calendar-check', 'href' => '/admin/attendance.php'],
            ['key' => 'timetable',  'label' => 'Timetable',          'icon' => 'clock',          'href' => '/admin/timetable.php'],
            ['key' => 'exams',      'label' => 'Exams & Results',    'icon' => 'award',          'href' => '/admin/exams.php'],
            ['key' => 'homework',   'label' => 'Homework',           'icon' => 'book-open',      'href' => '/admin/homework.php'],
        ],
        'Finance & Operations' => [
            ['key' => 'fees',          'label' => 'Fees & Receipts', 'icon' => 'wallet',    'href' => '/admin/fees.php'],
            ['key' => 'expenses',      'label' => 'Expenses',        'icon' => 'receipt',   'href' => '/admin/expenses.php'],
            ['key' => 'library',       'label' => 'Library',         'icon' => 'library',   'href' => '/admin/library.php'],
            ['key' => 'transport',     'label' => 'Transport',       'icon' => 'bus',       'href' => '/admin/transport.php'],
            ['key' => 'announcements', 'label' => 'Notices & Events','icon' => 'megaphone', 'href' => '/admin/announcements.php'],
        ],
        'Insights & Setup' => [
            ['key' => 'reports',  'label' => 'Reports & Analytics', 'icon' => 'bar-chart-3', 'href' => '/admin/reports.php'],
            ['key' => 'settings', 'label' => 'School Settings',     'icon' => 'settings',    'href' => '/admin/settings.php'],
        ],
    ];
} elseif ($role === 'teacher') {
    $menuGroups = [
        'Faculty Portal' => [
            ['key' => 'dashboard',  'label' => 'Dashboard',        'icon' => 'layout-dashboard', 'href' => '/teacher/dashboard.php'],
            ['key' => 'classes',    'label' => 'Assigned Classes', 'icon' => 'users',            'href' => '/teacher/classes.php'],
            ['key' => 'attendance', 'label' => 'Daily Attendance', 'icon' => 'calendar-check',   'href' => '/teacher/attendance.php'],
            ['key' => 'homework',   'label' => 'Homework',         'icon' => 'book-open',        'href' => '/teacher/homework.php'],
            ['key' => 'exams',      'label' => 'Marks & Results',  'icon' => 'award',            'href' => '/teacher/exams.php'],
            ['key' => 'timetable',  'label' => 'My Timetable',     'icon' => 'clock',            'href' => '/teacher/timetable.php'],
        ],
    ];
} elseif ($role === 'parent') {
    $menuGroups = [
        'Parent Portal' => [
            ['key' => 'dashboard',     'label' => 'Overview',        'icon' => 'layout-dashboard', 'href' => '/parent/dashboard.php'],
            ['key' => 'profile',       'label' => 'Child Profile',   'icon' => 'user-check',       'href' => '/parent/profile.php'],
            ['key' => 'attendance',    'label' => 'Attendance',      'icon' => 'calendar-check',   'href' => '/parent/attendance.php'],
            ['key' => 'fees',          'label' => 'Fees & Receipts', 'icon' => 'wallet',           'href' => '/parent/fees.php'],
            ['key' => 'exams',         'label' => 'Exam Results',    'icon' => 'award',            'href' => '/parent/exams.php'],
            ['key' => 'homework',      'label' => 'Homework',        'icon' => 'book-open',        'href' => '/parent/homework.php'],
            ['key' => 'timetable',     'label' => 'Class Timetable', 'icon' => 'clock',            'href' => '/parent/timetable.php'],
            ['key' => 'announcements', 'label' => 'Announcements',   'icon' => 'megaphone',        'href' => '/parent/announcements.php'],
        ],
    ];
}
?>
<aside class="sidebar no-print" id="appSidebar">
    <div class="sidebar-brand">
        <a href="<?= e(role_home_url($role)) ?>" class="brand-link">
            <img src="<?= e($brandLogo) ?>" alt="Logo" class="brand-logo">
            <div>
                <div><?= e(APP_NAME) ?></div>
                <span class="brand-sub"><?= e($brandTitle) ?></span>
            </div>
        </a>
    </div>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <?php foreach ($menuGroups as $groupLabel => $items): ?>
            <div class="nav-section-label"><?= e($groupLabel) ?></div>
            <?php foreach ($items as $item): ?>
                <a href="<?= e(app_url($item['href'])) ?>" class="nav-item <?= $activeMenu === $item['key'] ? 'active' : '' ?>">
                    <i data-lucide="<?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user-chip">
            <span class="avatar-circle"><?= e(avatar_initials($user['full_name'] ?? 'SD')) ?></span>
            <div style="min-width:0;flex:1;">
                <div style="font-size:13px;font-weight:600;color:#F9FAFB;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($user['full_name'] ?? '') ?></div>
                <div style="font-size:11px;color:#9CA3AF;"><?= e($user['role_name'] ?? '') ?></div>
            </div>
        </div>
    </div>
</aside>
