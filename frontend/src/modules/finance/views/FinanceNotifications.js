import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import { API_BASE } from '@/core/config/api.js';

/**
 * Full-page Finance Notifications & Action Alerts view.
 * Combines live Billing/SSL/Domain deadline alerts with ERP notifications.
 */
export async function FinanceNotifications(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const token = localStorage.getItem('token');
  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };

  let items = [];
  let searchQuery = '';
  let categoryFilter = 'all';
  let statusFilter = 'all';

  async function loadData() {
    try {
      const [{ projects }, sslResponse, notifResp] = await Promise.all([
        financeService.getDashboardStats(),
        financeService._fetch('/finance/ssl-status').catch(() => ({ ssl_status: [] })),
        fetch(`${API_BASE}/notifications`, { headers }).then(r => r.ok ? r.json() : { data: [] }).catch(() => ({ data: [] })),
      ]);

      const sslStatusList = sslResponse?.ssl_status || [];
      const today = new Date();
      today.setHours(0, 0, 0, 0);

      const liveAlerts = [];
      sslStatusList.forEach(ssl => {
        if (!ssl.expiry_date) return;
        const expiryDate = new Date(ssl.expiry_date);
        expiryDate.setHours(0, 0, 0, 0);
        const daysLeft = Math.ceil((expiryDate - today) / (1000 * 60 * 60 * 24));
        if (daysLeft <= 30) {
          const dateStr = expiryDate.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
          liveAlerts.push({
            id: `ssl-${ssl.id || ssl.project_name}-${dateStr}`,
            isAlert: true,
            category: 'SSL',
            type: 'ssl',
            urgency: daysLeft <= 0 ? 'urgent' : 'high',
            daysLeft,
            projectName: ssl.project_name || 'Unknown Project',
            message: daysLeft < 0
              ? `SSL Certificate for ${ssl.domain_name} expired on ${dateStr} (${Math.abs(daysLeft)}d overdue)`
              : (daysLeft === 0 ? `SSL Certificate for ${ssl.domain_name} expires today` : `SSL Certificate for ${ssl.domain_name} expires on ${dateStr} (${daysLeft}d left)`),
            targetRoute: '/finance/operational-costs?type=ssl',
            is_read: false,
            created_at: ssl.expiry_date,
          });
        }
      });

      (projects || []).forEach(p => {
        const pf = p.project_finance;
        if (!pf) return;
        if (pf.hosting_charges && Array.isArray(pf.hosting_charges)) {
          pf.hosting_charges.forEach(hc => {
            if (hc.charge_type === 'domain' && hc.expiry_date) {
              const expiryDate = new Date(hc.expiry_date);
              expiryDate.setHours(0, 0, 0, 0);
              const daysLeft = Math.ceil((expiryDate - today) / (1000 * 60 * 60 * 24));
              if (daysLeft <= 30) {
                const dateStr = expiryDate.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
                liveAlerts.push({
                  id: `domain-${hc.id}`,
                  isAlert: true,
                  category: 'DOMAIN',
                  type: 'domain',
                  urgency: daysLeft <= 0 ? 'urgent' : 'high',
                  daysLeft,
                  projectName: p.title || p.name || 'Unknown Project',
                  message: daysLeft < 0
                    ? `Domain ${hc.domain_name || 'Registration'} expired on ${dateStr}`
                    : `Domain ${hc.domain_name || 'Registration'} expires on ${dateStr}`,
                  targetRoute: '/finance/operational-costs?type=domain',
                  is_read: false,
                  created_at: hc.expiry_date,
                });
              }
            }
          });
        }
        if (pf.invoices && Array.isArray(pf.invoices)) {
          pf.invoices.forEach(inv => {
            if (inv.status !== 'Paid' && (inv.pending_amount || 0) > 0 && inv.due_date) {
              const dueDate = new Date(inv.due_date);
              dueDate.setHours(0, 0, 0, 0);
              const daysLeft = Math.ceil((dueDate - today) / (1000 * 60 * 60 * 24));
              if (daysLeft <= 7) {
                const dateStr = dueDate.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
                liveAlerts.push({
                  id: `bill-${inv.id}`,
                  isAlert: true,
                  category: 'BILLING',
                  type: 'billing',
                  urgency: daysLeft <= 0 ? 'urgent' : 'high',
                  daysLeft,
                  projectName: p.title || p.name || 'Unknown Project',
                  message: daysLeft < 0
                    ? `Pending client bill of ${fmt(inv.pending_amount)} overdue by ${Math.abs(daysLeft)} days (Due ${dateStr})`
                    : `Pending client bill of ${fmt(inv.pending_amount)} due on ${dateStr}`,
                  targetRoute: '/finance/invoices?status=pending',
                  is_read: false,
                  created_at: inv.due_date,
                });
              }
            }
          });
        }
      });

      const dbNotifs = (Array.isArray(notifResp?.data) ? notifResp.data : []).map(n => ({
        id: n.id,
        isAlert: false,
        category: (n.category || n.type || 'SYSTEM').toUpperCase(),
        type: (n.type || 'general').toLowerCase(),
        urgency: n.urgency || 'normal',
        projectName: n.project?.title || 'Finance & ERP',
        message: n.message || '',
        targetRoute: null,
        is_read: Boolean(n.is_read),
        created_at: n.created_at,
      }));

      liveAlerts.sort((a, b) => a.daysLeft - b.daysLeft);
      items = [...liveAlerts, ...dbNotifs];
    } catch (e) {
      console.error('Error loading finance notifications:', e);
    }
    render();
  }

  function render() {
    const unreadCount = items.filter(i => !i.is_read).length;
    const filtered = items.filter(it => {
      const q = searchQuery.toLowerCase();
      const matchSearch = !q || (it.message || '').toLowerCase().includes(q) || (it.projectName || '').toLowerCase().includes(q);
      const matchCat = categoryFilter === 'all' || it.type === categoryFilter;
      const matchStatus = statusFilter === 'all' ||
        (statusFilter === 'unread' && !it.is_read) ||
        (statusFilter === 'alerts' && it.isAlert);
      return matchSearch && matchCat && matchStatus;
    });

    container.innerHTML = `
      <div class="fin-page-header">
        <div>
          <h1>Finance Action Items &amp; Notifications</h1>
          <p>Full view of overdue client invoices, SSL/domain renewals, and financial system alerts</p>
        </div>
        <div style="display:flex; gap:0.5rem;">
          <button class="fin-btn outline sm" id="fin-notifs-refresh">Refresh</button>
          <a href="/finance" class="fin-btn primary sm" data-link>&larr; Back to Overview</a>
        </div>
      </div>

      <div class="fin-filter-bar">
        <div class="fin-filter-group" style="flex: 2; min-width: 220px;">
          <label>Search</label>
          <div class="fin-search-wrap">
            <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="text" id="fin-notif-search" class="fin-input" placeholder="Search project, invoice, domain..." value="${searchQuery}">
          </div>
        </div>
        <div class="fin-filter-group" style="min-width: 160px;">
          <label>Category</label>
          <select id="fin-notif-cat" class="fin-input">
            <option value="all" ${categoryFilter === 'all' ? 'selected' : ''}>All Categories</option>
            <option value="billing" ${categoryFilter === 'billing' ? 'selected' : ''}>Billing / Invoices</option>
            <option value="ssl" ${categoryFilter === 'ssl' ? 'selected' : ''}>SSL Certificates</option>
            <option value="domain" ${categoryFilter === 'domain' ? 'selected' : ''}>Domain Renewals</option>
          </select>
        </div>
        <div class="fin-filter-group" style="min-width: 160px;">
          <label>Status</label>
          <select id="fin-notif-status" class="fin-input">
            <option value="all" ${statusFilter === 'all' ? 'selected' : ''}>All (${items.length})</option>
            <option value="alerts" ${statusFilter === 'alerts' ? 'selected' : ''}>Live Action Alerts</option>
            <option value="unread" ${statusFilter === 'unread' ? 'selected' : ''}>Unread (${unreadCount})</option>
          </select>
        </div>
      </div>

      <div class="fin-panel">
        <div class="fin-panel-header">
          <div class="fin-panel-title">All Financial Notifications (${filtered.length})</div>
        </div>
        <div style="display: flex; flex-direction: column; gap: 0.75rem;">
          ${filtered.length === 0 ? `
            <div style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
              No financial alerts or notifications match your current filters.
            </div>
          ` : filtered.map(it => {
            const isOverdue = typeof it.daysLeft === 'number' && it.daysLeft <= 0;
            const badge = it.isAlert
              ? `<span class="fin-badge ${isOverdue ? 'danger' : 'warning'}">${it.daysLeft < 0 ? `${Math.abs(it.daysLeft)}d Overdue` : (it.daysLeft === 0 ? 'Due Today' : `${it.daysLeft}d Remaining`)}</span>`
              : `<span class="fin-badge ${it.is_read ? 'neutral' : 'info'}">${it.is_read ? 'Read' : 'Unread'}</span>`;
            return `
              <div class="fin-notif-full-card" data-route="${it.targetRoute || ''}" data-id="${it.id}" data-alert="${it.isAlert ? '1' : '0'}" style="
                padding: 1rem 1.25rem;
                border-radius: 12px;
                border: 1px solid ${isOverdue ? '#fecaca' : 'var(--border-color)'};
                background: ${isOverdue ? '#fef2f2' : '#ffffff'};
                display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;
                cursor: ${it.targetRoute ? 'pointer' : 'default'};
              ">
                <div style="flex: 1; min-width: 240px;">
                  <div style="display:flex; align-items:center; gap:8px; margin-bottom:4px; flex-wrap:wrap;">
                    <span class="fin-cat-badge fin-cat-${it.type}">${it.category}</span>
                    ${badge}
                    <span style="font-size: 0.78rem; font-weight: 600; color: var(--primary);">Project: ${it.projectName}</span>
                  </div>
                  <div style="font-size: 0.94rem; font-weight: 600; color: var(--text-main);">${it.message}</div>
                </div>
                ${it.targetRoute ? `<button class="fin-btn outline sm">Open Module &rarr;</button>` : ''}
              </div>
            `;
          }).join('')}
        </div>
      </div>
    `;

    container.querySelectorAll('a[data-link]').forEach(a => {
      a.addEventListener('click', (e) => {
        e.preventDefault();
        router.push(a.getAttribute('href'));
      });
    });
    container.querySelector('#fin-notifs-refresh')?.addEventListener('click', loadData);
    container.querySelector('#fin-notif-search')?.addEventListener('input', (e) => {
      searchQuery = e.target.value;
      render();
      const inp = container.querySelector('#fin-notif-search');
      if (inp) {
        inp.focus();
        inp.setSelectionRange(inp.value.length, inp.value.length);
      }
    });
    container.querySelector('#fin-notif-cat')?.addEventListener('change', (e) => {
      categoryFilter = e.target.value;
      render();
    });
    container.querySelector('#fin-notif-status')?.addEventListener('change', (e) => {
      statusFilter = e.target.value;
      render();
    });
    container.querySelectorAll('.fin-notif-full-card').forEach(card => {
      card.addEventListener('click', () => {
        const target = card.dataset.route;
        if (target) router.push(target);
      });
    });
  }

  container.innerHTML = `<div style="display:flex; justify-content:center; align-items:center; height:260px; color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Loading financial notifications...</div>`;
  await loadData();
  return container;
}

export default FinanceNotifications;
