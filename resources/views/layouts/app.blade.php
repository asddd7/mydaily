<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="fcm-device-url" content="{{ route('fcm.devices.store') }}">
    <meta name="telegram-sync-context-url" content="{{ route('telegram.sync-context') }}">
    <meta name="telegram-process-update-url" content="{{ route('telegram.process-update') }}">
    <meta name="telegram-acknowledge-update-url" content="{{ route('telegram.acknowledge-update') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1d4ed8">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="MyDaily">
    <link rel="manifest" href="{{ app()->environment('local') ? route('pwa.manifest') : '/manifest.php?v=4' }}">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <title>@yield('title', 'MyDaily')</title>
    @vite(['resources/css/style.css', 'resources/css/app.css', 'resources/css/ui-refresh.css', 'resources/js/page-loader.js', 'resources/js/push-notifications.js', 'resources/js/telegram-sync.js', 'resources/js/pwa-install.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @stack('styles')
</head>
<body>
@include('layouts.partials.page-loader')
<div class="layout">
    @include('layouts.partials.sidebar')
    <main class="content">
        @include('layouts.partials.topbar')

        @if (session('status'))
            <div class="success-msg" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="error-msg" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="error-msg" role="alert">{{ $errors->first() }}</div>
        @endif

        @yield('content')
    </main>
</div>
@include('layouts.partials.floating-actions')
@stack('scripts')
<script>
(() => {
    const badge = document.getElementById('notificationCount');
    const notificationToggle = document.getElementById('notificationToggle');
    const notificationDropdown = document.getElementById('notificationDropdown');
    const notificationList = document.getElementById('notificationList');
    const notificationSummary = document.getElementById('notificationSummary');
    const updateNotifications = () => fetch(@json(route('notifications.count')), { cache: 'no-store' })
        .then(response => {
            if (!response.ok) throw new Error(`Notification request failed: ${response.status}`);
            return response.json();
        })
        .then(data => {
            if (!Number.isFinite(Number(data.count)) || !Array.isArray(data.notifications)) {
                throw new Error('Notification response has an invalid format.');
            }
            const count = Number(data.count) || 0;
            badge.textContent = count ? String(count > 99 ? '99+' : count) : '';
            notificationToggle.setAttribute('aria-label', count ? `Tugas dan to-do belum selesai: ${count}` : 'Tidak ada tugas atau to-do belum selesai');
            notificationSummary.textContent = count ? `${count} item` : 'Semua tugas dan to-do selesai';
            notificationList.replaceChildren();

            if (!data.notifications.length) {
                const emptyMessage = document.createElement('p');
                emptyMessage.className = 'app-notification-empty';
                emptyMessage.textContent = 'Tidak ada tugas atau to-do yang belum selesai.';
                notificationList.append(emptyMessage);
                return;
            }

            data.notifications.forEach(notification => {
                const link = document.createElement('a');
                link.className = 'app-notification-item';
                link.href = notification.url;

                const name = document.createElement('span');
                name.className = 'app-notification-item-name';
                name.textContent = notification.title;

                const deadline = document.createElement('time');
                deadline.className = 'app-notification-item-deadline';
                deadline.dateTime = notification.date || '';
                deadline.textContent = notification.type === 'todo' ? 'To-do hari ini' : (notification.date || 'Tanpa tanggal');

                link.append(name, deadline);
                notificationList.append(link);
            });

            if (data.count > data.notifications.length) {
                const more = document.createElement('p');
                more.className = 'app-notification-more';
                more.textContent = `Dan ${data.count - data.notifications.length} tugas lainnya`;
                notificationList.append(more);
            }
        })
        .catch(error => console.error(error));
    updateNotifications();
    window.setInterval(updateNotifications, 60000);
    window.addEventListener('focus', updateNotifications);

    notificationToggle.addEventListener('click', () => {
        const isExpanded = notificationToggle.getAttribute('aria-expanded') === 'true';
        notificationToggle.setAttribute('aria-expanded', String(!isExpanded));
        notificationDropdown.hidden = isExpanded;
        if (!isExpanded) updateNotifications();
    });
    document.addEventListener('click', event => {
        if (
            !notificationDropdown.hidden
            && event.target instanceof Element
            && !event.target.closest('.app-notification')
        ) {
            notificationDropdown.hidden = true;
            notificationToggle.setAttribute('aria-expanded', 'false');
        }
    });
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !notificationDropdown.hidden) {
            notificationDropdown.hidden = true;
            notificationToggle.setAttribute('aria-expanded', 'false');
            notificationToggle.focus();
        }
    });

    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    document.getElementById('toggleSidebar').addEventListener('click', () => {
        if (window.matchMedia('(max-width: 768px)').matches) {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('active');
            return;
        }
        sidebar.classList.toggle('collapsed');
        localStorage.setItem('sidebar', sidebar.classList.contains('collapsed') ? 'collapsed' : 'expanded');
    });
    backdrop.addEventListener('click', () => {
        sidebar.classList.remove('show');
        backdrop.classList.remove('active');
    });
    document.querySelectorAll('.sidebar a').forEach(link => link.addEventListener('click', () => {
        if (window.matchMedia('(max-width: 768px)').matches) {
            sidebar.classList.remove('show');
            backdrop.classList.remove('active');
        }
    }));
    const setSidebarState = () => {
        if (window.matchMedia('(max-width: 768px)').matches) {
            sidebar.classList.remove('collapsed');
            sidebar.classList.remove('show');
            backdrop.classList.remove('active');
            return;
        }
        sidebar.classList.toggle('collapsed', localStorage.getItem('sidebar') === 'collapsed');
        sidebar.classList.remove('show');
        backdrop.classList.remove('active');
    };
    setSidebarState();
    window.addEventListener('resize', setSidebarState);
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            sidebar.classList.remove('show');
            backdrop.classList.remove('active');
        }
    });
})();
</script>
<script>
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  let running = false;

  async function syncWhatsAppRelay() {
    if (running) return;
    running = true;
    try {
      const ctxRes = await fetch('/settings/whatsapp/sync-context', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      if (!ctxRes.ok) return;
      const ctx = await ctxRes.json();
      if (!ctx.enabled || !ctx.worker_url || !ctx.ticket) return;

      const pendingRes = await fetch(`${ctx.worker_url}/whatsapp/pending`, {
        headers: { Authorization: `Bearer ${ctx.ticket}` },
      });
      if (!pendingRes.ok) return;
      const { items = [] } = await pendingRes.json();

      for (const item of items) {
        const procRes = await fetch('/settings/whatsapp/process-message', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf,
          },
          body: JSON.stringify({
            message_id: item.message_id,
            sender: item.sender,
            text: item.text,
          }),
        });
        if (!procRes.ok) continue;
        const procData = await procRes.json();

        await fetch(`${ctx.worker_url}/whatsapp/complete`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Authorization: `Bearer ${ctx.ticket}`,
          },
          body: JSON.stringify({
            message_id: item.message_id,
            claim_token: item.claim_token,
            reply: procData.reply ?? null,
          }),
        });
      }
    } catch (e) {
      console.warn('WA relay sync error:', e);
    } finally {
      running = false;
    }
  }

  syncWhatsAppRelay();
  setInterval(syncWhatsAppRelay, 5000);
})();
</script>
<script
    type="module"
    src="{{ asset('js/firebase-messaging.js') }}?v=4"
></script>
</body>
</html>
