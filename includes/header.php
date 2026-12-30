<?php
declare(strict_types=1);

$user = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$schoolId = ($user && $user['role_slug'] !== 'super_admin') ? (int)$user['school_id'] : 0;
$settings = school_settings($schoolId);
$unreadCount = $user ? unread_notification_count((int)$user['id']) : 0;
$notifs = $user ? recent_notifications((int)$user['id'], 10) : [];
$flash = flash_get();
$brandTitle = ($user && !empty($user['school_name'])) ? $user['school_name'] : APP_NAME;
$brandLogo = ($user && !empty($user['school_logo'])) ? app_url('/' . ltrim($user['school_logo'], '/')) : app_url('/assets/images/default-logo.svg');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base-url" content="<?= e(app_base_url()) ?>">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(app_url('/assets/images/default-logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('/assets/css/app.css')) ?>">
    <script src="<?= e(app_url('/assets/vendor/chart.umd.min.js')) ?>"></script>
    <script src="<?= e(app_url('/assets/vendor/lucide.min.js')) ?>"></script>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="main-wrapper">
        <header class="topbar no-print">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle navigation">
                    <i data-lucide="menu"></i>
                </button>
                <span class="page-heading"><?= e($pageTitle) ?></span>
            </div>
            <div class="topbar-right">
                <?php if ($schoolId > 0): ?>
                    <span class="session-pill">
                        <i data-lucide="calendar" style="width:14px;height:14px;color:var(--primary);"></i>
                        Session: <?= e($settings['session_name'] ?? 'Current') ?>
                    </span>
                <?php else: ?>
                    <span class="session-pill">
                        <i data-lucide="shield-check" style="width:14px;height:14px;color:var(--primary);"></i>
                        Platform Control
                    </span>
                <?php endif; ?>

                <div class="dropdown-wrap">
                    <button type="button" class="icon-btn" id="notifBellBtn" data-dropdown-toggle="notifDropdown" aria-label="Notifications">
                        <i data-lucide="bell" style="width:18px;height:18px;"></i>
                        <?php if ($unreadCount > 0): ?>
                            <span class="notif-badge" id="notifUnreadBadge"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu" id="notifDropdown">
                        <div class="dropdown-header">
                            <span>Notifications</span>
                            <button type="button" class="btn btn-ghost btn-sm" id="markAllNotifsBtn" style="padding:3px 8px;font-size:11.5px;">Mark all read</button>
                        </div>
                        <div class="notif-list">
                            <?php if (empty($notifs)): ?>
                                <div style="padding:24px 16px;text-align:center;color:var(--text-muted);font-size:13px;">No notifications yet.</div>
                            <?php else: ?>
                                <?php foreach ($notifs as $n): ?>
                                    <div class="notif-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>"
                                         data-notif-id="<?= (int)$n['id'] ?>"
                                         onclick="markNotificationRead(<?= (int)$n['id'] ?>, '<?= e($n['link'] ?? '#') ?>')">
                                        <span class="notif-item-title"><?= e($n['title']) ?></span>
                                        <span class="notif-item-msg"><?= e($n['message']) ?></span>
                                        <span class="notif-item-time"><?= e(date('M d, H:i', strtotime($n['created_at']))) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="dropdown-wrap">
                    <button type="button" class="btn btn-outline btn-sm" data-dropdown-toggle="userMenuDropdown" style="padding:5px 10px;">
                        <span class="avatar-circle" style="width:26px;height:26px;font-size:11px;"><?= e(avatar_initials($user['full_name'] ?? 'U')) ?></span>
                        <span style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($user['full_name'] ?? '') ?></span>
                        <i data-lucide="chevron-down" style="width:14px;height:14px;"></i>
                    </button>
                    <div class="dropdown-menu" id="userMenuDropdown" style="width:230px;">
                        <div style="padding:12px 16px;border-bottom:1px solid var(--border);">
                            <div style="font-weight:700;font-size:13px;"><?= e($user['full_name'] ?? '') ?></div>
                            <div style="font-size:11.5px;color:var(--text-muted);"><?= e($user['email'] ?? '') ?></div>
                            <span class="badge badge-primary" style="margin-top:6px;"><?= e($user['role_name'] ?? '') ?></span>
                        </div>
                        <div style="padding:8px;">
                            <form method="post" action="<?= e(app_url('/logout.php')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-ghost btn-sm" style="width:100%;justify-content:flex-start;color:var(--danger);">
                                    <i data-lucide="log-out"></i> Sign Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="content-container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="alert-close" aria-label="Close">&times;</button>
                </div>
            <?php endif; ?>
