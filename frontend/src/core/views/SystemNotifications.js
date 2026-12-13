import { API_BASE } from '@/core/config/api.js';
import { useAuthStore } from '@/core/stores/auth.js';

/**
 * Full-page Notifications Center shared by Director, Developer, Admin, and system views.
 * Mirrors the Design Studio Notifications UI with search, urgency/read filtering, and read tracking.
 */
export async function SystemNotifications(route, router) {
  const authStore = useAuthStore();
  const container = document.createElement('div');
  container.className = 'animate-fade-in';
  container.style.cssText = 'max-width: 1120px; margin: 0 auto;';

  const token = localStorage.getItem('token');
  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };

  let notifications = [];
  let searchQuery = '';
  let urgencyFilter = 'all';
  let readFilter = 'all';

  const roleTitles = {
    director: 'Director Notifications Center',
    developer: 'Developer Notifications Center',
    admin: 'Admin Notifications Center',
  };
  const pageTitle = roleTitles[authStore.role] || 'Notifications Center';

  function toast(msg, isError = false) {
    const t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = `
      position: fixed; bottom: 20px; right: 20px; z-index: 99999;
      background: ${isError ? '#dc2626' : '#059669'}; color: #fff;
      padding: 10px 18px; border-radius: 10px; font-weight: 700; font-size: 0.85rem;
      box-shadow: 0 10px 25px rgba(0,0,0,0.18);
    `;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 2600);
  }

  async function loadNotifications() {
    try {
      const resp = await fetch(`${API_BASE}/notifications`, { headers });
      if (resp.ok) {
        const body = await resp.json().catch(() => ({}));
        notifications = Array.isArray(body?.data) ? body.data : [];
      }
    } catch (e) {
      console.error('Failed to load notifications:', e);
    }
    render();
  }

  async function markRead(id) {
    const target = notifications.find(n => String(n.id) === String(id));
    if (!target || target.is_read) return;
    target.is_read = true;
    render();
    try {
      await fetch(`${API_BASE}/notifications/${id}/read`, { method: 'POST', headers });
    } catch (_) {}
  }

  async function markAllAsRead() {
    const unread = notifications.filter(n => !n.is_read);
    if (unread.length === 0) {
      toast('All notifications are already read');
      return;
    }
    unread.forEach(n => { n.is_read = true; });
    render();
    try {
      await Promise.all(unread.map(n => fetch(`${API_BASE}/notifications/${n.id}/read`, { method: 'POST', headers })));
      toast('All notifications marked as read');
    } catch (_) {
      toast('Failed to update some notifications', true);
    }
  }

  function formatDate(val) {
    if (!val) return 'Recently';
    const d = new Date(val);
    return Number.isNaN(d.getTime()) ? val : d.toLocaleString('en-IN', {
      day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit'
    });
  }

  function render() {
    const unreadCount = notifications.filter(n => !n.is_read).length;
    const filtered = notifications.filter(n => {
      const msg = (n.message || n.title || '').toLowerCase();
      const proj = (n.project?.title || '').toLowerCase();
      const matchSearch = !searchQuery || msg.includes(searchQuery.toLowerCase()) || proj.includes(searchQuery.toLowerCase());
      const u = (n.urgency || 'normal').toLowerCase();
      const matchUrgency = urgencyFilter === 'all' || u === urgencyFilter;
      const matchRead = readFilter === 'all' ||
        (readFilter === 'unread' && !n.is_read) ||
        (readFilter === 'read' && n.is_read);
      return matchSearch && matchUrgency && matchRead;
    });

    container.innerHTML = `
      <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.5rem; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
          <div>
            <div style="display: flex; align-items: center; gap: 0.65rem;">
              <h2 style="margin: 0; font-size: 1.4rem; font-weight: 800; color: #0f172a;">${pageTitle}</h2>
              ${unreadCount > 0 ? `
                <span style="background: #ef4444; color: #ffffff; font-size: 0.72rem; font-weight: 800; padding: 3px 10px; border-radius: 9999px;">
                  ${unreadCount} Unread
                </span>
              ` : `
                <span style="background: #10b981; color: #ffffff; font-size: 0.72rem; font-weight: 700; padding: 3px 10px; border-radius: 9999px;">
                  All Caught Up
                </span>
              `}
            </div>
            <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.88rem;">
              Full stream of system notifications, approvals, deadlines, and operational alerts across your workspace.
            </p>
          </div>

          <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
            <button id="sys-mark-all-read-btn" class="fin-btn outline sm">
              Mark All as Read
            </button>
            <button id="sys-refresh-notifs-btn" class="fin-btn outline sm">
              Refresh
            </button>
          </div>
        </div>

        <div style="display: flex; align-items: flex-end; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.25rem; background: #f8fafc; padding: 0.9rem; border-radius: 10px; border: 1px solid #e2e8f0;">
          <div class="fin-filter-group" style="flex: 2; min-width: 240px;">
            <label style="display:block; font-size:0.72rem; color:#64748b; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Search</label>
            <div class="fin-search-wrap">
              <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
              <input type="text" id="sys-notif-search" class="fin-input" placeholder="Search notification message or project..." value="${searchQuery}">
            </div>
          </div>

          <div class="fin-filter-group" style="min-width: 150px;">
            <label style="display:block; font-size:0.72rem; color:#64748b; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Urgency</label>
            <select id="sys-notif-urgency" class="fin-input" style="padding: 0.45rem 0.65rem;">
              <option value="all" ${urgencyFilter === 'all' ? 'selected' : ''}>All Urgencies</option>
              <option value="urgent" ${urgencyFilter === 'urgent' ? 'selected' : ''}>Urgent</option>
              <option value="high" ${urgencyFilter === 'high' ? 'selected' : ''}>High</option>
              <option value="normal" ${urgencyFilter === 'normal' ? 'selected' : ''}>Normal</option>
            </select>
          </div>

          <div class="fin-filter-group" style="min-width: 150px;">
            <label style="display:block; font-size:0.72rem; color:#64748b; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Read Status</label>
            <select id="sys-notif-read" class="fin-input" style="padding: 0.45rem 0.65rem;">
              <option value="all" ${readFilter === 'all' ? 'selected' : ''}>All (${notifications.length})</option>
              <option value="unread" ${readFilter === 'unread' ? 'selected' : ''}>Unread (${unreadCount})</option>
              <option value="read" ${readFilter === 'read' ? 'selected' : ''}>Read (${notifications.length - unreadCount})</option>
            </select>
          </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 0.75rem;">
          ${filtered.length === 0 ? `
            <div style="text-align: center; padding: 3rem 1rem; color: #64748b; background: #f8fafc; border-radius: 10px; border: 1px dashed #cbd5e1;">
              <div style="font-size: 1rem; font-weight: 700; color: #334155;">No matching notifications</div>
              <div style="font-size: 0.85rem; margin-top: 4px;">You are caught up on system alerts and workflow updates.</div>
            </div>
          ` : filtered.map(n => {
            const isUnread = !n.is_read;
            const isUrgent = n.urgency === 'urgent' || n.urgency === 'high';
            const badgeClass = isUrgent ? 'danger' : (isUnread ? 'warning' : 'neutral');
            const badgeLabel = isUrgent ? 'Urgent' : (isUnread ? 'Unread' : 'Read');
            return `
              <div class="sys-notif-card" data-id="${n.id}" style="
                padding: 1rem 1.25rem;
                border-radius: 12px;
                border: 1px solid ${isUnread ? '#99f6e4' : '#e2e8f0'};
                background: ${isUnread ? '#f0fdfa' : '#ffffff'};
                display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem;
                cursor: ${isUnread ? 'pointer' : 'default'};
                transition: box-shadow 0.2s ease;
              ">
                <div style="flex: 1;">
                  <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                    <span class="fin-badge ${badgeClass}">${badgeLabel}</span>
                    ${n.category ? `<span class="fin-badge info">${n.category}</span>` : ''}
                    ${n.project?.title ? `<span style="font-size: 0.78rem; font-weight: 600; color: #00796B;">Project: ${n.project.title}</span>` : ''}
                  </div>
                  <div style="font-size: 0.94rem; font-weight: ${isUnread ? '700' : '500'}; color: #0f172a; line-height: 1.45;">
                    ${n.message || n.title || ''}
                  </div>
                  <div style="font-size: 0.76rem; color: #64748b; margin-top: 6px;">
                    ${formatDate(n.created_at)}
                  </div>
                </div>
                ${isUnread ? `
                  <button class="fin-btn outline sm sys-btn-mark-read" data-id="${n.id}" style="flex-shrink: 0;">
                    Mark Read
                  </button>
                ` : ''}
              </div>
            `;
          }).join('')}
        </div>
      </div>
    `;

    container.querySelector('#sys-mark-all-read-btn')?.addEventListener('click', markAllAsRead);
    container.querySelector('#sys-refresh-notifs-btn')?.addEventListener('click', loadNotifications);
    container.querySelector('#sys-notif-search')?.addEventListener('input', (e) => {
      searchQuery = e.target.value;
      render();
      const inp = container.querySelector('#sys-notif-search');
      if (inp) {
        inp.focus();
        inp.setSelectionRange(inp.value.length, inp.value.length);
      }
    });
    container.querySelector('#sys-notif-urgency')?.addEventListener('change', (e) => {
      urgencyFilter = e.target.value;
      render();
    });
    container.querySelector('#sys-notif-read')?.addEventListener('change', (e) => {
      readFilter = e.target.value;
      render();
    });
    container.querySelectorAll('.sys-btn-mark-read').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        markRead(btn.dataset.id);
      });
    });
    container.querySelectorAll('.sys-notif-card').forEach(card => {
      card.addEventListener('click', () => markRead(card.dataset.id));
    });
  }

  container.innerHTML = `<div style="padding: 3rem; text-align: center; color: #64748b;">Loading notifications...</div>`;
  await loadNotifications();
  return container;
}

export default SystemNotifications;
