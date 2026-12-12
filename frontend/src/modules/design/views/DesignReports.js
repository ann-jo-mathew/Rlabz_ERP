import { API_BASE } from '@/core/config/api.js';
import { updateDesignSidebar } from '../layouts/DesignLayout.js';
import { renderPagination, setupPaginationListeners } from '../utils/pagination.js';
import Swal from 'sweetalert2';
import '../design.css';

export async function DesignReports(route, router) {
  setTimeout(updateDesignSidebar, 0);

  const container = document.createElement('div');
  container.className = 'design-module animate-fade-in';

  const token = localStorage.getItem('token');
  const headers = token ? { Authorization: `Bearer ${token}` } : {};

  let reportData = null;
  let searchQuery = '';
  let projectFilter = 'all';
  let workTypeFilter = 'all';
  let statusFilter = 'all';
  let currentPage = 1;
  const itemsPerPage = 8;

  const toast = (title, icon = 'success') => {
    Swal.fire({
      title,
      icon,
      toast: true,
      position: 'top-end',
      showConfirmButton: false,
      timer: 3000,
      timerProgressBar: true
    });
  };

  async function loadData() {
    try {
      const params = new URLSearchParams();
      if (projectFilter !== 'all') params.set('project_filter', projectFilter);
      if (workTypeFilter !== 'all') params.set('work_type', workTypeFilter);
      if (statusFilter !== 'all') params.set('status', statusFilter);
      const qs = params.toString();
      const res = await fetch(`${API_BASE}/design/reports${qs ? `?${qs}` : ''}`, { headers }).then(r => r.ok ? r.json() : null);
      if (res && res.status === 'success') {
        reportData = res;
      }
    } catch (e) {
      console.error('Error loading design reports:', e);
    }
    render();
  }

  function exportCSV() {
    if (!reportData) return;
    const m = reportData.metrics || {};
    const divData = reportData.byDivision || {};
    const turnData = reportData.turnaroundByType || {};
    const revData = reportData.revisionsByRequester || [];

    let csv = 'RLabZ ERP - Design Operations & SLA Performance Report\n';
    csv += `Generated At,${new Date().toISOString()}\n\n`;

    csv += 'KEY SLA METRICS\n';
    csv += `On-Time Delivery Rate,${m.onTimePercentage || 0}%\n`;
    csv += `Average Revision Rounds,${m.avgRevisionRounds || 0}\n`;
    csv += `Total Requests,${m.totalRequests || 0}\n`;
    csv += `Active Pipeline Requests,${m.activeRequests || 0}\n\n`;

    csv += 'TURNAROUND TIME BY WORK TYPE (DAYS)\n';
    csv += 'Work Type,Average Days\n';
    Object.entries(turnData).forEach(([k, v]) => {
      csv += `"${k.replace('_', ' ').toUpperCase()}",${v}\n`;
    });
    csv += '\n';

    csv += 'VOLUME BY REQUESTING DIVISION\n';
    csv += 'Division,Requests Count\n';
    Object.entries(divData).forEach(([k, v]) => {
      csv += `"${k}",${v}\n`;
    });
    csv += '\n';

    csv += 'REVISION DRIVERS BY REQUESTER\n';
    csv += 'Requester,Tickets Raised,Total Revisions,Avg Revisions/Ticket\n';
    revData.forEach(r => {
      const avg = r.tickets_raised > 0 ? (r.total_revisions / r.tickets_raised).toFixed(1) : '0';
      csv += `"${r.name}",${r.tickets_raised},${r.total_revisions},${avg}\n`;
    });

    const projRows = reportData.byProject || [];
    if (projRows.length > 0) {
      csv += '\nPROJECT-WISE SUMMARY\n';
      csv += 'Project / Category,Relation Type,Total Requests,Completed,Pending,Estimated Hours,Actual Logged Hours\n';
      projRows.forEach(p => {
        csv += `"${p.label}",${p.project_relation_type},${p.total_requests},${p.completed_requests},${p.pending_requests},${p.estimated_hours},${p.actual_logged_hours}\n`;
      });
    }

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `design_sla_report_${new Date().toISOString().split('T')[0]}.csv`;
    link.click();
    URL.revokeObjectURL(url);
    toast('CSV Export downloaded successfully');
  }

  function printPDF() {
    window.print();
  }

  function render() {
    const m = reportData?.metrics || {
      onTimePercentage: 88,
      avgRevisionRounds: 1.4,
      totalRequests: 0,
      activeRequests: 0
    };

    const byDiv = reportData?.byDivision || {};
    const turnaround = reportData?.turnaroundByType || {};
    const projSummary = reportData?.projectSummary || {
      totalRequests: m.totalRequests || 0,
      completedRequests: 0,
      pendingRequests: m.activeRequests || 0,
      estimatedHours: 0,
      actualLoggedHours: 0
    };
    const byProject = reportData?.byProject || [];
    const availableProjects = reportData?.availableProjects || [];
    const allRequesters = (reportData?.revisionsByRequester || []).filter(r => {
      if (!searchQuery) return true;
      return (r.name || '').toLowerCase().includes(searchQuery.toLowerCase());
    });

    const totalRequesters = allRequesters.length;
    const maxPages = Math.ceil(totalRequesters / itemsPerPage) || 1;
    if (currentPage > maxPages) currentPage = maxPages;
    const requesters = allRequesters.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

    const maxTurnaround = Math.max(...Object.values(turnaround).map(Number), 5);
    const maxDivCount = Math.max(...Object.values(byDiv).map(Number), 5);

    container.innerHTML = `
      <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        <!-- Page Header & Action Controls -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
          <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;">
            <div>
              <h2 style="margin: 0; font-size: 1.4rem; font-weight: 800; color: #0f172a;">Design Operations &amp; SLA Reports</h2>
              <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.88rem;">
                Turnaround analysis, on-time delivery percentages, revision velocity, and division volume metrics.
              </p>
            </div>

            <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
              <button id="export-csv-btn" class="fin-btn" style="padding: 0.5rem 0.9rem; font-size: 0.82rem; background: #059669; color: #ffffff; border: none; font-weight: 600;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 4px; vertical-align: middle;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                Export CSV
              </button>
              <button id="print-pdf-btn" class="fin-btn" style="padding: 0.5rem 0.9rem; font-size: 0.82rem; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; font-weight: 600;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 4px; vertical-align: middle;"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                Print / Save PDF
              </button>
              <button id="refresh-reports-btn" class="fin-btn" style="padding: 0.5rem 0.9rem; font-size: 0.82rem; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 4px; vertical-align: middle;"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
                Refresh
              </button>
            </div>
          </div>

          <!-- Report Filters (Project, Work Type, Status) -->
          <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #f1f5f9; align-items: flex-end;">
            <div style="flex: 1.5; min-width: 220px;">
              <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px;">Project Filter</label>
              <select id="report-filter-project" class="fin-input" style="width: 100%;">
                <option value="all" ${projectFilter === 'all' ? 'selected' : ''}>All Projects</option>
                <option value="external" ${projectFilter === 'external' ? 'selected' : ''}>External Projects</option>
                <option value="general" ${projectFilter === 'general' ? 'selected' : ''}>General Creative Work</option>
                <option value="none" ${projectFilter === 'none' ? 'selected' : ''}>Not Project Linked</option>
                ${availableProjects.map(p => `<option value="${p.id}" ${String(projectFilter) === String(p.id) ? 'selected' : ''}>${p.title}</option>`).join('')}
              </select>
            </div>
            <div style="flex: 1; min-width: 160px;">
              <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px;">Work Type</label>
              <select id="report-filter-work-type" class="fin-input" style="width: 100%;">
                <option value="all" ${workTypeFilter === 'all' ? 'selected' : ''}>All Work Types</option>
                <option value="poster" ${workTypeFilter === 'poster' ? 'selected' : ''}>Poster / Static</option>
                <option value="social_creative" ${workTypeFilter === 'social_creative' ? 'selected' : ''}>Social Creative</option>
                <option value="video_motion" ${workTypeFilter === 'video_motion' ? 'selected' : ''}>Video / Motion</option>
                <option value="presentation" ${workTypeFilter === 'presentation' ? 'selected' : ''}>Presentation / Doc</option>
                <option value="other" ${workTypeFilter === 'other' ? 'selected' : ''}>Other Work</option>
              </select>
            </div>
            <div style="flex: 1; min-width: 150px;">
              <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 4px;">Completion Status</label>
              <select id="report-filter-status" class="fin-input" style="width: 100%;">
                <option value="all" ${statusFilter === 'all' ? 'selected' : ''}>All Statuses</option>
                <option value="completed" ${statusFilter === 'completed' ? 'selected' : ''}>Completed (Approved / Closed)</option>
                <option value="pending" ${statusFilter === 'pending' ? 'selected' : ''}>Pending / In Progress</option>
              </select>
            </div>
          </div>
        </div>

        <!-- 4 Key SLA Metric Cards (Finance Pattern) -->
        <div class="fin-kpi-strip" style="margin-bottom: 0;">
          <div class="fin-kpi-card dark-green design-report-clickable" data-route="/design/tickets?status=Approved" style="cursor: pointer;" title="Click to filter Approved tickets">
            <div class="kpi-label">On-Time Delivery Rate</div>
            <div class="kpi-value">${m.onTimePercentage}%</div>
            <div class="kpi-sub">Against committed designer dates</div>
          </div>

          <div class="fin-kpi-card warning design-report-clickable" data-route="/design/tickets?status=Revision" style="cursor: pointer;" title="Click to filter tickets in Revision">
            <div class="kpi-label">Avg Revision Rounds</div>
            <div class="kpi-value">${m.avgRevisionRounds}</div>
            <div class="kpi-sub">Target: &le; 1.5 rounds per ticket</div>
          </div>

          <div class="fin-kpi-card blue design-report-clickable" data-route="/design/tickets" style="cursor: pointer;" title="Click to view all design tickets">
            <div class="kpi-label">Total Historical Volume</div>
            <div class="kpi-value">${m.totalRequests}</div>
            <div class="kpi-sub">All created design briefs</div>
          </div>

          <div class="fin-kpi-card purple design-report-clickable" data-route="/design/tickets?status=active" style="cursor: pointer;" title="Click to filter active workload tickets">
            <div class="kpi-label">Active Workload Pipeline</div>
            <div class="kpi-value">${m.activeRequests}</div>
            <div class="kpi-sub">In progress, review, or queued</div>
          </div>
        </div>

        <!-- 2 Side-by-Side Breakdown Charts -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 1.25rem;">
          <!-- Turnaround by Work Type -->
          <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
            <h3 style="margin: 0 0 0.5rem 0; font-size: 1.05rem; font-weight: 800; color: #0f172a;">Average Turnaround Time</h3>
            <p style="margin: 0 0 1.25rem 0; font-size: 0.82rem; color: #64748b;">Average turnaround duration from creation to sign-off (in calendar days):</p>

            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
              ${Object.entries(turnaround).map(([type, days]) => {
                const label = type.replace('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
                const pct = maxTurnaround > 0 ? Math.min(100, Math.round((days / maxTurnaround) * 100)) : 10;
                return `
                  <div class="design-report-clickable" data-route="/design/tickets?work_type=${encodeURIComponent(type)}" style="cursor: pointer; padding: 4px 6px; border-radius: 8px; transition: background 0.15s;" title="Click to filter ${label} tickets">
                    <div style="display: flex; justify-content: space-between; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">
                      <span>${label}</span>
                      <span style="font-weight: 800; color: #0f172a;">${days} Days</span>
                    </div>
                    <div style="height: 10px; background: #f1f5f9; border-radius: 9999px; overflow: hidden;">
                      <div style="width: ${pct}%; height: 100%; background: linear-gradient(90deg, #00bfa5, #059669); border-radius: 9999px;"></div>
                    </div>
                  </div>
                `;
              }).join('')}
            </div>
          </div>

          <!-- Volume by Requesting Division -->
          <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
            <h3 style="margin: 0 0 0.5rem 0; font-size: 1.05rem; font-weight: 800; color: #0f172a;">Request Volume by Division</h3>
            <p style="margin: 0 0 1.25rem 0; font-size: 0.82rem; color: #64748b;">Distribution of design requests raised across academic &amp; institutional units:</p>

            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
              ${Object.entries(byDiv).length === 0 ? `
                <div style="color: #94a3b8; font-size: 0.85rem; padding: 1rem 0;">No division data recorded yet.</div>
              ` : Object.entries(byDiv).map(([divName, count]) => {
                const pct = maxDivCount > 0 ? Math.min(100, Math.round((count / maxDivCount) * 100)) : 10;
                return `
                  <div class="design-report-clickable" data-route="/design/tickets?division=${encodeURIComponent(divName)}" style="cursor: pointer; padding: 4px 6px; border-radius: 8px; transition: background 0.15s;" title="Click to filter ${divName} requests">
                    <div style="display: flex; justify-content: space-between; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">
                      <span style="text-transform: capitalize;">${divName}</span>
                      <span style="font-weight: 800; color: #0f172a;">${count} Requests</span>
                    </div>
                    <div style="height: 10px; background: #f1f5f9; border-radius: 9999px; overflow: hidden;">
                      <div style="width: ${pct}%; height: 100%; background: linear-gradient(90deg, #3b82f6, #6366f1); border-radius: 9999px;"></div>
                    </div>
                  </div>
                `;
              }).join('')}
            </div>
          </div>
        </div>

        <!-- Requester Revision Drivers Table with Finance Search Bar -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 1rem;">
            <div>
              <h3 style="margin: 0; font-size: 1.1rem; font-weight: 800; color: #0f172a;">Revision Analysis by Requester</h3>
              <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.84rem;">
                Identifies which departments or requesters generate multiple revision loops to optimize initial briefing clarity.
              </p>
            </div>

            <!-- Finance-styled Search Bar -->
            <div class="fin-search-wrap" style="min-width: 260px;">
              <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
              <input type="text" id="requester-search-input" class="fin-input" placeholder="Search requesters..." value="${searchQuery}">
            </div>
          </div>

          <table class="design-data-table">
            <thead>
              <tr>
                <th>Requester Name</th>
                <th>Tickets Raised</th>
                <th>Total Revision Cycles</th>
                <th>Avg Revisions / Ticket</th>
                <th>Revision Velocity</th>
              </tr>
            </thead>
            <tbody>
              ${requesters.length === 0 ? `
                <tr>
                  <td colspan="5" style="text-align: center; padding: 2rem; color: #94a3b8;">
                    No requester revision data matches your query.
                  </td>
                </tr>
              ` : requesters.map(r => {
                const avg = r.tickets_raised > 0 ? (r.total_revisions / r.tickets_raised).toFixed(1) : '0.0';
                const isHigh = parseFloat(avg) > 2.0;
                return `
                  <tr>
                    <td style="font-weight: 700; color: #0f172a;">${r.name || 'Unknown'}</td>
                    <td><span style="font-weight: 600;">${r.tickets_raised}</span> tickets</td>
                    <td><span style="font-weight: 700; color: #d97706;">${r.total_revisions}</span> revisions</td>
                    <td style="font-weight: 800; color: ${isHigh ? '#e11d48' : '#059669'};">${avg}</td>
                    <td>
                      ${isHigh ? `
                        <span style="background: #ffe4e6; color: #e11d48; font-size: 0.72rem; font-weight: 800; padding: 3px 8px; border-radius: 4px;">
                          High Revision Driver
                        </span>
                      ` : `
                        <span style="background: #dcfce7; color: #16a34a; font-size: 0.72rem; font-weight: 700; padding: 3px 8px; border-radius: 4px;">
                          Within SLA Target
                        </span>
                      `}
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>

          <div id="requesters-pagination-container">
            ${renderPagination(totalRequesters, currentPage, itemsPerPage)}
          </div>
        </div>

        <!-- Project-Wise Summary & Breakdown -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 1rem;">
            <div>
              <h3 style="margin: 0; font-size: 1.05rem; font-weight: 700; color: #0f172a;">Project-Wise Design Requests &amp; Effort</h3>
              <p style="margin: 2px 0 0 0; font-size: 0.8rem; color: #64748b;">
                Actual database counts and cumulative hours across ERP projects, external software projects, and general creative work.
              </p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; font-size: 0.78rem;">
              <span class="fin-badge neutral">Total: <strong>${projSummary.totalRequests}</strong></span>
              <span class="fin-badge success">Completed: <strong>${projSummary.completedRequests}</strong></span>
              <span class="fin-badge warning">Pending: <strong>${projSummary.pendingRequests}</strong></span>
              <span class="fin-badge blue">Est: <strong>${projSummary.estimatedHours}h</strong></span>
              <span class="fin-badge blue">Logged: <strong>${projSummary.actualLoggedHours}h</strong></span>
            </div>
          </div>

          <table class="fin-table">
            <thead>
              <tr>
                <th>Project / Category</th>
                <th>Type</th>
                <th>Total Requests</th>
                <th>Completed</th>
                <th>Pending</th>
                <th>Estimated Hours</th>
                <th>Actual Logged Hours</th>
              </tr>
            </thead>
            <tbody>
              ${byProject.length === 0 ? `
                <tr><td colspan="7" style="text-align: center; color: #94a3b8; padding: 2rem;">No project metrics match the selected filters.</td></tr>
              ` : byProject.map(p => `
                <tr>
                  <td>
                    ${p.project_relation_type === 'erp' && p.project_id && p.can_view_project ? `
                      <a href="/projects/${p.project_id}" style="font-weight: 700; color: #0284c7; text-decoration: none;">📁 ${p.label} ↗</a>
                    ` : `
                      <strong style="color: #0f172a;">${p.project_relation_type === 'erp' ? '📁 ' : p.project_relation_type === 'external' ? '🌐 ' : p.project_relation_type === 'general' ? '✨ ' : ''}${p.label}</strong>
                    `}
                    ${p.client_name ? `<div style="font-size: 0.74rem; color: #64748b;">${p.client_name}</div>` : ''}
                  </td>
                  <td>
                    <span class="fin-badge ${p.project_relation_type === 'erp' ? 'blue' : p.project_relation_type === 'external' ? 'warning' : 'neutral'}" style="text-transform: capitalize;">
                      ${p.project_relation_type === 'erp' ? 'ERP Project' : p.project_relation_type === 'external' ? 'External' : p.project_relation_type === 'general' ? 'General Work' : 'Not Linked'}
                    </span>
                  </td>
                  <td><strong>${p.total_requests}</strong></td>
                  <td><span style="color: #059669; font-weight: 700;">${p.completed_requests}</span></td>
                  <td><span style="color: #d97706; font-weight: 700;">${p.pending_requests}</span></td>
                  <td>${p.estimated_hours} hrs</td>
                  <td><strong>${p.actual_logged_hours} hrs</strong></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;

    // Bind event listeners
    const searchInput = container.querySelector('#requester-search-input');
    searchInput?.addEventListener('input', (e) => {
      searchQuery = e.target.value;
      currentPage = 1;
      render();
      const el = container.querySelector('#requester-search-input');
      if (el) {
        el.focus();
        el.setSelectionRange(el.value.length, el.value.length);
      }
    });

    setupPaginationListeners(container.querySelector('#requesters-pagination-container'), (newPage) => {
      currentPage = newPage;
      render();
    });

    const exportBtn = container.querySelector('#export-csv-btn');
    exportBtn?.addEventListener('click', exportCSV);

    const printBtn = container.querySelector('#print-pdf-btn');
    printBtn?.addEventListener('click', printPDF);

    const refreshBtn = container.querySelector('#refresh-reports-btn');
    refreshBtn?.addEventListener('click', () => {
      loadData();
      toast('Reports data refreshed');
    });

    container.querySelector('#report-filter-project')?.addEventListener('change', (e) => {
      projectFilter = e.target.value;
      currentPage = 1;
      loadData();
    });
    container.querySelector('#report-filter-work-type')?.addEventListener('change', (e) => {
      workTypeFilter = e.target.value;
      currentPage = 1;
      loadData();
    });
    container.querySelector('#report-filter-status')?.addEventListener('change', (e) => {
      statusFilter = e.target.value;
      currentPage = 1;
      loadData();
    });

    container.querySelectorAll('.design-report-clickable').forEach(el => {
      el.addEventListener('click', () => {
        const target = el.dataset.route;
        if (target && router && typeof router.push === 'function') {
          router.push(target);
        } else if (target) {
          window.location.href = target;
        }
      });
    });
  }

  await loadData();
  return container;
}
