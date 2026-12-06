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
  const isDirector = role === 'director';
  const isDeveloper = role === 'developer';
  const isCoordinator = role === 'coordinator';
  const canReviewProposals = isDeveloper;
  const canStartProjects = isDeveloper || isCoordinator;
  const canAssignFaculty = !isDirector && (isDeveloper || (!isCoordinator && permissions.includes('project.assign_faculty')));
  const canCreateProject = !isDirector && (isDeveloper || isCoordinator || permissions.includes('project.create'));
  const showOversightTabs = role !== 'faculty' && !isCoordinator;
  const showFilterSortControls = role !== 'faculty';
  const showCoordinatorKpis = isCoordinator;

  const canViewHistory = isStudentView && (
    permissions.includes('project.history.view') ||
    permissions.includes('project.view_assigned') ||
    permissions.includes('view-projects')
  );
  const cleanRoutePath = (route?.path || window.location.pathname || '').split('?')[0].replace(/\/$/, '');
  const basePath = cleanRoutePath || (isStudentView ? '/student/projects' : '/projects');

  const urlParams = new URLSearchParams(window.location.search);
  const initialTab = (route && route.query && route.query.tab) || urlParams.get('tab') || 'all';
  let currentTab = ['proposals', 'active', 'all'].includes(initialTab.toLowerCase()) ? initialTab.toLowerCase() : 'all';
  let allProjects = [];
  let facultiesList = [];
  let searchQuery = (route && route.query && route.query.search) || urlParams.get('search') || '';
  let statusFilter = 'all';
  let sortBy = isCoordinator ? 'priority' : 'default';

  // Student-specific switcher & filter state
  let viewMode = 'active'; // 'active' | 'history'
  let projectStatusFilter = 'all';
  let historySearch = '';
  let historyStatusFilter = 'all';
  let historyRoleFilter = 'all';

  const escapeHtml = (val) => String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const formatMoney = (amount) => {
    if (amount === undefined || amount === null || isNaN(Number(amount))) return '0';
    return Number(amount).toLocaleString('en-IN');
  };

  const formatProjCode = (id) => `PROJ-${String(id).padStart(3, '0')}`;

  const getFacultyNames = (p) => {
    if (Array.isArray(p.faculty) && p.faculty.length > 0) {
      return p.faculty.map(f => f.name).join(', ');
    }
    return p.faculty_name || 'Unassigned';
  };

  const getPrimaryFacultyId = (p) => {
    if (Array.isArray(p.faculty) && p.faculty.length > 0) return String(p.faculty[0].id);
    return p.faculty_id ? String(p.faculty_id) : '';
  };

  const getStudentTrack = (s) => {
    const desig = s?.student_profile?.designation || s?.studentProfile?.designation;
    if (desig) return desig.charAt(0).toUpperCase() + desig.slice(1).toLowerCase();
    const n = (s?.name || '').toLowerCase();
    if (n.includes('nova')) return 'Nova';
    if (n.includes('spark')) return 'Spark';
    return 'Orbit';
  };

  const computeProgress = (p) => {
    if (p.progress !== undefined && p.progress !== null) return Number(p.progress) || 0;
    const st = (p.status || '').toLowerCase();
    if (st === 'closed' || st === 'completed') return 100;
    const tasks = (p.modules || []).flatMap(m => m.tasks || []);
    if (tasks.length === 0) return 0;
    const done = tasks.filter(t => ['completed', 'done'].includes((t.status || '').toLowerCase())).length;
    return Math.round((done / tasks.length) * 100);
  };

  if (!isStudentView) {
    const pageTitle = role === 'faculty'
      ? 'My Projects'
      : (isDirector ? 'Project Oversight & Proposal Reviews' : (isDeveloper ? 'Projects & Proposal Reviews' : 'Project Management'));
    const pageSubtitle = role === 'faculty'
      ? 'Projects assigned to your academic mentorship and supervision.'
      : (isCoordinator
        ? 'Manage project intake, track progress, start accepted projects, and coordinate student assignments.'
        : (isDirector
          ? 'Review project proposals, monitor active project progress, and inspect faculty & student assignments.'
          : 'Review project proposals, accept or reject submissions, start accepted projects, and manage faculty leads.'));

    const syncUrl = () => {
      if (!showFilterSortControls) return;
      const url = new URL(window.location);
      if (showOversightTabs) url.searchParams.set('tab', currentTab);
      else url.searchParams.delete('tab');
      if (searchQuery) url.searchParams.set('search', searchQuery);
      else url.searchParams.delete('search');
      window.history.replaceState({}, '', url.toString());
    };

    const loadFaculties = async (force = false) => {
      if (facultiesList.length > 0 && !force) return facultiesList;
      try {
        const token = localStorage.getItem('token');
        const res = await fetch(`${API_BASE}/projects/faculties`, {
          headers: { Authorization: 'Bearer ' + token },
        });
        if (res.ok) {
          const json = await res.json();
          facultiesList = Array.isArray(json.data) ? json.data : [];
        }
      } catch (e) {
        console.warn('Could not load faculties:', e);
      }
      return facultiesList;
    };

    const reloadProjects = async () => {
      const token = localStorage.getItem('token');
      const response = await fetch(`${API_BASE}/projects`, {
        headers: { Authorization: 'Bearer ' + token },
      });
      const data = await response.json();
      if (data.status === 'success') {
        allProjects = data.data || [];
        renderMainView();
      } else {
        const listEl = container.querySelector('#project-list-container');
        if (listEl) {
          listEl.innerHTML = '<p style="color:red; padding: 2rem;">Error loading projects: ' + escapeHtml(data.error || JSON.stringify(data)) + '</p>';
        }
      }
    };

    function showFacultyProjectsPopup(parentHost, faculty) {
      const projectsList = faculty.active_projects || [];
      const popupOverlay = document.createElement('div');
      popupOverlay.className = 'proj-modal-overlay';
      popupOverlay.style.zIndex = '1050';
      popupOverlay.innerHTML = `
        <div class="proj-modal" style="max-width: 440px; border-top: 4px solid var(--primary);">
          <div class="proj-modal-header">
            <h3>Active Projects — ${escapeHtml(faculty.name)}</h3>
            <button type="button" class="btn btn-sm btn-outline btn-close-popup">✕</button>
          </div>
          <div class="proj-modal-body" style="max-height:280px;">
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.75rem;">
              Email: <strong>${escapeHtml(faculty.email || 'faculty@rajagiri.edu')}</strong> | Department: <strong>${escapeHtml(faculty.department || 'Computer Applications')}</strong>
            </div>
            ${projectsList.length === 0 ? `
              <div style="text-align:center; padding:1.5rem; color:var(--text-muted); background:var(--bg-canvas-light, #f9fafb); border-radius:8px;">
                No active projects currently assigned to this faculty member.
              </div>
            ` : `
              <div style="display:flex; flex-direction:column; gap:0.6rem;">
                ${projectsList.map((p, idx) => `
                  <div style="padding:0.65rem 0.85rem; background:var(--bg-canvas-light, #f9fafb); border:1px solid var(--border-color); border-radius:8px;">
                    <div style="font-weight:700; color:var(--text-main); font-size:0.875rem;">${idx + 1}. ${escapeHtml(p.title)}</div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:0.25rem;">
                      <span style="font-size:0.75rem; color:var(--text-muted);">Type: ${escapeHtml(p.type || 'Web Application')}</span>
                      <span class="status-badge ${(p.status || 'in_progress').toLowerCase()}" style="font-size:0.65rem; padding:2px 8px;">
                        ${escapeHtml((p.status || 'in_progress').replace('_', ' ').toUpperCase())}
                      </span>
                    </div>
                  </div>
                `).join('')}
              </div>
            `}
          </div>
          <div class="proj-modal-footer">
            <button type="button" class="btn btn-sm btn-primary btn-close-popup">Close</button>
          </div>
        </div>
      `;
      popupOverlay.querySelectorAll('.btn-close-popup').forEach(b => b.addEventListener('click', () => popupOverlay.remove()));
      parentHost.appendChild(popupOverlay);
    }

    function setupFacultySearch(modalHost) {
      const searchInput = modalHost.querySelector('.faculty-search-input');
      const searchBtn = modalHost.querySelector('.btn-search-faculty');
      const clearBtn = modalHost.querySelector('.btn-clear-faculty-search');
      const countEl = modalHost.querySelector('.faculty-search-count');
      const items = modalHost.querySelectorAll('.faculty-item');
      const noResultsEl = modalHost.querySelector('.faculty-no-results');
      const noResultsQuery = modalHost.querySelector('.faculty-no-results-query');
      if (!searchInput) return;

      const doSearch = () => {
        const q = (searchInput.value || '').trim().toLowerCase();
        if (clearBtn) clearBtn.style.display = q ? 'block' : 'none';
        let visible = 0;
        items.forEach(item => {
          const text = item.getAttribute('data-search-text') || '';
          const match = !q || text.includes(q);
          item.style.display = match ? 'flex' : 'none';
          if (match) visible++;
        });
        if (noResultsEl) {
          noResultsEl.style.display = (visible === 0 && q) ? 'block' : 'none';
          if (noResultsQuery) noResultsQuery.textContent = searchInput.value.trim();
        }
        if (countEl) {
          countEl.textContent = q ? `${visible} of ${items.length} faculty` : '';
        }
      };

      searchInput.addEventListener('input', doSearch);
      searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          doSearch();
        }
      });
      searchBtn?.addEventListener('click', (e) => {
        e.preventDefault();
        doSearch();
        searchInput.focus();
      });
      clearBtn?.addEventListener('click', (e) => {
        e.preventDefault();
        searchInput.value = '';
        doSearch();
        searchInput.focus();
      });
    }

    function renderFacultySelectionList(faculties, radioName, defaultFacId, disabled) {
      return `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.35rem;">
          <label style="font-weight:600; font-size:0.875rem; margin:0; display:block;">${disabled ? 'Lead Faculty Options:' : 'Select Lead Faculty:'}</label>
          <span class="faculty-search-count" style="font-size:0.75rem; color:var(--text-muted); font-weight:500;"></span>
        </div>
        <div style="display:flex; gap:0.4rem; margin-bottom:0.5rem;">
          <div style="position:relative; flex:1;">
            <input type="text" class="faculty-search-input app-search-input" placeholder="Search faculty by name or department..." style="width:100%; box-sizing:border-box; padding:0.45rem 1.8rem 0.45rem 0.75rem; font-size:0.82rem;" />
            <button type="button" class="btn-clear-faculty-search" style="display:none; position:absolute; right:8px; top:50%; transform:translateY(-50%); background:none; border:none; color:#9ca3af; cursor:pointer; font-size:0.85rem;" title="Clear search">✕</button>
          </div>
          <button type="button" class="btn btn-sm btn-outline btn-search-faculty">Search</button>
        </div>
        <div class="faculty-selection-list" style="display:flex; flex-direction:column; gap:0.5rem; max-height:220px; overflow-y:auto; padding:0.35rem; border:1px solid var(--border-color, #d1d5db); border-radius:8px; background:var(--bg-canvas-light, #f9fafb);">
          <div class="faculty-no-results" style="display:none; text-align:center; padding:1.25rem 0.5rem; color:var(--text-muted); font-size:0.82rem; background:#ffffff; border-radius:6px; border:1px dashed #d1d5db;">
            No faculty members found matching "<span class="faculty-no-results-query"></span>"
          </div>
          ${faculties.map(f => {
            const projectsList = f.active_projects || [];
            const count = f.active_projects_count !== undefined ? f.active_projects_count : projectsList.length;
            const isSelected = String(f.id) === String(defaultFacId);
            const searchText = escapeHtml(`${f.name || ''} ${f.department || ''} ${f.email || ''}`.toLowerCase());
            return `
              <div class="faculty-item" data-search-text="${searchText}" style="display:flex; justify-content:space-between; align-items:center; padding:0.6rem 0.75rem; background:var(--surface-card, #ffffff); border:1px solid ${isSelected ? 'var(--primary)' : '#e5e7eb'}; border-radius:6px;">
                <label style="display:flex; align-items:center; gap:0.5rem; cursor:${disabled ? 'default' : 'pointer'}; flex:1; margin:0;">
                  <input type="radio" name="${radioName}" value="${escapeHtml(f.id)}" ${isSelected ? 'checked' : ''} ${disabled ? 'disabled' : ''} />
                  <div>
                    <div style="font-weight:600; color:var(--text-main); font-size:0.85rem;">${escapeHtml(f.name)}</div>
                    <div style="font-size:0.75rem; color:var(--text-muted);">${escapeHtml(f.department || 'Computer Applications')}</div>
                  </div>
                </label>
                <button type="button" class="btn btn-sm btn-outline btn-view-faculty-projects" data-id="${escapeHtml(f.id)}" title="Click to view assigned project names" style="font-size:0.74rem; padding:0.25rem 0.6rem;">
                  📊 ${count} Active Project${count === 1 ? '' : 's'}
                </button>
              </div>
            `;
          }).join('')}
        </div>
      `;
    }

    const getModalHost = () => {
      let host = document.getElementById('proj-viewport-modal-host');
      if (!host) {
        host = document.createElement('div');
        host.id = 'proj-viewport-modal-host';
        document.body.appendChild(host);
      }
      return host;
    };
    const clearModalHost = () => {
      const host = document.getElementById('proj-viewport-modal-host');
      if (host) host.innerHTML = '';
    };
    clearModalHost();

    async function showProposalModal(proposal) {
      const faculties = await loadFaculties();
      const modalHost = getModalHost();
      const defaultFacId = getPrimaryFacultyId(proposal) || (faculties[0] ? faculties[0].id : '');
      const readOnly = !canReviewProposals;
      const driveLink = proposal.drive_link || proposal.driveLink;

      modalHost.innerHTML = `
        <div class="proj-modal-overlay">
          <div class="proj-modal">
            <div class="proj-modal-header">
              <h3>${readOnly ? 'Proposal Details' : 'Review Proposal'}: ${escapeHtml(proposal.title)}</h3>
              <button type="button" class="btn btn-sm btn-outline btn-close-modal">✕</button>
            </div>
            <div class="proj-modal-body">
              <p style="margin:0 0 0.5rem; font-size:0.9rem;"><strong>Requirements / Scope:</strong> ${escapeHtml(proposal.requirements || proposal.deliverables || 'Project proposal awaiting review.')}</p>
              <p style="margin:0 0 1rem; font-size:0.85rem; color:var(--text-muted);">
                <strong>Source:</strong> ${escapeHtml(proposal.source_type || 'Direct')} (${escapeHtml(proposal.brought_by || proposal.client_name || 'Submission')}) |
                <strong>Client:</strong> ${escapeHtml(proposal.client_name || 'N/A')} |
                <strong>Est. Budget:</strong> ₹${formatMoney(proposal.budget)}
              </p>
              ${driveLink ? `
                <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:0.6rem 0.85rem; margin-bottom:1rem; display:flex; align-items:center; justify-content:space-between; gap:0.5rem;">
                  <span style="font-size:0.82rem; color:#1e40af; font-weight:600;">Proposal Documents / Drive Folder</span>
                  <a href="${escapeHtml(driveLink)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary" style="text-decoration:none;">Open Drive</a>
                </div>
              ` : ''}
              ${renderFacultySelectionList(faculties, 'proposal_faculty_choice', defaultFacId, readOnly)}
              <label style="font-weight:600; font-size:0.875rem; margin-top:0.85rem; display:block;">Review Notes / Remarks:</label>
              <textarea id="modal-review-notes" rows="2" placeholder="${readOnly ? 'Read-only mode' : 'Enter optional notes for the client and team...'}" ${readOnly ? 'disabled' : ''} style="width:100%; box-sizing:border-box; margin-top:0.35rem; padding:0.5rem; border-radius:6px; border:1px solid #d1d5db; font-family:inherit; ${readOnly ? 'background:#f3f4f6; cursor:not-allowed;' : ''}"></textarea>
            </div>
            <div class="proj-modal-footer">
              <button type="button" class="btn btn-sm btn-outline btn-open-full-detail" style="margin-right:auto;">Full Project Page →</button>
              ${readOnly ? `
                <span style="font-size: 0.82rem; color: var(--text-muted);">Read-only view</span>
                <button type="button" class="btn btn-sm btn-outline btn-close-modal">Close</button>
              ` : `
                <button type="button" class="btn btn-sm btn-outline btn-reject-prop" style="border-color:#dc2626; color:#dc2626;">Reject Proposal</button>
                <button type="button" class="btn btn-sm btn-primary btn-accept-prop">Accept & Approve</button>
              `}
            </div>
          </div>
        </div>
      `;

      setupFacultySearch(modalHost);
      modalHost.querySelectorAll('.btn-close-modal').forEach(b => b.addEventListener('click', () => { modalHost.innerHTML = ''; }));
      modalHost.querySelector('.btn-open-full-detail')?.addEventListener('click', () => {
        modalHost.innerHTML = '';
        router.push(`${basePath}/${proposal.id}`);
      });
      modalHost.querySelectorAll('.btn-view-faculty-projects').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const facId = e.currentTarget.getAttribute('data-id');
          const faculty = faculties.find(f => String(f.id) === String(facId));
          if (faculty) showFacultyProjectsPopup(modalHost, faculty);
        });
      });

      const submitProposalDecision = async (nextStatus) => {
        const selectedRadio = modalHost.querySelector('input[name="proposal_faculty_choice"]:checked');
        const facId = selectedRadio ? selectedRadio.value : null;
        const notes = modalHost.querySelector('#modal-review-notes')?.value || '';
        try {
          const token = localStorage.getItem('token');
          const res = await fetch(`${API_BASE}/projects/${proposal.id}/proposal-status`, {
            method: 'POST',
            headers: {
              Authorization: 'Bearer ' + token,
              'Content-Type': 'application/json',
            },
            body: JSON.stringify({
              status: nextStatus,
              faculty_id: nextStatus === 'accepted' && facId ? Number(facId) : null,
              notes,
            }),
          });
          const body = await res.json().catch(() => ({}));
          if (!res.ok) {
            throw new Error(body.error || body.message || 'Failed to update proposal status');
          }
          modalHost.innerHTML = '';
          await loadFaculties(true);
          await reloadProjects();
        } catch (err) {
          Swal.fire('Error', err.message || 'Failed to update proposal status', 'error');
        }
      };

      modalHost.querySelector('.btn-accept-prop')?.addEventListener('click', () => submitProposalDecision('accepted'));
      modalHost.querySelector('.btn-reject-prop')?.addEventListener('click', () => submitProposalDecision('rejected'));
    }

    async function showFacultyModal(project) {
      const faculties = await loadFaculties();
      const modalHost = getModalHost();
      const defaultFacId = getPrimaryFacultyId(project) || (faculties[0] ? faculties[0].id : '');

      modalHost.innerHTML = `
        <div class="proj-modal-overlay">
          <div class="proj-modal" style="max-width:520px;">
            <div class="proj-modal-header">
              <h3>Assign Faculty — ${escapeHtml(project.title)}</h3>
              <button type="button" class="btn btn-sm btn-outline btn-close-modal">✕</button>
            </div>
            <div class="proj-modal-body">
              <p style="margin:0 0 0.75rem; font-size:0.9rem;">Current Lead Faculty: <strong>${escapeHtml(getFacultyNames(project))}</strong></p>
              ${renderFacultySelectionList(faculties, 'project_faculty_choice', defaultFacId, !canAssignFaculty)}
            </div>
            <div class="proj-modal-footer">
              ${!canAssignFaculty ? `
                <span style="font-size: 0.82rem; color: var(--text-muted); margin-right: auto;">Read-only view</span>
                <button type="button" class="btn btn-sm btn-outline btn-close-modal">Close</button>
              ` : `
                <button type="button" class="btn btn-sm btn-outline btn-close-modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary btn-save-faculty">Save Assignment</button>
              `}
            </div>
          </div>
        </div>
      `;

      setupFacultySearch(modalHost);
      modalHost.querySelectorAll('.btn-close-modal').forEach(b => b.addEventListener('click', () => { modalHost.innerHTML = ''; }));
      modalHost.querySelectorAll('.btn-view-faculty-projects').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const facId = e.currentTarget.getAttribute('data-id');
          const faculty = faculties.find(f => String(f.id) === String(facId));
          if (faculty) showFacultyProjectsPopup(modalHost, faculty);
        });
      });

      modalHost.querySelector('.btn-save-faculty')?.addEventListener('click', async () => {
        const selectedRadio = modalHost.querySelector('input[name="project_faculty_choice"]:checked');
        const facId = selectedRadio ? selectedRadio.value : null;
        if (!facId) return;
        try {
          const token = localStorage.getItem('token');
          const res = await fetch(`${API_BASE}/projects/${project.id}/faculty`, {
            method: 'POST',
            headers: {
              Authorization: 'Bearer ' + token,
              'Content-Type': 'application/json',
            },
            body: JSON.stringify({ faculty_id: Number(facId) }),
          });
          const body = await res.json().catch(() => ({}));
          if (!res.ok) {
            throw new Error(body.error || body.message || 'Failed to assign faculty');
          }
          modalHost.innerHTML = '';
          await loadFaculties(true);
          await reloadProjects();
        } catch (err) {
          Swal.fire('Error', err.message || 'Failed to assign faculty', 'error');
        }
      });
    }

    async function handleStartProject(project) {
      try {
        const token = localStorage.getItem('token');
        const res = await fetch(`${API_BASE}/projects/${project.id}/start`, {
          method: 'POST',
          headers: {
            Authorization: 'Bearer ' + token,
            'Content-Type': 'application/json',
          },
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok) {
          throw new Error(body.error || body.message || 'Failed to start project');
        }
        await reloadProjects();
      } catch (err) {
        Swal.fire('Error', err.message || 'Failed to start project', 'error');
      }
    }

    async function showCoordinatorCreateModal() {
      const modalHost = getModalHost();

      modalHost.innerHTML = `
        <div class="proj-modal-overlay">
          <div class="proj-modal" style="max-width:680px;">
            <div class="proj-modal-header">
              <h3>Add New Project Proposal</h3>
              <button type="button" class="btn btn-sm btn-outline btn-close-modal">✕</button>
            </div>
            <form id="coord-create-project-form">
              <div class="proj-modal-body" style="max-height:70vh; overflow-y:auto;">
                <div style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:0.85rem;">
                  <div style="grid-column:span 2;">
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Project Title <span style="color:#dc2626;">*</span></label>
                    <input type="text" name="title" class="premium-input" placeholder="e.g. Smart Campus Portal" required />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Source <span style="color:#dc2626;">*</span></label>
                    <select name="source_type" id="coord-source-type" class="premium-input" required>
                      <option value="">Select source</option>
                      <option value="client">Client</option>
                      <option value="inhouse">In-house</option>
                      <option value="research">Research</option>
                    </select>
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Brought By</label>
                    <select name="brought_by" id="coord-brought-by" class="premium-input">
                      <option value="">Select source first</option>
                    </select>
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Client / Partner Name <span style="color:#dc2626;">*</span></label>
                    <input type="text" name="client_name" class="premium-input" placeholder="Organization or stakeholder" required />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Project Type</label>
                    <input type="text" name="project_type" class="premium-input" placeholder="e.g. Web Application, Research" />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Contact Email</label>
                    <input type="email" name="contact_email" class="premium-input" placeholder="client@example.com" />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Contact Phone</label>
                    <input type="text" name="contact_phone" class="premium-input" placeholder="+91 ..." />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Expected Timeline</label>
                    <input type="date" name="expected_timeline" class="premium-input" />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Budget (₹)</label>
                    <input type="number" name="budget" step="0.01" min="0" class="premium-input" placeholder="0.00" />
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Priority</label>
                    <select name="priority" class="premium-input">
                      <option value="normal" selected>Normal</option>
                      <option value="urgent">Urgent</option>
                    </select>
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Drive Link</label>
                    <input type="url" name="drive_link" class="premium-input" placeholder="https://drive.google.com/..." />
                  </div>
                  <div style="grid-column:span 2;">
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Requirements</label>
                    <textarea name="requirements" rows="3" class="premium-input" placeholder="Key project requirements and client expectations..."></textarea>
                  </div>
                  <div style="grid-column:span 2;">
                    <label style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:0.3rem;">Deliverables</label>
                    <textarea name="deliverables" rows="2" class="premium-input" placeholder="Expected final deliverables..."></textarea>
                  </div>
                </div>
                <p style="margin:0.75rem 0 0; font-size:0.78rem; color:var(--text-muted);">
                  Proposals created by Coordinator start in <strong>Proposed</strong> status for review.
                </p>
              </div>
              <div class="proj-modal-footer">
                <button type="button" class="btn btn-sm btn-outline btn-close-modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary" id="coord-submit-create-btn">Create Proposal</button>
              </div>
            </form>
          </div>
        </div>
      `;

      modalHost.querySelectorAll('.btn-close-modal').forEach(b => b.addEventListener('click', () => { modalHost.innerHTML = ''; }));

      const sourceSel = modalHost.querySelector('#coord-source-type');
      const broughtSel = modalHost.querySelector('#coord-brought-by');
      sourceSel?.addEventListener('change', () => {
        const val = sourceSel.value;
        const opts = val === 'client'
          ? ['Client', 'Coordinator', 'Director', 'Alumni', 'Faculty', 'Management']
          : (val ? ['Internal', 'Faculty', 'Coordinator', 'Director', 'Student'] : []);
        if (broughtSel) {
          broughtSel.innerHTML = opts.length
            ? `<option value="">Select brought by</option>${opts.map(o => `<option value="${escapeHtml(o)}">${escapeHtml(o)}</option>`).join('')}`
            : '<option value="">Select source first</option>';
        }
      });

      const form = modalHost.querySelector('#coord-create-project-form');
      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = modalHost.querySelector('#coord-submit-create-btn');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Creating...';
        }
        try {
          const fd = new FormData(form);
          const payload = {};
          for (const [k, v] of fd.entries()) {
            const trimmed = typeof v === 'string' ? v.trim() : v;
            if (trimmed !== '') payload[k] = trimmed;
          }
          payload.status = 'proposed';

          const token = localStorage.getItem('token');
          const res = await fetch(`${API_BASE}/projects`, {
            method: 'POST',
            headers: {
              Authorization: 'Bearer ' + token,
              'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
          });
          const body = await res.json().catch(() => ({}));
          if (!res.ok) {
            throw new Error(body.error || body.message || 'Failed to create project');
          }
          modalHost.innerHTML = '';
          Swal.fire({ icon: 'success', title: 'Proposal Created', timer: 1600, showConfirmButton: false });
          await reloadProjects();
        } catch (err) {
          Swal.fire('Error', err.message || 'Failed to create project', 'error');
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Create Proposal';
          }
        }
      });
    }

    container.innerHTML = `
      <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
        <div>
          <h1>${pageTitle}</h1>
          <p>${pageSubtitle}</p>
        </div>
        <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
          <div style="position: relative; width: 240px; max-width: 100%;">
            <input
              type="text"
              id="input-search-projects"
              class="app-search-input"
              placeholder="Search projects..."
              value="${escapeHtml(searchQuery)}"
            />
            ${searchQuery ? `<button type="button" id="btn-clear-search-projects" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; color:#9ca3af; font-size:13px;" title="Clear search">✕</button>` : ''}
          </div>
          ${showFilterSortControls ? `
            <select id="select-status-filter" class="premium-input" style="width:auto; min-width:130px; height:40px; padding:0 0.75rem; font-size:0.84rem;" title="Filter by status">
              <option value="all" ${statusFilter === 'all' ? 'selected' : ''}>All Statuses</option>
              <option value="in_progress" ${statusFilter === 'in_progress' ? 'selected' : ''}>In Progress</option>
              <option value="accepted" ${statusFilter === 'accepted' ? 'selected' : ''}>Accepted</option>
              <option value="proposed" ${statusFilter === 'proposed' ? 'selected' : ''}>Proposed</option>
              <option value="closed" ${statusFilter === 'closed' ? 'selected' : ''}>Closed / Completed</option>
            </select>
            <select id="select-sort-projects" class="premium-input" style="width:auto; min-width:130px; height:40px; padding:0 0.75rem; font-size:0.84rem;" title="Sort projects">
              <option value="default" ${sortBy === 'default' ? 'selected' : ''}>Default Order</option>
              <option value="priority" ${sortBy === 'priority' ? 'selected' : ''}>Urgent First</option>
              <option value="newest" ${sortBy === 'newest' ? 'selected' : ''}>Newest First</option>
              <option value="oldest" ${sortBy === 'oldest' ? 'selected' : ''}>Oldest First</option>
            </select>
          ` : ''}
          ${showOversightTabs ? '<div id="oversight-tabs-bar" class="proj-view-switcher"></div>' : ''}
          ${canCreateProject ? '<button class="btn btn-primary shadow-hover" id="btn-create-project" style="width: auto; padding: 0 1.25rem; height: 40px; font-size: 0.88rem; font-family: var(--font-family); display: inline-flex; align-items: center; gap: 0.4rem;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg><span>' + (isCoordinator ? 'Add New Project' : 'Create Project') + '</span></button>' : ''}
        </div>
      </div>
      ${showCoordinatorKpis ? '<div id="coordinator-kpi-strip" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:0.85rem; margin-bottom:1.15rem;"></div>' : ''}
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

    function renderProposalsTable(proposalsList) {
      if (proposalsList.length === 0) {
        return `
          <div class="card-panel" style="text-align:center; padding:3rem; background:var(--surface-card); border:1px solid var(--border-color); border-radius:12px;">
            <p style="margin:0; font-weight:600; color:var(--text-main);">No pending proposals!</p>
            <small style="color:var(--text-muted);">All project proposals have been reviewed.</small>
          </div>
        `;
      }

      return `
        <div class="project-table-container animate-fade-in" style="margin-top:0; background:var(--surface-card); border-radius:12px; border:1px solid var(--border-color); overflow-x:auto;">
          <table class="premium-table" style="width:100%; border-collapse:collapse;">
            <thead>
              <tr>
                <th>Proposal Title</th>
                <th>Source / Client</th>
                <th>Submitted</th>
                <th>Est. Budget</th>
                <th>Timeline</th>
                <th>Priority</th>
                <th style="text-align:right;">Action</th>
              </tr>
            </thead>
            <tbody>
              ${proposalsList.map(p => `
                <tr class="project-row-clickable proposal-row" data-project-id="${p.id}">
                  <td>
                    <strong>${escapeHtml(p.title || 'Untitled Proposal')}</strong><br>
                    <small style="color:var(--text-muted);">${escapeHtml(p.project_type || 'General')}</small>
                  </td>
                  <td>
                    ${escapeHtml(p.client_name || 'Client')}<br>
                    <small style="color:var(--text-muted);">${escapeHtml(p.source_type || 'Direct')} (${escapeHtml(p.brought_by || 'Submission')})</small>
                  </td>
                  <td>${p.created_at ? escapeHtml(String(p.created_at).slice(0, 10)) : 'Recent'}</td>
                  <td>₹${formatMoney(p.budget)}</td>
                  <td>${escapeHtml(p.expected_timeline ? String(p.expected_timeline).slice(0, 10) : 'Flexible')}</td>
                  <td>
                    <span class="status-badge ${(p.priority || '').toLowerCase() === 'urgent' ? 'rejected' : 'in_progress'}">
                      ${escapeHtml((p.priority || 'NORMAL').toUpperCase())}
                    </span>
                  </td>
                  <td style="text-align:right; white-space:nowrap;">
                    <div style="display:inline-flex; gap:0.4rem; align-items:center;">
                      <button type="button" class="btn btn-sm btn-primary btn-open-review" data-id="${p.id}">
                        ${canReviewProposals ? 'Review & Decide' : 'View Details'}
                      </button>
                      <button type="button" class="btn btn-sm btn-outline btn-view-project" data-id="${p.id}">Open Page</button>
                    </div>
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    function renderActiveTable(activeList) {
      if (activeList.length === 0) {
        return `
          <div class="card-panel" style="text-align:center; padding:3rem; background:var(--surface-card); border:1px solid var(--border-color); border-radius:12px;">
            <p style="color:var(--text-muted); margin:0;">${searchQuery ? `No active projects match "${escapeHtml(searchQuery)}".` : 'No active projects right now.'}</p>
          </div>
        `;
      }

      return `
        <div class="project-table-container animate-fade-in" style="margin-top:0; background:var(--surface-card); border-radius:12px; border:1px solid var(--border-color); overflow-x:auto;">
          <table class="premium-table" style="width:100%; border-collapse:collapse;">
            <thead>
              <tr>
                <th>Project ID & Title</th>
                <th>Client</th>
                <th>Status</th>
                <th>Faculty Lead</th>
                <th>Assigned Students</th>
                <th>Progress</th>
                <th>Budget / Spent</th>
                <th style="text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody>
              ${activeList.map(p => {
                const st = (p.status || 'in_progress').toLowerCase();
                const progress = computeProgress(p);
                const students = Array.isArray(p.students) ? p.students : [];
                return `
                  <tr class="project-row-clickable" data-project-id="${p.id}" title="Click to open ${escapeHtml(p.title)}">
                    <td>
                      <strong>${escapeHtml(p.title || 'Untitled Project')}</strong><br>
                      <small style="color:var(--text-muted);">${formatProjCode(p.id)} • ${escapeHtml(p.project_type || 'Web')}</small>
                    </td>
                    <td>${escapeHtml(p.client_name || 'N/A')}</td>
                    <td>
                      <span class="status-badge ${st === 'accepted' ? 'accepted' : 'in_progress'}">
                        ${st === 'accepted' ? 'Accepted' : 'In Progress'}
                      </span>
                    </td>
                    <td><strong>${escapeHtml(getFacultyNames(p))}</strong></td>
                    <td>
                      ${students.length === 0
                        ? '<small style="color:var(--text-muted);">None</small>'
                        : students.map(s => `<span class="proj-track-badge ${getStudentTrack(s).toLowerCase()}">${escapeHtml(s.name)} (${escapeHtml(getStudentTrack(s))})</span>`).join('')}
                    </td>
                    <td>
                      <div class="proj-progress-bar-bg">
                        <div class="proj-progress-bar-fill" style="width:${progress}%"></div>
                      </div>
                      <strong>${progress}%</strong>
                    </td>
                    <td>₹${formatMoney(p.spent || 0)} / ₹${formatMoney(p.budget)}</td>
                    <td style="text-align:right; white-space:nowrap;">
                      <div style="display:inline-flex; gap:0.4rem; align-items:center; flex-wrap:wrap; justify-content:flex-end;">
                        ${p.drive_link ? `
                          <a href="${escapeHtml(p.drive_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline" style="text-decoration:none; color:#2563eb; border-color:#93c5fd;" onclick="event.stopPropagation();">Drive</a>
                        ` : ''}
                        ${st === 'accepted' && canStartProjects ? `
                          <button type="button" class="btn btn-sm btn-primary btn-start-project" data-id="${p.id}">Start Project</button>
                        ` : ''}
                        ${isDirector ? `
                          <button type="button" class="btn btn-sm btn-outline" disabled style="opacity:0.5; cursor:not-allowed;" title="Director has read-only access to faculty assignment">Reassign Faculty</button>
                        ` : (canAssignFaculty ? `
                          <button type="button" class="btn btn-sm btn-outline btn-assign-faculty" data-id="${p.id}">Reassign Faculty</button>
                        ` : '')}
                        <button type="button" class="btn btn-sm btn-primary btn-view-project" data-id="${p.id}">View</button>
                      </div>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    function renderAllTable(listToRender) {
      if (listToRender.length === 0) {
        return `
          <div class="card-panel" style="text-align: center; padding: 3rem; background: var(--surface-card); border: 1px solid var(--border-color); border-radius: 12px;">
            <p style="color: var(--text-muted); font-size: 1.05rem; margin: 0;">
              ${searchQuery ? `No projects found matching "${escapeHtml(searchQuery)}".` : 'No projects found.'}
            </p>
          </div>
        `;
      }

      return `
        <div class="project-table-container animate-fade-in" style="margin-top: 0; background: var(--surface-card); border-radius: 12px; border: 1px solid var(--border-color, var(--border-subtle)); overflow-x: auto;">
          <table class="premium-table" style="width: 100%; border-collapse: collapse;">
            <thead>
              <tr>
                <th>ID & Title</th>
                <th>Client</th>
                <th>Type</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Faculty Lead</th>
                <th>Progress</th>
                <th>Budget</th>
                <th>Drive</th>
                <th style="text-align: right;">Action</th>
              </tr>
            </thead>
            <tbody>
              ${listToRender.map(p => {
                const pStatus = (p.status || 'active').toLowerCase();
                const priority = (p.priority || 'normal').toLowerCase();
                const progress = computeProgress(p);
                return `
                  <tr class="project-row-clickable" data-project-id="${p.id}">
                    <td>
                      <strong>${escapeHtml(p.title)}</strong><br>
                      <small style="color:var(--text-muted);">${formatProjCode(p.id)}</small>
                    </td>
                    <td>${escapeHtml(p.client_name || 'N/A')}</td>
                    <td><span style="color: var(--text-muted); font-size: 0.9rem;">${escapeHtml(p.project_type || 'N/A')}</span></td>
                    <td>
                      <span class="status-badge ${priority === 'urgent' ? 'rejected' : 'in_progress'}" style="font-size:0.72rem;">
                        ${escapeHtml(priority.toUpperCase())}
                      </span>
                    </td>
                    <td><span class="status-badge ${pStatus.replace(' ', '_')}">${escapeHtml((p.status || 'active').replace('_', ' '))}</span></td>
                    <td>${escapeHtml(getFacultyNames(p))}</td>
                    <td><strong>${progress}%</strong></td>
                    <td>₹${formatMoney(p.budget)}</td>
                    <td>
                      ${p.drive_link ? `
                        <a href="${escapeHtml(p.drive_link)}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline" style="text-decoration:none; color:#2563eb; border-color:#93c5fd;" onclick="event.stopPropagation();">Drive</a>
                      ` : '<span style="color:var(--text-muted); font-size:0.8rem;">—</span>'}
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                      <div style="display:inline-flex; gap:0.4rem; align-items:center; justify-content:flex-end;">
                        ${pStatus === 'accepted' && canStartProjects ? `<button type="button" class="btn btn-sm btn-primary btn-start-project" data-id="${p.id}">Start Project</button>` : ''}
                        <button type="button" class="btn btn-sm btn-primary shadow-hover btn-view-project" data-id="${p.id}">View</button>
                      </div>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    function renderMainView() {
      const listContainer = container.querySelector('#project-list-container');
      if (!listContainer) return;

      const proposalsList = allProjects.filter(p => ['proposed', 'pending'].includes((p.status || '').toLowerCase()));
      const activeList = allProjects.filter(p => ['in_progress', 'accepted', 'active'].includes((p.status || '').toLowerCase()));

      const tabsBar = container.querySelector('#oversight-tabs-bar');
      if (tabsBar && showOversightTabs) {
        tabsBar.innerHTML = `
          <button type="button" class="proj-switcher-btn ${currentTab === 'proposals' ? 'active' : ''}" data-tab="proposals">
            Pending Proposals (${proposalsList.length})
          </button>
          <button type="button" class="proj-switcher-btn ${currentTab === 'active' ? 'active' : ''}" data-tab="active">
            Active Projects (${activeList.length})
          </button>
          <button type="button" class="proj-switcher-btn ${currentTab === 'all' ? 'active' : ''}" data-tab="all">
            All Projects (${allProjects.length})
          </button>
        `;
        tabsBar.querySelectorAll('.proj-switcher-btn').forEach(btn => {
          btn.addEventListener('click', () => {
            currentTab = btn.getAttribute('data-tab');
            syncUrl();
            renderMainView();
          });
        });
      }

      const q = searchQuery.trim().toLowerCase();
      const applyFiltersAndSort = (list) => {
        let out = list;
        if (q) {
          out = out.filter(p =>
            (p.title || '').toLowerCase().includes(q) ||
            formatProjCode(p.id).toLowerCase().includes(q) ||
            (p.client_name || '').toLowerCase().includes(q) ||
            getFacultyNames(p).toLowerCase().includes(q) ||
            (p.project_type || '').toLowerCase().includes(q) ||
            (p.status || '').toLowerCase().includes(q) ||
            (p.priority || '').toLowerCase().includes(q)
          );
        }
        if (statusFilter !== 'all') {
          out = out.filter(p => {
            const st = (p.status || '').toLowerCase();
            if (statusFilter === 'closed') return ['closed', 'completed'].includes(st);
            return st === statusFilter;
          });
        }
        if (sortBy === 'priority') {
          out = [...out].sort((a, b) => {
            const pa = (a.priority || '').toLowerCase() === 'urgent' ? 0 : 1;
            const pb = (b.priority || '').toLowerCase() === 'urgent' ? 0 : 1;
            if (pa !== pb) return pa - pb;
            return (Number(b.id) || 0) - (Number(a.id) || 0);
          });
        } else if (sortBy === 'newest') {
          out = [...out].sort((a, b) => (Number(b.id) || 0) - (Number(a.id) || 0));
        } else if (sortBy === 'oldest') {
          out = [...out].sort((a, b) => (Number(a.id) || 0) - (Number(b.id) || 0));
        }
        return out;
      };

      const filteredAll = applyFiltersAndSort(allProjects);
      const kpiStrip = container.querySelector('#coordinator-kpi-strip');
      if (kpiStrip && showCoordinatorKpis) {
        const totalCount = filteredAll.length;
        const inProgressCount = filteredAll.filter(p => (p.status || '').toLowerCase() === 'in_progress').length;
        const urgentCount = filteredAll.filter(p => (p.priority || '').toLowerCase() === 'urgent').length;
        const avgProgress = totalCount > 0
          ? Math.round(filteredAll.reduce((sum, p) => sum + computeProgress(p), 0) / totalCount)
          : 0;
        const cardStyle = 'background:var(--surface-card); border:1px solid var(--border-color); border-radius:12px; padding:0.9rem 1rem;';
        kpiStrip.innerHTML = `
          <div style="${cardStyle}">
            <div style="font-size:0.74rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Total Projects</div>
            <div style="font-size:1.45rem; font-weight:800; color:var(--text-main); margin-top:0.2rem;">${totalCount}</div>
          </div>
          <div style="${cardStyle}">
            <div style="font-size:0.74rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">In Progress</div>
            <div style="font-size:1.45rem; font-weight:800; color:#2563eb; margin-top:0.2rem;">${inProgressCount}</div>
          </div>
          <div style="${cardStyle}">
            <div style="font-size:0.74rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Urgent</div>
            <div style="font-size:1.45rem; font-weight:800; color:#dc2626; margin-top:0.2rem;">${urgentCount}</div>
          </div>
          <div style="${cardStyle}">
            <div style="font-size:0.74rem; color:var(--text-muted); font-weight:700; text-transform:uppercase;">Average Progress</div>
            <div style="font-size:1.45rem; font-weight:800; color:#059669; margin-top:0.2rem;">${avgProgress}%</div>
          </div>
        `;
      }

      if (!showOversightTabs) {
        listContainer.innerHTML = renderAllTable(filteredAll);
      } else if (currentTab === 'proposals') {
        listContainer.innerHTML = renderProposalsTable(applyFiltersAndSort(proposalsList));
      } else if (currentTab === 'active') {
        listContainer.innerHTML = renderActiveTable(applyFiltersAndSort(activeList));
      } else {
        listContainer.innerHTML = renderAllTable(filteredAll);
      }

      listContainer.querySelectorAll('.btn-open-review').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          const proj = allProjects.find(p => String(p.id) === String(id));
          if (proj) showProposalModal(proj);
        });
      });

      listContainer.querySelectorAll('.btn-assign-faculty').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          const proj = allProjects.find(p => String(p.id) === String(id));
          if (proj) showFacultyModal(proj);
        });
      });

      listContainer.querySelectorAll('.btn-start-project').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          const proj = allProjects.find(p => String(p.id) === String(id));
          if (proj) handleStartProject(proj);
        });
      });

      listContainer.querySelectorAll('.btn-view-project').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          router.push(`${basePath}/${id}`);
        });
      });

      listContainer.querySelectorAll('.project-row-clickable').forEach(row => {
        row.addEventListener('click', (e) => {
          if (e.target.closest('button') || e.target.closest('a')) return;
          const id = row.getAttribute('data-project-id');
          if (row.classList.contains('proposal-row')) {
            const proj = allProjects.find(p => String(p.id) === String(id));
            if (proj) showProposalModal(proj);
            return;
          }
          router.push(`${basePath}/${id}`);
        });
      });
    }

    const searchInput = container.querySelector('#input-search-projects');
    if (searchInput) {
      searchInput.addEventListener('input', (e) => {
        searchQuery = e.target.value;
        syncUrl();
        renderMainView();
      });
    }

    container.querySelector('#btn-clear-search-projects')?.addEventListener('click', () => {
      searchQuery = '';
      if (searchInput) searchInput.value = '';
      syncUrl();
      renderMainView();
    });

    container.querySelector('#select-status-filter')?.addEventListener('change', (e) => {
      statusFilter = e.target.value;
      renderMainView();
    });

    container.querySelector('#select-sort-projects')?.addEventListener('change', (e) => {
      sortBy = e.target.value;
      renderMainView();
    });

    const createBtn = container.querySelector('#btn-create-project');
    if (createBtn) {
      createBtn.addEventListener('click', () => {
        if (isCoordinator) {
          showCoordinatorCreateModal();
        } else {
          router.push(basePath + '/create');
        }
      });
    }

    try {
      await reloadProjects();
    } catch (e) {
      console.error(e);
      container.querySelector('#project-list-container').innerHTML =
        '<p style="color:red; padding: 2rem;">Failed to load projects: ' + escapeHtml(e.message) + '</p>';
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
