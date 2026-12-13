import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import '../finance.css';

function loadChartJs() {
  return new Promise((resolve) => {
    if (window.Chart) return resolve(window.Chart);
    const s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
    s.onload = () => resolve(window.Chart);
    document.head.appendChild(s);
  });
}

export async function FinanceDashboard(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module';

  // Highlight active sidebar link
  setTimeout(updateFinanceSidebar, 0);

  // Fetch from our centralized mock service
  const summary = await financeService.getDashboardSummary();
  const projects = await financeService.getProjectFinances();
  const invoices = await financeService.getInvoices();

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const fmtDate = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt.getTime()) ? d : dt.toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' });
  };

  // ── DYNAMIC ALERT CALCULATION LOGIC ─────────────────────────────
  const alerts = [];
  const today = new Date();
  today.setHours(0, 0, 0, 0);

  // a & b) SSL Expiries and Domain Expiries (hosting_charges)
  (projects || []).forEach(p => {
    const pf = p.project_finance;
    if (!pf || !pf.hosting_charges) return;
    const projName = p.title || p.name || 'Unknown Project';

    pf.hosting_charges.forEach(hc => {
      if (!hc.expiry_date || !hc.charge_type) return;
      const type = hc.charge_type.toLowerCase();
      if (type !== 'ssl' && type !== 'domain') return;

      const targetDate = new Date(hc.expiry_date);
      targetDate.setHours(0, 0, 0, 0);
      const daysLeft = Math.ceil((targetDate - today) / (1000 * 60 * 60 * 24));

      // Trigger if daysLeft <= 15 or overdue
      if (daysLeft <= 15) {
        const isOverdue = daysLeft < 0;
        const absDays = Math.abs(daysLeft);
        const dateStr = fmtDate(hc.expiry_date);

        if (type === 'ssl') {
          const message = isOverdue
            ? `SSL Certificate for project ${projName} expired ${absDays} ${absDays === 1 ? 'day' : 'days'}`
            : `SSL Certificate for project ${projName} is expiring in ${daysLeft} ${daysLeft === 1 ? 'day' : 'days'}`;

          alerts.push({
            id: `ssl-${hc.id}`,
            category: 'SSL',
            type: 'ssl',
            projectId: p.id,
            projectName: projName,
            daysLeft,
            isOverdue,
            message,
            dateStr
          });
        } else if (type === 'domain') {
          const message = isOverdue
            ? `Domain Registration for project ${projName} expired ${absDays} ${absDays === 1 ? 'day' : 'days'}`
            : `Domain Registration for project ${projName} is expiring in ${daysLeft} ${daysLeft === 1 ? 'day' : 'days'}`;

          alerts.push({
            id: `domain-${hc.id}`,
            category: 'DOMAIN',
            type: 'domain',
            projectId: p.id,
            projectName: projName,
            daysLeft,
            isOverdue,
            message,
            dateStr
          });
        }
      }
    });
  });

  // c) Incomplete Billing Alerts (invoices + client_payments)
  const invoiceList = (invoices && invoices.length > 0)
    ? invoices
    : (projects || []).flatMap(p => p.project_finance?.invoices || []);

  const processedInvIds = new Set();

  (invoiceList || []).forEach(inv => {
    if (!inv || !inv.id || processedInvIds.has(inv.id)) return;
    processedInvIds.add(inv.id);

    const amountBeforeGst = Number(inv.amount_before_gst || 0);
    const gstPct = Number(inv.gst_percentage || 0);
    const totalBilled = inv.grand_total !== undefined
      ? Number(inv.grand_total)
      : amountBeforeGst * (1 + gstPct / 100);

    const clientPayments = inv.client_payments || inv.clientPayments || [];
    const totalPaid = inv.total_paid !== undefined
      ? Number(inv.total_paid)
      : clientPayments.reduce((sum, cp) => sum + Number(cp.amount || 0), 0);

    const balanceDue = totalBilled - totalPaid;

    // EXCLUDE fully paid invoices where Balance Due <= 0
    if (Math.round(balanceDue) <= 0) return;

    if (!inv.due_date) return;

    const targetDate = new Date(inv.due_date);
    targetDate.setHours(0, 0, 0, 0);
    const daysLeft = Math.ceil((targetDate - today) / (1000 * 60 * 60 * 24));

    // Trigger if daysLeft <= 7 or overdue
    if (daysLeft <= 7) {
      const isOverdue = daysLeft < 0;
      const absDays = Math.abs(daysLeft);
      const dateStr = fmtDate(inv.due_date);
      const formattedBalance = Number(balanceDue.toFixed(2)).toLocaleString('en-IN');

      let projName = 'Unknown Project';
      let metaPrefix = 'Project:';
      if (inv.project_finance?.project?.title) {
        projName = inv.project_finance.project.title;
      } else if (inv.project_finance?.project?.name) {
        projName = inv.project_finance.project.name;
      } else if (inv.billing_type === 'external_design' || inv.design_ticket_id || inv.external_client_name) {
        metaPrefix = 'External Design:';
        const ticketPart = inv.design_ticket?.ticket_number || (inv.design_ticket_id ? `Ticket #${inv.design_ticket_id}` : '');
        const clientPart = inv.external_client_name || '';
        projName = [ticketPart, clientPart].filter(Boolean).join(' — ') || 'External Client';
      } else {
        const matchProj = (projects || []).find(p => p.project_finance?.id === inv.project_finance_id || p.id === inv.project_id);
        if (matchProj) projName = matchProj.title || matchProj.name;
      }

      const message = isOverdue
        ? `Incomplete bill of \u20B9${formattedBalance} Overdue by ${absDays} ${absDays === 1 ? 'day' : 'days'}`
        : `Incomplete bill of \u20B9${formattedBalance} due in ${daysLeft} ${daysLeft === 1 ? 'day' : 'days'}`;

      alerts.push({
        id: `invoice-${inv.id}`,
        category: 'BILLING',
        type: 'billing',
        projectId: inv.project_finance?.project_id || inv.project_id || null,
        metaPrefix,
        projectName: projName,
        daysLeft,
        isOverdue,
        message,
        balanceDue,
        dateStr
      });
    }
  });

  // Sort alerts by urgency: lowest daysLeft first (most urgent / overdue items first)
  alerts.sort((a, b) => a.daysLeft - b.daysLeft);

  // Build Native Notification Drawer HTML
  let drawerHtml = `
    <!-- Floating Bell -->
    <button class="fin-bell-trigger ${alerts.length > 0 ? 'fin-bell-shake' : ''}" id="fin-bell-btn" title="View Action Items">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
      </svg>
      ${alerts.length > 0 ? `<span class="fin-bell-badge">${alerts.length}</span>` : ''}
    </button>

    <!-- Drawer Backdrop -->
    <div class="fin-drawer-backdrop" id="fin-drawer-backdrop"></div>

    <!-- Notification Drawer -->
    <div class="fin-notification-drawer" id="fin-notification-drawer">
      <div class="fin-drawer-header">
        <div class="fin-drawer-title-wrap">
          <span class="fin-drawer-title">Action Items</span>
          ${alerts.length > 0 ? `<span class="fin-drawer-count">${alerts.length}</span>` : ''}
        </div>
        <div style="display: flex; align-items: center; gap: 8px;">
          <a href="/finance/notifications" class="fin-btn outline sm" id="fin-drawer-view-all" data-link style="font-size: 0.75rem; padding: 4px 10px; font-weight: 700; text-decoration: none; border-radius: 6px;">
            View All ↗
          </a>
          <button class="fin-drawer-close" id="fin-drawer-close" title="Close">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <line x1="18" y1="6" x2="6" y2="18"></line>
              <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
          </button>
        </div>
      </div>
      <div class="fin-drawer-body">
        ${alerts.length > 0
      ? alerts.map(a => `
            <div class="fin-action-card ${a.daysLeft <= 0 ? 'card-overdue' : 'card-upcoming'}" data-category="${a.category}" data-type="${a.type}" role="button" tabindex="0">
              <div class="fin-card-header-row">
                <span class="fin-cat-badge fin-cat-${a.type}">${a.category}</span>
                <span class="fin-countdown-tag ${a.daysLeft <= 0 ? 'tag-red' : 'tag-amber'}">
                  ${a.daysLeft < 0 ? `${Math.abs(a.daysLeft)}d Overdue` : (a.daysLeft === 0 ? 'Due Today' : `${a.daysLeft}d Remaining`)}
                </span>
              </div>
              <div class="fin-card-msg">${a.message}</div>
              <div class="fin-card-meta">
                <span class="fin-project-name">${a.metaPrefix || 'Project:'} ${a.projectName}</span>
              </div>
            </div>
          `).join('')
      : `<div style="text-align:center; padding: 2rem; color: var(--text-muted); font-size: 0.9rem;">No pending action items.</div>`
    }
      </div>
    </div>
  `;

  const recvPct = summary.totalBilling > 0
    ? Math.round((summary.totalCollected / summary.totalBilling) * 100)
    : 0;

  const overallProfit = (summary.totalCollected || 0) - (summary.totalExpenses || 0);

  // Build project rows (Top 5 for dashboard)
  const displayProjects = (projects || []).slice(0, 5);
  const projectRows = displayProjects.map(p => {
    const pf = p.project_finance || {};
    const totalBilling = pf.total_invoiced || 0;
    const collected = pf.total_collected || 0;
    const estCost = p.budget || pf.total_development_amount || 0;
    const pct = estCost > 0 ? Math.min(100, Math.round((collected / estCost) * 100)) : 0;

    return `
      <tr>
        <td>
          <div style="font-weight:600">${p.title || p.name}</div>
          <div style="font-size:0.78rem;color:var(--text-muted);margin-top:2px">PROJ-${p.id}</div>
        </td>
        <td><span class="fin-badge ${p.status === 'completed' || p.status === 'closed' ? 'success' : 'info'}">${p.status || 'Active'}</span></td>
        <td>${fmt(p.budget || 0)}</td>
        <td style="font-weight:700">${fmt(totalBilling)}</td>
        <td>
          <div style="font-size:0.78rem;color:var(--text-muted);margin-bottom:3px">${pct}% collected</div>
          <div class="fin-progress-bg" style="width:120px">
            <div class="fin-progress-fill" style="width:${pct}%"></div>
          </div>
        </td>
        <td>
          <button class="fin-btn outline sm view-proj-btn" data-id="${p.id}">View Details</button>
        </td>
      </tr>`;
  }).join('');

  container.innerHTML = `
    <!-- Native Notification Drawer & Bell -->
    ${drawerHtml}
    
    <div class="animate-fade-in">
      <div class="fin-page-header">
        <div>
          <h1>Finance Overview</h1>

          <p>Enterprise Financial Overview & Project Billings</p>
        </div>
        <div style="display:flex;gap:0.75rem;flex-wrap:wrap">
          <a href="/finance/invoices" class="fin-btn outline" data-link>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
            Client Invoices
          </a>
          <a href="/finance/reports" class="fin-btn primary" data-link>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
            Financial Reports
          </a>
        </div>
      </div>

    <!-- KPI Strip -->
    <div class="fin-kpi-strip">
      <div class="fin-kpi-card blue fin-clickable-card" data-route="/finance/invoices" style="cursor:pointer;" title="Click to view billed invoices">
        <div class="kpi-label">Project Billing</div>
        <div class="kpi-value">${fmt(summary.totalBilling)}</div>
        <div class="kpi-sub">Total revenue billed across projects</div>
      </div>
      <div class="fin-kpi-card ${overallProfit >= 0 ? 'dark-green' : 'danger'} fin-clickable-card" data-route="/finance/transactions" style="cursor:pointer;" title="Click to inspect income & expense ledger">
        <div class="kpi-label">Overall Profit</div>
        <div class="kpi-value">${fmt(overallProfit)}</div>
        <div class="kpi-sub">Collected - Total Expenses</div>
      </div>
      <div class="fin-kpi-card warning fin-clickable-card" data-route="/finance/invoices?status=pending" style="cursor:pointer;" title="Click to filter pending client invoices">
        <div class="kpi-label">Pending from Client</div>
        <div class="kpi-value">${fmt(summary.pendingFromClient || 0)}</div>
        <div class="kpi-sub">Total Billing - Collected</div>
      </div>
      <div class="fin-kpi-card danger fin-clickable-card" data-route="/finance/transactions?ie=Expense" style="cursor:pointer;" title="Click to filter expense transactions">
        <div class="kpi-label">Total Expenses</div>
        <div class="kpi-value">${fmt(summary.totalExpenses)}</div>
        <div class="kpi-sub">Actual expenses recorded</div>
      </div>
    </div>

    <!-- Charts Row -->
    <div class="fin-grid-1-2">
      <!-- Donut: Cost Distribution -->
      <div class="fin-panel" style="margin-bottom:0">
        <div class="fin-panel-header">
          <div>
            <div class="fin-panel-title">Expense Breakdown</div>
            <div class="fin-panel-subtitle">Distribution of project costs</div>
          </div>
        </div>
        <div class="fin-chart-wrap" style="max-width:100%; height:240px; margin:0 auto; position:relative;">
          <canvas id="donut-chart"></canvas>
        </div>
        <div class="fin-legend" style="margin-top:1.25rem">
          <div class="fin-legend-item fin-clickable-legend" data-route="/finance/student-payroll" style="cursor:pointer;" title="Click to filter Student Payroll">
            <span class="fin-legend-dot" style="background:#004D40"></span>
            <span class="leg-label">Student Payroll</span>
            <span class="leg-pct">${fmt(summary.totalPayroll)}</span>
          </div>
          <div class="fin-legend-item fin-clickable-legend" data-route="/finance/faculty-costs" style="cursor:pointer;" title="Click to filter Faculty Honorarium">
            <span class="fin-legend-dot" style="background:#26A69A"></span>
            <span class="leg-label">Faculty Honorarium</span>
            <span class="leg-pct">${fmt(summary.totalFaculty)}</span>
          </div>
          <div class="fin-legend-item fin-clickable-legend" data-route="/finance/design-payroll" style="cursor:pointer;" title="Click to open Design Payroll">
            <span class="fin-legend-dot" style="background:#6366f1"></span>
            <span class="leg-label">Design Payroll</span>
            <span class="leg-pct">${fmt(summary.totalDesignPayroll || 0)}</span>
          </div>
          <div class="fin-legend-item fin-clickable-legend" data-route="/finance/operational-costs?type=hosting" style="cursor:pointer;" title="Click to filter Hosting & Operational Costs">
            <span class="fin-legend-dot" style="background:#80CBC4"></span>
            <span class="leg-label">Hosting &amp; Other Costs</span>
            <span class="leg-pct">${fmt(summary.totalOtherExpenses)}</span>
          </div>
          <div class="fin-legend-item fin-clickable-legend" data-route="/finance/operational-costs?type=maintenance" style="cursor:pointer;" title="Click to filter Maintenance & Support Costs">
            <span class="fin-legend-dot" style="background:#f59e0b"></span>
            <span class="leg-label">Maintenance &amp; Support</span>
            <span class="leg-pct">${fmt(summary.totalMaintenance || 0)}</span>
          </div>
        </div>
      </div>

      <!-- Bar: Collection Status by Project -->
      <div class="fin-panel" style="margin-bottom:0; align-self:start;">
        <div class="fin-panel-header">
          <div>
            <div class="fin-panel-title">Financial Summary &mdash; Active Projects</div>
            <div class="fin-panel-subtitle">Received vs Outstanding vs Unbilled</div>
          </div>
        </div>
        <div class="fin-chart-wrap" style="height:250px;">
          <canvas id="bar-chart"></canvas>
        </div>
      </div>
    </div>

    <!-- Projects Table Summary -->
    <div class="fin-panel">
      <div class="fin-panel-header">
        <div>
          <div class="fin-panel-title">Project Finance Overview</div>
          <div class="fin-panel-subtitle">Top active projects snapshot</div>
        </div>
        ${(projects || []).length > 5 ? `<a href="/finance/projects" class="fin-btn ghost sm" data-link>View All Projects &rarr;</a>` : ''}
      </div>
      <div class="fin-table-wrap">
        <table class="fin-table">
          <thead>
            <tr>
              <th>Project</th>
              <th>Status</th>
      <th>Est. Cost</th>
              <th>Total Billing</th>
              <th>Collection</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            ${projectRows}
          </tbody>
        </table>
      </div>
    </div>
    </div>
  `;

  // â”€â”€ Event Listeners â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  container.querySelectorAll('a[data-link]').forEach(a => {
    a.addEventListener('click', e => { e.preventDefault(); router.push(a.getAttribute('href')); });
  });

  container.querySelectorAll('.view-proj-btn').forEach(btn => {
    btn.addEventListener('click', () => router.push(`/finance/projects/${btn.dataset.id}`));
  });

  container.querySelectorAll('.fin-clickable-card, .fin-clickable-legend').forEach(el => {
    el.addEventListener('click', () => {
      const target = el.dataset.route;
      if (target) router.push(target);
    });
  });

  // ── Action Items Drawer Interactive Controls ──────────────
  const bellBtn = container.querySelector('#fin-bell-btn');
  const drawer = container.querySelector('#fin-notification-drawer');
  const backdrop = container.querySelector('#fin-drawer-backdrop');
  const closeBtn = container.querySelector('#fin-drawer-close');

  const openDrawer = () => {
    if (drawer) drawer.classList.add('open');
    if (backdrop) backdrop.classList.add('open');
    if (bellBtn) bellBtn.classList.add('drawer-open');
  };

  const closeDrawer = () => {
    if (drawer) drawer.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    if (bellBtn) bellBtn.classList.remove('drawer-open');
  };

  if (bellBtn) bellBtn.addEventListener('click', openDrawer);
  if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
  if (backdrop) backdrop.addEventListener('click', closeDrawer);

  // ── Action Cards Conditional Navigation ───────────────────────
  container.querySelectorAll('.fin-action-card').forEach(card => {
    const handleCardClick = () => {
      const category = (card.dataset.category || '').toUpperCase();
      const type = (card.dataset.type || '').toLowerCase();

      let targetUrl = null;
      if (category === 'BILLING' || type === 'billing' || category.includes('BILL')) {
        targetUrl = '/finance/invoices';
      } else if (
        category === 'SSL' ||
        category === 'DOMAIN' ||
        type === 'ssl' ||
        type === 'domain' ||
        category.includes('INFRA') ||
        type.includes('infra')
      ) {
        targetUrl = '/finance/operational-costs';
      }

      if (targetUrl) {
        closeDrawer();
        if (router && typeof router.push === 'function') {
          router.push(targetUrl);
        } else {
          window.location.href = targetUrl;
        }
      }
    };

    card.addEventListener('click', handleCardClick);
    card.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        handleCardClick();
      }
    });
  });

  // â”€â”€ Charts â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  const Chart = await loadChartJs();

  const COLORS = {
    primary:  '#009688',   /* teal-500 — Received / Student Payroll */
    teal:     '#26A69A',   /* teal-400 — Faculty Honorarium         */
    indigo:   '#6366f1',   /* indigo   — Hosting & Other            */
    warning:  '#f59e0b',   /* amber    — Maintenance / Outstanding   */
    danger:   '#ef4444',   /* red      — Unbilled                   */
    grid:     '#B2DFDB',   /* teal-100 — grid lines                  */
    text:     '#5E7B76',   /* muted teal text                        */
  };

  const tooltipDefaults = {
    backgroundColor: '#004D40',
    titleColor: '#E0F2F1',
    bodyColor: '#80CBC4',
    padding: 12,
    cornerRadius: 8,
    displayColors: true,
  };

  // Donut chart (Expenses)
  const donutRoutes = [
    '/finance/student-payroll',
    '/finance/faculty-costs',
    '/finance/design-payroll',
    '/finance/operational-costs?type=hosting',
    '/finance/operational-costs?type=maintenance',
  ];

  new Chart(container.querySelector('#donut-chart'), {
    type: 'doughnut',
    data: {
      labels: ['Student Payroll', 'Faculty/Resource', 'Design Payroll', 'Hosting & Other', 'Maintenance & Support'],
      datasets: [{
        data: [summary.totalPayroll, summary.totalFaculty, summary.totalDesignPayroll || 0, summary.totalOtherExpenses, summary.totalMaintenance || 0],
        backgroundColor: ['#004D40', '#26A69A', '#6366f1', '#80CBC4', '#f59e0b'],
        borderWidth: 2,
        borderColor: '#ffffff',
        hoverOffset: 8,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      radius: '90%',
      cutout: '66%',
      layout: {
        padding: { top: 10, bottom: 10, left: 42, right: 42 },
      },
      onClick: (event, elements, chart) => {
        let activeEls = elements;
        if ((!activeEls || activeEls.length === 0) && chart && event?.native) {
          activeEls = chart.getElementsAtEventForMode(event.native, 'nearest', { intersect: true }, false);
        }
        if (activeEls && activeEls.length > 0) {
          const targetRoute = donutRoutes[activeEls[0].index];
          if (targetRoute) router.push(targetRoute);
        }
      },
      onHover: (event, elements, chart) => {
        const canvas = chart?.canvas || event?.native?.target;
        if (canvas) {
          canvas.style.cursor = (elements && elements.length > 0) ? 'pointer' : 'default';
        }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          ...tooltipDefaults,
          callbacks: {
            label: ctx => {
              const v = ctx.raw;
              const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
              const pct = total > 0 ? ((v / total) * 100).toFixed(1) : 0;
              return `  \u20B9${Number(v).toLocaleString('en-IN')} (${pct}%)`;
            },
          },
        },
      },
      animation: { animateRotate: true, duration: 800 },
    },
  });

  // Bar chart (Financial Summary — Active Projects)
  let activeProjects = (projects || []).filter(p => {
    const s = (p.status || '').toLowerCase();
    return s !== 'closed' && s !== 'completed' && s !== 'archived';
  });

  // Sort by financial activity descending
  activeProjects.sort((a, b) => {
    const actA = (a.budget || 0) + (a.project_finance?.total_invoiced || 0);
    const actB = (b.budget || 0) + (b.project_finance?.total_invoiced || 0);
    return actB - actA;
  });

  // Top 10 active projects
  activeProjects = activeProjects.slice(0, 10);

  const formatProjectBarLabel = (title) => {
    const clean = String(title || 'Project').trim();
    const wrapText = (text, maxLen = 18, maxLines = 3) => {
      const words = text.split(/\s+/).filter(Boolean);
      const lines = [];
      let current = '';
      for (const w of words) {
        if (!current) {
          current = w;
        } else if ((current + ' ' + w).length <= maxLen) {
          current += ' ' + w;
        } else {
          lines.push(current);
          current = w;
          if (lines.length === maxLines - 1) break;
        }
      }
      const consumedWords = lines.join(' ').split(/\s+/).filter(Boolean).length;
      const restWords = words.slice(consumedWords);
      if (restWords.length > 0) {
        let tail = restWords.join(' ');
        if (tail.length > maxLen + 2) tail = tail.slice(0, maxLen) + '\u2026';
        lines.push(tail);
      }
      return lines;
    };

    const sepMatch = clean.match(/^(.+?)\s*(?:-|–|—|:)\s*(.+)$/);
    if (sepMatch) {
      const mainLines = wrapText(sepMatch[1].trim(), 18, 1);
      const subLines = wrapText(sepMatch[2].trim(), 18, 2);
      return [...mainLines, ...subLines].slice(0, 3);
    }

    return wrapText(clean, 18, 3);
  };

  if (activeProjects.length === 0) {
    const chartWrap = container.querySelector('#bar-chart').parentElement;
    chartWrap.innerHTML = `
      <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; height:100%; color:var(--text-muted); text-align:center;">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom:1rem; opacity:0.5;">
          <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
          <line x1="3" y1="9" x2="21" y2="9"></line>
          <line x1="9" y1="21" x2="9" y2="9"></line>
        </svg>
        <div style="font-weight:600; font-size:1rem; color:var(--text-dark);">No active projects</div>
        <div style="font-size:0.85rem; max-width:250px; margin-top:0.25rem;">There are currently no ongoing projects to display.</div>
      </div>
    `;
  } else {
    const projFullTitles = activeProjects.map(p => p.title || p.name || 'Project');
    const projWrappedLabels = activeProjects.map(p => formatProjectBarLabel(p.title || p.name || 'Project'));

    const projReceived = activeProjects.map(p => {
      const pf = p.project_finance || {};
      return pf.total_collected || 0;
    });

    const projOutstanding = activeProjects.map(p => {
      const pf = p.project_finance || {};
      const invoiced = pf.total_invoiced || 0;
      const collected = pf.total_collected || 0;
      return Math.max(0, invoiced - collected);
    });

    const projUnbilled = activeProjects.map(p => {
      const pf = p.project_finance || {};
      const budget = p.budget || pf.total_development_amount || 0;
      const invoiced = pf.total_invoiced || 0;
      return Math.max(0, budget - invoiced);
    });

    const maxXLines = Math.max(1, ...projWrappedLabels.map(l => l.length));
    const barCanvas = container.querySelector('#bar-chart');
    if (barCanvas?.parentElement) {
      barCanvas.parentElement.style.height = `${205 + maxXLines * 16}px`;
    }

    const multiLineXLabelsPlugin = {
      id: 'multiLineXLabels',
      afterDraw(chart) {
        const xAxis = chart.scales?.x;
        if (!xAxis) return;
        const { ctx } = chart;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        ctx.font = '500 12px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
        ctx.fillStyle = COLORS.text;
        const startY = xAxis.top + 6;
        projWrappedLabels.forEach((lines, idx) => {
          const x = xAxis.getPixelForTick(idx);
          lines.forEach((lineText, lineIdx) => {
            ctx.fillText(lineText, x, startY + lineIdx * 15);
          });
        });
        ctx.restore();
      }
    };

    new Chart(barCanvas, {
      type: 'bar',
      data: {
        labels: projFullTitles,
        datasets: [
          { label: 'Received', data: projReceived, backgroundColor: COLORS.primary, borderRadius: 4, borderSkipped: false },
          { label: 'Outstanding', data: projOutstanding, backgroundColor: COLORS.warning, borderRadius: 4, borderSkipped: false },
          { label: 'Unbilled', data: projUnbilled, backgroundColor: COLORS.danger, borderRadius: 4, borderSkipped: false },
        ],
      },
      plugins: [multiLineXLabelsPlugin],
      options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: {
          padding: { bottom: Math.max(4, (maxXLines - 1) * 15 + 4), left: 6, right: 6 },
        },
        onClick: (event, elements, chart) => {
          let activeEls = elements;
          if ((!activeEls || activeEls.length === 0) && chart && event?.native) {
            activeEls = chart.getElementsAtEventForMode(event.native, 'nearest', { intersect: true }, false);
          }
          if (activeEls && activeEls.length > 0) {
            const index = activeEls[0].index;
            const targetProj = activeProjects[index];
            if (targetProj && targetProj.id) {
              if (router && typeof router.push === 'function') {
                router.push(`/finance/projects/${targetProj.id}`);
              } else {
                window.location.href = `/finance/projects/${targetProj.id}`;
              }
            }
          }
        },
        onHover: (event, elements, chart) => {
          const canvas = chart?.canvas || event?.native?.target;
          if (canvas) {
            canvas.style.cursor = (elements && elements.length > 0) ? 'pointer' : 'default';
          }
        },
        plugins: {
          legend: { position: 'top', labels: { color: COLORS.text, font: { family: 'Plus Jakarta Sans', size: 12 } } },
          tooltip: {
            ...tooltipDefaults,
            callbacks: {
              title: items => {
                const idx = items[0]?.dataIndex;
                return idx !== undefined ? projFullTitles[idx] : items[0]?.label;
              },
              label: ctx => `  ${ctx.dataset.label}: \u20B9${Number(ctx.raw).toLocaleString('en-IN')}`
            },
          },
        },
        scales: {
          x: {
            stacked: true,
            grid: { display: false },
            ticks: {
              autoSkip: false,
              maxRotation: 0,
              minRotation: 0,
              align: 'center',
              padding: 6,
              color: 'transparent',
              font: { family: 'Plus Jakarta Sans, system-ui, -apple-system, sans-serif', size: 12, weight: '500', lineHeight: 1.25 },
              callback: (_, index) => projWrappedLabels[index] || '',
            },
          },
          y: {
            stacked: true,
            grid: { color: COLORS.grid },
            ticks: {
              color: COLORS.text,
              font: { family: 'Plus Jakarta Sans, system-ui, -apple-system, sans-serif', size: 12, weight: '500' },
              callback: v => '\u20B9' + (v / 1000) + 'K'
            },
          },
        },
        animation: { duration: 900 },
      }
    });
  }

  return container;
}

export default FinanceDashboard;
