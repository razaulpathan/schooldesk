// SchoolDesk Frontend Core JS
(function () {
  'use strict';

  function initIcons() {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  }

  // Mobile sidebar toggle
  const menuBtn = document.getElementById('mobileMenuBtn');
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.getElementById('sidebarOverlay');
  if (menuBtn && sidebar && overlay) {
    const closeSidebar = () => {
      sidebar.classList.remove('open');
      overlay.classList.remove('open');
    };
    menuBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      overlay.classList.toggle('open');
    });
    overlay.addEventListener('click', closeSidebar);
  }

  // Dropdown toggles (Notifications, User menu)
  document.querySelectorAll('[data-dropdown-toggle]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const targetId = btn.getAttribute('data-dropdown-toggle');
      const target = document.getElementById(targetId);
      document.querySelectorAll('.dropdown-menu.open').forEach((m) => {
        if (m !== target) m.classList.remove('open');
      });
      if (target) target.classList.toggle('open');
    });
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.dropdown-wrap')) {
      document.querySelectorAll('.dropdown-menu.open').forEach((m) => m.classList.remove('open'));
    }
  });

  // Modals
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) {
      el.classList.add('open');
      initIcons();
    }
  };

  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
  };

  document.querySelectorAll('[data-modal-open]').forEach((btn) => {
    btn.addEventListener('click', () => window.openModal(btn.getAttribute('data-modal-open')));
  });

  document.querySelectorAll('[data-modal-close]').forEach((btn) => {
    btn.addEventListener('click', () => window.closeModal(btn.getAttribute('data-modal-close')));
  });

  document.querySelectorAll('.modal-backdrop').forEach((backdrop) => {
    backdrop.addEventListener('click', (e) => {
      if (e.target === backdrop) backdrop.classList.remove('open');
    });
  });

  // Form submit loading state
  document.querySelectorAll('form[data-loading]').forEach((form) => {
    form.addEventListener('submit', () => {
      const btn = form.querySelector('button[type="submit"]');
      if (btn && !btn.disabled) {
        btn.classList.add('is-loading');
        const txt = btn.getAttribute('data-loading-text') || 'Saving...';
        btn.dataset.origHtml = btn.innerHTML;
        btn.textContent = txt;
      }
    });
  });

  // Confirmation helper
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Alert dismiss
  document.querySelectorAll('.alert-close').forEach((btn) => {
    btn.addEventListener('click', () => {
      const alertBox = btn.closest('.alert');
      if (alertBox) alertBox.remove();
    });
  });

  // Notifications API integration
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const baseUrlMeta = document.querySelector('meta[name="app-base-url"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
  const baseUrl = baseUrlMeta ? baseUrlMeta.getAttribute('content') : '';

  window.markNotificationRead = async function (notifId, link) {
    try {
      await fetch(baseUrl + '/api/notifications.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ action: 'mark_read', id: notifId })
      });
      const item = document.querySelector('.notif-item[data-notif-id="' + notifId + '"]');
      if (item) item.classList.remove('unread');
      const badge = document.getElementById('notifUnreadBadge');
      if (badge) {
        const next = Math.max(0, parseInt(badge.textContent || '0', 10) - 1);
        if (next === 0) badge.remove();
        else badge.textContent = String(next);
      }
      if (link && link !== '#' && link !== 'null') {
        window.location.href = baseUrl + link;
      }
    } catch (err) {
      if (link && link !== '#' && link !== 'null') window.location.href = baseUrl + link;
    }
  };

  const markAllBtn = document.getElementById('markAllNotifsBtn');
  if (markAllBtn) {
    markAllBtn.addEventListener('click', async () => {
      try {
        const res = await fetch(baseUrl + '/api/notifications.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({ action: 'mark_all_read' })
        });
        if (res.ok) {
          document.querySelectorAll('.notif-item.unread').forEach((el) => el.classList.remove('unread'));
          const badge = document.getElementById('notifUnreadBadge');
          if (badge) badge.remove();
        }
      } catch (e) {}
    });
  }

  document.addEventListener('DOMContentLoaded', initIcons);
  initIcons();
})();
