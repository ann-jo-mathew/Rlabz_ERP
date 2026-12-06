import { authStore } from '@/core/stores/auth.js';
import { API_BASE } from '@/core/config/api.js';
import Swal from 'sweetalert2';
import '../project.css';
import {
  normalizeProjectForView,
  exportProjectHistoryToPDF,
  exportProjectHistoryToCSV,
} from '../utils/projectDossierExport.js';

export async function ProjectDashboard(route, router) {
  const container = document.createElement('div');
  container.className = 'project-dashboard animate-fade-in';

  const role = authStore.role;
  const permissions = authStore.permissions || [];
  const currentUser = authStore.user || {};
  const isStudentView = role === 'student';
  const canViewHistory = isStudentView && (
    permissions.includes('project.history.view') ||
    permissions.includes('project.view_assigned') ||
    permissions.includes('view-projects')
  );
  const basePath = (route?.path || '').replace(/\/$/, '') || (isStudentView ? '/student/projects' : '/projects');

  let allProjects = [];
  let searchQuery = '';

  // Student-specific switcher & filter state
  let viewMode = 'active'; // 'active' | 'history'
  let projectStatusFilter = 'all';
  let historySearch = '';
  let historyStatusFilter = 'all';
  let historyRoleFilter = 'all';

  if (!isStudentView) {
    const pageTitle = role === 'faculty' ? 'My Projects' : 'Project Management';
    const pageSubtitle = role === 'faculty'
      ? 'Projects assigned to your academic mentorship and supervision.'
      : 'View and manage all institutional projects.';

    container.innerHTML = `
      <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
        <div>
          <h1>${pageTitle}</h1>
          <p>${pageSubtitle}</p>
        </div>
        <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
          <div style="width: 320px; max-width: 100%;">
            <input
              type="text"
              id="input-search-projects"
              class="app-search-input"
              placeholder="Search project by name..."
              value="${searchQuery}"
            />
          </div>
          ${(permissions.includes('project.create') || role === 'developer') && role !== 'director' ? '<button class="btn btn-primary shadow-hover" id="btn-create-project" style="width: auto; padding: 0 1.25rem; height: 40px; font-size: 0.88rem; font-family: var(--font-family); display: inline-flex; align-items: center; gap: 0.4rem;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg><span>Create Project</span></button>' : ''}
        </div>
      </div>
      <div class="dashboard-content" id="project-list-container">
        <div class="spinner" style="border-top-color: var(--primary); margin: 40px auto; display: block; width: 32px; height: 32px;"></div>
      </div>
      <style>
        .project-row-clickable {
          cursor: pointer;
          transition: background 0.15s;
        }
        .project-row-clickable:hover {
          background: var(--bg-surface, var(--bg-canvas-light));
        }
        .project-row-clickable td:first-child {
          color: var(--primary);
        }
      </style>
    `;

    function renderTable(projectsToRender) {
      const listContainer = container.querySelector('#project-list-container');
      if (!listContainer) return;

      if (projectsToRender.length === 0) {
        listContainer.innerHTML = `
          <div class="card-panel" style="text-align: center; padding: 3rem; background: var(--surface-card); border: 1px solid var(--border-color); border-radius: 12px;">
            <p style="color: var(--text-muted); font-size: 1.05rem; margin: 0;">
              ${searchQuery ? `No projects found matching "${searchQuery}".` : 'No projects found. Create one to get started!'}
            </p>
          </div>
        `;
        return;
      }

      let html = `
        <div class="project-table-container animate-fade-in" style="margin-top: 0; background: var(--surface-card); border-radius: 12px; border: 1px solid var(--border-color, var(--border-subtle)); overflow: hidden;">
          <table class="premium-table" style="width: 100%; border-collapse: collapse;">
            <thead>
              <tr style="background: var(--bg-main, var(--bg-canvas-light)); border-bottom: 2px solid var(--border-color, var(--border-subtle));">
                <th style="padding: 1rem 1.5rem; font-size: 0.85rem; font-weight: 700; color: var(--text-muted, var(--text-muted)); text-transform: uppercase; letter-spacing: 0.05em;">Project Title</th>
                <th style="padding: 1rem 1.5rem; font-size: 0.85rem; font-weight: 700; color: var(--text-muted, var(--text-muted)); text-transform: uppercase; letter-spacing: 0.05em;">Client Name</th>
                <th style="padding: 1rem 1.5rem; font-size: 0.85rem; font-weight: 700; color: var(--text-muted, var(--text-muted)); text-transform: uppercase; letter-spacing: 0.05em;">Type</th>
                <th style="padding: 1rem 1.5rem; font-size: 0.85rem; font-weight: 700; color: var(--text-muted, var(--text-muted)); text-transform: uppercase; letter-spacing: 0.05em;">Status</th>
                <th style="padding: 1rem 1.5rem; font-size: 0.85rem; font-weight: 700; color: var(--text-muted, var(--text-muted)); text-transform: uppercase; letter-spacing: 0.05em; text-align: right;">Action</th>
              </tr>
            </thead>
            <tbody>
      `;

      projectsToRender.forEach((p) => {
        const pStatus = (p.status || 'active').toLowerCase();
        html += `
          <tr class="project-row-clickable" data-project-id="${p.id}" style="border-bottom: 1px solid var(--border-color, var(--border-subtle)); cursor: pointer; transition: background 0.15s ease;">
            <td style="padding: 1.15rem 1.5rem; font-weight: 700; color: var(--text-main); font-size: 0.95rem;">${p.title}</td>
            <td style="padding: 1.15rem 1.5rem; color: var(--text-main); font-size: 0.92rem;">${p.client_name || 'N/A'}</td>
            <td style="padding: 1.15rem 1.5rem;"><span style="color: var(--text-muted); font-size: 0.9rem;">${p.project_type || 'N/A'}</span></td>
            <td style="padding: 1.15rem 1.5rem;"><span class="status-badge ${pStatus.replace(' ', '_')}">${p.status || 'active'}</span></td>
            <td style="padding: 1.15rem 1.5rem; text-align: right;">
              <button class="btn btn-sm btn-primary shadow-hover btn-view-project" data-id="${p.id}">View</button>
            </td>
          </tr>
        `;
      });

      html += '</tbody></table></div>';
      listContainer.innerHTML = html;

      listContainer.querySelectorAll('.project-row-clickable').forEach((row) => {
        row.addEventListener('click', (e) => {
          const btn = e.target.closest('.btn-view-project');
          const id = btn ? btn.getAttribute('data-id') : row.getAttribute('data-project-id');
          router.push(basePath + '/' + id);
        });
      });
    }

    function filterProjects() {
      const q = searchQuery.trim().toLowerCase();
      if (!q) {
        renderTable(allProjects);
        return;
      }
      const filtered = allProjects.filter((p) =>
        (p.title || '').toLowerCase().includes(q) ||
        (p.client_name || '').toLowerCase().includes(q) ||
        (p.project_type || '').toLowerCase().includes(q) ||
        (p.status || '').toLowerCase().includes(q)
      );
      renderTable(filtered);
    }

    const searchInput = container.querySelector('#input-search-projects');
    if (searchInput) {
      searchInput.addEventListener('input', (e) => {
        searchQuery = e.target.value;
        filterProjects();
      });
    }

    const createBtn = container.querySelector('#btn-create-project');
    if (createBtn) {
      createBtn.addEventListener('click', () => {
        router.push(basePath + '/create');
      });
    }

    try {
      const token = localStorage.getItem('token');
      const response = await fetch(`${API_BASE}/projects`, {
        headers: { Authorization: 'Bearer ' + token },
      });
      const data = await response.json();
      if (data.status === 'success') {
        allProjects = data.data || [];
        filterProjects();
      } else {
        container.querySelector('#project-list-container').innerHTML =
          '<p style="color:red; padding: 2rem;">Error loading projects: ' + (data.error || JSON.stringify(data)) + '</p>';
      }
    } catch (e) {
      console.error(e);
      container.querySelector('#project-list-container').innerHTML =
        '<p style="color:red; padding: 2rem;">Failed to load projects: ' + e.message + '</p>';
    }

    return container;
  }

  // ---------------------------------------------------------------------------
  // Student Unified View inside the Main Project Module
  // Preserves Active Projects cards, Project History dossier ledger, filters & exports
  // ---------------------------------------------------------------------------
  container.innerHTML = `
    <div style="padding: 2rem; text-align: center;">
      <div class="spinner" style="border-top-color: var(--primary); margin: 40px auto; display: block; width: 32px; height: 32px;"></div>
      <p style="color: var(--text-muted); font-size: 0.9rem;">Loading assigned projects...</p>
    </div>
  `;

  try {
    const token = localStorage.getItem('token');
    const response = await fetch(`${API_BASE}/projects`, {
      headers: { Authorization: 'Bearer ' + token },
    });
    const data = await response.json();
    if (data.status === 'success') {
      allProjects = data.data || [];
    } else {
      container.innerHTML = `<p style="color:red; padding: 2rem;">Error loading projects: ${data.error || JSON.stringify(data)}</p>`;
      return container;
    }
  } catch (e) {
    console.error(e);
    container.innerHTML = `<p style="color:red; padding: 2rem;">Failed to load projects: ${e.message}</p>`;
    return container;
  }

  function renderStudentView() {
    const normalized = allProjects.map((p) => normalizeProjectForView(p, currentUser));
    const totalProjectsCount = normalized.length;
    const inProgressCount = normalized.filter((p) => p.status === 'In Progress').length;
    const completedCount = normalized.filter((p) => p.status === 'Completed').length;
    const totalTasksCount = normalized.reduce((acc, p) => acc + p.totalTasksCount, 0);
    const leadProjectsCount = normalized.filter((p) => p.isLead).length;
    const lifetimeHours = normalized.reduce((sum, p) => sum + p.loggedHours, 0);

    const filteredActive = normalized.filter((p) => {
      if (projectStatusFilter !== 'all' && p.status !== projectStatusFilter) return false;
      if (searchQuery.trim()) {
        const q = searchQuery.toLowerCase().trim();
        const mTitle = p.title.toLowerCase().includes(q);
        const mFaculty = p.faculty.toLowerCase().includes(q);
        const mDesig = p.designation.toLowerCase().includes(q);
        if (!mTitle && !mFaculty && !mDesig) return false;
      }
      return true;
    });
    const isActiveFilterOn = searchQuery.trim() !== '' || projectStatusFilter !== 'all';

    const filteredHistory = normalized.filter((p) => {
      if (historyStatusFilter !== 'all' && p.status !== historyStatusFilter) return false;
      if (historyRoleFilter === 'lead' && !p.isLead) return false;
      if (historyRoleFilter === 'developer' && p.isLead) return false;
      if (historySearch.trim()) {
        const q = historySearch.toLowerCase().trim();
        const mTitle = p.title.toLowerCase().includes(q);
        const mFaculty = p.faculty.toLowerCase().includes(q);
        const mDesig = p.designation.toLowerCase().includes(q);
        const mRole = p.myRole.toLowerCase().includes(q);
        if (!mTitle && !mFaculty && !mDesig && !mRole) return false;
      }
      return true;
    });
    const isHistoryFilterOn = historySearch.trim() !== '' || historyStatusFilter !== 'all' || historyRoleFilter !== 'all';

    const activeCardsHtml = filteredActive.map((p) => {
      const teamChipsHtml = p.membersList.map((m) => `
        <span style="display:inline-flex; align-items:center; gap:5px; padding:4px 8px; border-radius:9999px; background:${m.isCurrentUser ? '#e0f2fe' : '#f1f5f9'}; border:1px solid ${m.isCurrentUser ? '#bae6fd' : '#e2e8f0'}; font-size:0.74rem; font-weight:700; color:#1e293b;">
          <span style="width:18px; height:18px; border-radius:50%; background:${m.isTeamLead ? '#d97706' : '#0284c7'}; color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:0.65rem;">${m.name.charAt(0).toUpperCase()}</span>
          <span>${m.name}</span>
          ${m.isCurrentUser ? '<span class="proj-tag-you">You</span>' : ''}
          ${m.isTeamLead ? '<span class="proj-tag-lead">Lead</span>' : ''}
        </span>
      `).join('');

      return `
        <div class="proj-summary-card" data-id="${p.id}">
          <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:0.75rem;">
            <div>
              <h3 style="margin:0 0 4px; font-size:1.08rem; font-weight:800; color:var(--text-primary);">${p.title}</h3>
              <div style="font-size:0.78rem; color:var(--text-muted); font-weight:600;">⏱ Timeline: ${p.timeline}</div>
            </div>
            <span class="student-badge ${p.status === 'Completed' ? 'student-badge-success' : 'student-badge-warning'}">${p.status}</span>
          </div>

          <div style="display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center;">
            <span class="student-badge student-badge-info" style="font-size:0.72rem; font-weight:700;">${p.designation}</span>
            <span style="font-size:0.78rem; color:var(--text-muted); font-weight:600;">Supervisor: <strong style="color:var(--text-main);">${p.faculty}</strong></span>
          </div>

          <div>
            <div style="display:flex; justify-content:space-between; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:4px;">
              <span>Progress (${p.completedTasksCount}/${p.totalTasksCount} Tasks)</span>
              <span style="color:var(--primary);">${p.progress}%</span>
            </div>
            <div style="width:100%; height:7px; background:var(--border-subtle, #e2e8f0); border-radius:9999px; overflow:hidden;">
              <div style="width:${p.progress}%; height:100%; background:var(--primary, #059669); border-radius:9999px;"></div>
            </div>
          </div>

          <div>
            <div style="display:flex; justify-content:space-between; font-size:0.76rem; font-weight:700; color:var(--text-muted); margin-bottom:6px;">
              <span>Development Team</span>
              <span>${p.membersList.length} Member${p.membersList.length === 1 ? '' : 's'}</span>
            </div>
            <div style="display:flex; flex-wrap:wrap; gap:6px;">
              ${teamChipsHtml || '<span style="font-size:0.76rem; color:var(--text-muted); font-style:italic;">No team members assigned</span>'}
            </div>
          </div>

          <div style="display:flex; justify-content:space-between; align-items:center; padding-top:0.65rem; border-top:1px solid var(--border-color); margin-top:auto;">
            <span style="font-size:0.75rem; font-weight:700; color:var(--text-muted);">
              ${p.modulesList.length} ${p.modulesList.length === 1 ? 'Module' : 'Modules'} • ${p.totalTasksCount} ${p.totalTasksCount === 1 ? 'Task' : 'Tasks'}
            </span>
            <button type="button" class="btn btn-sm btn-primary btn-open-project" data-id="${p.id}">View Details →</button>
          </div>
        </div>
      `;
    }).join('');

    const historyCardsHtml = filteredHistory.map((p, idx) => {
      const moduleBadgesHtml = p.modulesList.length > 0
        ? p.modulesList.map((m) => `
            <span style="display:inline-flex; align-items:center; gap:5px; padding:3px 8px; border-radius:6px; border:1px solid #cbd5e1; background:#ffffff; font-size:0.76rem; font-weight:700; color:#1e293b;">
              📦 ${m.name}
              <span style="font-size:0.68rem; padding:1px 5px; border-radius:4px; ${m.status === 'Completed' ? 'background:#dcfce7; color:#166534;' : 'background:#e0f2fe; color:#0369a1;'}">
                ${m.status === 'Completed' ? '✓ Completed' : '● Active'}
              </span>
            </span>
          `).join(' ')
        : '<span style="font-size:0.8rem; color:var(--text-muted); font-style:italic;">No modules listed</span>';

      const allTasks = p.modulesList.flatMap((m) => m.tasks.map((t) => ({ ...t, moduleName: m.name })));
      const tasksRowsHtml = allTasks.length > 0
        ? allTasks.map((t) => `
            <div style="display:flex; justify-content:space-between; align-items:center; padding:6px 10px; border-bottom:1px solid #e2e8f0; gap:8px; font-size:0.82rem;">
              <div style="min-width:0;">
                <span style="font-weight:700; color:var(--text-primary);">▪ ${t.title}</span>
                <span style="margin-left:6px; font-size:0.74rem; color:#0284c7; font-weight:600;">(${t.moduleName})</span>
              </div>
              <span class="student-badge ${t.status === 'Completed' ? 'student-badge-success' : 'student-badge-warning'}" style="font-size:0.7rem;">${t.status}</span>
            </div>
          `).join('')
        : '<div style="padding:10px; font-size:0.8rem; color:var(--text-muted);">No tasks assigned yet.</div>';

      return `
        <div class="proj-history-card" data-id="${p.id}">
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
            <div style="display:flex; align-items:center; gap:8px;">
              <span style="font-size:0.75rem; font-weight:800; color:#0284c7; background:#e0f2fe; padding:3px 9px; border-radius:6px;">RECORD #${idx + 1}</span>
              <span style="font-size:1.05rem; font-weight:800; color:var(--text-primary);">${p.title}</span>
              <span style="font-size:0.74rem; font-weight:700; color:#475569; background:#f1f5f9; padding:2px 8px; border-radius:4px;">Track: ${p.designation}</span>
            </div>
            <span class="student-badge ${p.status === 'Completed' ? 'student-badge-success' : 'student-badge-warning'}" style="font-weight:800;">
              ${p.status === 'Completed' ? '✓ COMPLETED' : '● IN PROGRESS'} (${p.progress}%)
            </span>
          </div>

          <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; margin-bottom:12px; display:flex; flex-direction:column; gap:10px; font-size:0.84rem;">
            <div><strong>Member:</strong> ${currentUser.name || 'Student'} &bull; <strong>Role:</strong> <span class="${p.isLead ? 'proj-tag-lead' : 'proj-tag-you'}">${p.isLead ? '★ ' : ''}${p.myRole}</span></div>
            <div><strong>Worked Under (Supervisor):</strong> <span style="color:#0284c7; font-weight:700;">${p.faculty}</span> &bull; <strong>Timeline:</strong> ${p.timeline}</div>
            <div><strong>Modules:</strong> <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:6px;">${moduleBadgesHtml}</div></div>
            <div>
              <strong>Tasks Under Supervisor (${allTasks.length}):</strong>
              <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; margin-top:6px; max-height:180px; overflow-y:auto;">
                ${tasksRowsHtml}
              </div>
            </div>
          </div>

          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:8px; margin-bottom:12px; font-size:0.82rem;">
            <div style="padding:8px 10px; border:1px solid var(--border-color); border-radius:8px;">
              <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700;">TASK COMPLETION</div>
              <strong style="color:#0284c7;">${p.completedTasksCount} / ${p.totalTasksCount} (${p.progress}%)</strong>
            </div>
            <div style="padding:8px 10px; border:1px solid var(--border-color); border-radius:8px;">
              <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700;">EFFORT LOGGED</div>
              <strong style="color:#059669;">${p.loggedHours.toFixed(1)}h (${p.approvedHours.toFixed(1)}h approved)</strong>
            </div>
            <div style="padding:8px 10px; border:1px solid var(--border-color); border-radius:8px;">
              <div style="font-size:0.72rem; color:var(--text-muted); font-weight:700;">CLIENT / DOMAIN</div>
              <strong>${p.clientInfo}</strong>
            </div>
          </div>

          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; padding-top:10px; border-top:1px solid var(--border-color);">
            <span style="font-size:0.76rem; color:var(--text-muted);">Modules Covered: <strong>${p.modulesList.length}</strong></span>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button" class="btn btn-sm btn-outline btn-history-download-single" data-id="${p.id}">Download PDF</button>
              <button type="button" class="btn btn-sm btn-outline btn-history-chat">Chat Supervisor</button>
              <button type="button" class="btn btn-sm btn-outline btn-history-worklogs">Work Logs (${p.loggedHours.toFixed(1)}h)</button>
              <button type="button" class="btn btn-sm btn-primary btn-open-project" data-id="${p.id}">Inspect Details →</button>
            </div>
          </div>
        </div>
      `;
    }).join('');

    container.innerHTML = `
      <div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1rem; margin-bottom:1.25rem;">
        <div>
          <h1 style="margin-bottom:4px;">My Projects${canViewHistory ? ' &amp; History' : ''}</h1>
          <p style="margin:0; color:var(--text-muted);">View assigned projects, tasks, team roles, and track dossiers in the unified project workspace.</p>
        </div>
        ${canViewHistory ? `
          <div class="proj-view-switcher">
            <button type="button" class="proj-switcher-btn ${viewMode === 'active' ? 'active' : ''}" data-view="active">
              Active Projects (${inProgressCount})
            </button>
            <button type="button" class="proj-switcher-btn ${viewMode === 'history' ? 'active' : ''}" data-view="history">
              📜 Project History (${totalProjectsCount})
            </button>
          </div>
        ` : ''}
      </div>

      ${viewMode === 'active' ? `
        <div class="proj-kpi-grid">
          <div class="proj-kpi-card"><div><div class="proj-kpi-val">${totalProjectsCount}</div><div class="proj-kpi-lbl">Assigned Projects</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#7c3aed;">${inProgressCount}</div><div class="proj-kpi-lbl">In Progress</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#059669;">${completedCount}</div><div class="proj-kpi-lbl">Completed</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#0284c7;">${totalTasksCount}</div><div class="proj-kpi-lbl">Total Tasks</div></div></div>
        </div>

        <div class="proj-filter-bar">
          <div style="flex:1; min-width:240px;">
            <input type="text" id="input-search-projects" class="app-search-input" placeholder="Search projects by title, supervisor, or track..." value="${searchQuery}" />
          </div>
          <div class="proj-filter-pills">
            <button type="button" class="proj-filter-pill ${projectStatusFilter === 'all' ? 'active' : ''}" data-status="all">All</button>
            <button type="button" class="proj-filter-pill ${projectStatusFilter === 'In Progress' ? 'active' : ''}" data-status="In Progress">In Progress</button>
            <button type="button" class="proj-filter-pill ${projectStatusFilter === 'Completed' ? 'active' : ''}" data-status="Completed">Completed</button>
            ${isActiveFilterOn ? '<button type="button" id="btn-clear-proj-filters" class="btn btn-sm btn-outline">Reset</button>' : ''}
          </div>
        </div>

        ${filteredActive.length === 0 ? `
          <div class="card-panel" style="text-align:center; padding:3rem;">
            <p style="color:var(--text-muted); margin:0 0 1rem;">No projects match your current filters.</p>
            ${isActiveFilterOn ? '<button type="button" id="btn-empty-clear-proj" class="btn btn-sm btn-outline">Clear Filters</button>' : ''}
          </div>
        ` : `<div class="proj-cards-grid">${activeCardsHtml}</div>`}
      ` : `
        <div class="proj-kpi-grid">
          <div class="proj-kpi-card"><div><div class="proj-kpi-val">${totalProjectsCount}</div><div class="proj-kpi-lbl">Lifetime Projects</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#059669;">${completedCount}</div><div class="proj-kpi-lbl">Completed Projects</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#d97706;">${leadProjectsCount}</div><div class="proj-kpi-lbl">Projects as Lead</div></div></div>
          <div class="proj-kpi-card"><div><div class="proj-kpi-val" style="color:#0284c7;">${lifetimeHours.toFixed(1)}h</div><div class="proj-kpi-lbl">Total Effort Logged</div></div></div>
        </div>

        <div class="proj-filter-bar">
          <div style="flex:1; min-width:240px;">
            <input type="text" id="history-search-input" class="app-search-input" placeholder="Search history by title, supervisor, role, or track..." value="${historySearch}" />
          </div>
          <div class="proj-filter-pills">
            <button type="button" class="proj-filter-pill ${historyStatusFilter === 'all' ? 'active' : ''}" data-history-status="all">All History</button>
            <button type="button" class="proj-filter-pill ${historyStatusFilter === 'Completed' ? 'active' : ''}" data-history-status="Completed">Completed</button>
            <button type="button" class="proj-filter-pill ${historyStatusFilter === 'In Progress' ? 'active' : ''}" data-history-status="In Progress">In Progress</button>
            <button type="button" class="proj-filter-pill ${historyRoleFilter === 'lead' ? 'active' : ''}" data-history-role="lead">★ Lead Roles</button>
            ${isHistoryFilterOn ? '<button type="button" id="btn-clear-history-filters" class="btn btn-sm btn-outline">Reset</button>' : ''}
          </div>
          <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" id="btn-download-all-projects-pdf" class="btn btn-sm btn-primary">Download All Projects (PDF)</button>
            <button type="button" id="btn-download-project-wise-pdf" class="btn btn-sm btn-outline">Download Project-Wise (PDF)</button>
            <button type="button" id="btn-download-history-csv" class="btn btn-sm btn-outline">Export CSV</button>
          </div>
        </div>

        ${filteredHistory.length === 0 ? `
          <div class="card-panel" style="text-align:center; padding:3rem;">
            <p style="color:var(--text-muted); margin:0 0 1rem;">No projects match this history filter.</p>
            ${isHistoryFilterOn ? '<button type="button" id="btn-empty-clear-history" class="btn btn-sm btn-outline">Reset Filters</button>' : ''}
          </div>
        ` : `<div class="proj-history-grid">${historyCardsHtml}</div>`}
      `}
    `;

    // Bind switcher
    container.querySelectorAll('.proj-switcher-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        viewMode = btn.dataset.view;
        renderStudentView();
      });
    });

    // Navigate to unified ProjectDetails
    container.querySelectorAll('.btn-open-project').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        router.push(`${basePath}/${btn.dataset.id}`);
      });
    });
    container.querySelectorAll('.proj-summary-card, .proj-history-card').forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('button') || e.target.closest('a')) return;
        router.push(`${basePath}/${card.dataset.id}`);
      });
    });

    if (viewMode === 'active') {
      const searchEl = container.querySelector('#input-search-projects');
      searchEl?.addEventListener('input', (e) => {
        searchQuery = e.target.value;
        renderStudentView();
        const refocused = container.querySelector('#input-search-projects');
        if (refocused) {
          refocused.focus();
          refocused.setSelectionRange(refocused.value.length, refocused.value.length);
        }
      });

      container.querySelectorAll('[data-status]').forEach((pill) => {
        pill.addEventListener('click', () => {
          projectStatusFilter = pill.getAttribute('data-status');
          renderStudentView();
        });
      });

      const resetActive = () => {
        searchQuery = '';
        projectStatusFilter = 'all';
        renderStudentView();
      };
      container.querySelector('#btn-clear-proj-filters')?.addEventListener('click', resetActive);
      container.querySelector('#btn-empty-clear-proj')?.addEventListener('click', resetActive);
    } else {
      const histSearchEl = container.querySelector('#history-search-input');
      histSearchEl?.addEventListener('input', (e) => {
        historySearch = e.target.value;
        renderStudentView();
        const refocused = container.querySelector('#history-search-input');
        if (refocused) {
          refocused.focus();
          refocused.setSelectionRange(refocused.value.length, refocused.value.length);
        }
      });

      container.querySelectorAll('[data-history-status]').forEach((pill) => {
        pill.addEventListener('click', () => {
          historyStatusFilter = pill.getAttribute('data-history-status');
          renderStudentView();
        });
      });

      container.querySelectorAll('[data-history-role]').forEach((pill) => {
        pill.addEventListener('click', () => {
          const val = pill.getAttribute('data-history-role');
          historyRoleFilter = historyRoleFilter === val ? 'all' : val;
          renderStudentView();
        });
      });

      const resetHistory = () => {
        historySearch = '';
        historyStatusFilter = 'all';
        historyRoleFilter = 'all';
        renderStudentView();
      };
      container.querySelector('#btn-clear-history-filters')?.addEventListener('click', resetHistory);
      container.querySelector('#btn-empty-clear-history')?.addEventListener('click', resetHistory);

      container.querySelector('#btn-download-all-projects-pdf')?.addEventListener('click', () => {
        const subset = allProjects.filter((raw) => filteredHistory.some((fh) => fh.id === raw.id));
        const scope = isHistoryFilterOn ? 'Filtered Project History' : 'Complete Lifetime Project History';
        exportProjectHistoryToPDF(subset, currentUser, scope);
      });

      container.querySelector('#btn-download-project-wise-pdf')?.addEventListener('click', () => {
        if (allProjects.length === 0) return;
        const optionsHtml = allProjects.map((p) => `<option value="${p.id}">${p.title}</option>`).join('');
        Swal.fire({
          title: 'Download Project-Wise Dossier',
          html: `
            <p style="font-size:0.86rem; color:#64748b; margin-bottom:12px;">Select an assigned project to export its standalone PDF dossier.</p>
            <select id="swal-select-project-dossier" style="width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px;">
              ${optionsHtml}
            </select>
          `,
          showCancelButton: true,
          confirmButtonText: 'Download Project PDF',
          confirmButtonColor: '#0284c7',
          preConfirm: () => {
            const sel = document.getElementById('swal-select-project-dossier');
            return sel ? parseInt(sel.value, 10) : null;
          },
        }).then((res) => {
          if (res.isConfirmed && res.value) {
            const target = allProjects.find((p) => p.id === res.value);
            if (target) {
              exportProjectHistoryToPDF([target], currentUser, `Project Dossier: ${target.title}`);
            }
          }
        });
      });

      container.querySelector('#btn-download-history-csv')?.addEventListener('click', () => {
        const subset = allProjects.filter((raw) => filteredHistory.some((fh) => fh.id === raw.id));
        exportProjectHistoryToCSV(subset, currentUser);
      });

      container.querySelectorAll('.btn-history-download-single').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const pid = parseInt(btn.dataset.id, 10);
          const target = allProjects.find((p) => p.id === pid);
          if (target) {
            exportProjectHistoryToPDF([target], currentUser, `Project Dossier: ${target.title}`);
          }
        });
      });

      container.querySelectorAll('.btn-history-chat').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          router.push('/student/chat');
        });
      });

      container.querySelectorAll('.btn-history-worklogs').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          router.push('/student/work-logs');
        });
      });
    }
  }

  renderStudentView();
  return container;
}

export default ProjectDashboard;
