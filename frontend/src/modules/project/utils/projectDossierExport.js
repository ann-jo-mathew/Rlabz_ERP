import html2pdf from 'html2pdf.js';
import Swal from 'sweetalert2';

const STATUS_MAP = {
  completed: 'Completed',
  closed: 'Completed',
  in_progress: 'In Progress',
  ongoing: 'In Progress',
  rework: 'Rework',
  blocked: 'Blocked',
  todo: 'Todo',
  not_started: 'Todo',
  proposed: 'Proposed',
  accepted: 'In Progress',
};

function formatRoleDisplay(rawRole) {
  const r = String(rawRole || 'developer').toLowerCase();
  if (r === 'project_lead' || r === 'team_lead' || r === 'lead') return 'Project Lead';
  if (r === 'developer' || r === 'dev') return 'Developer';
  if (r === 'designer' || r === 'ui/ux') return 'UI/UX Designer';
  if (r === 'qa' || r === 'tester') return 'QA / Tester';
  return String(rawRole || 'Member')
    .replace(/[_-]+/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase());
}

function capitalizeWord(val, fallback = 'Student') {
  if (!val) return fallback;
  const s = String(val);
  return s.charAt(0).toUpperCase() + s.slice(1);
}

/**
 * Normalize a Project payload from `/api/projects` or `/api/projects/{id}`
 * into a unified structure for cards, history ledger, and PDF/CSV dossier exports.
 */
export function normalizeProjectForView(project, currentUser) {
  const userId = currentUser?.id;
  const userNameLower = (currentUser?.name || '').toLowerCase();

  const facultyNames = Array.isArray(project.faculty) && project.faculty.length > 0
    ? project.faculty.map((f) => f.name).filter(Boolean).join(', ')
    : (project.faculty_name || 'Unassigned');

  const rawStudents = Array.isArray(project.students) ? project.students : [];
  const membersMap = new Map();

  rawStudents.forEach((s) => {
    const rawRole = s.pivot?.role || 'developer';
    const isLead = ['project_lead', 'team_lead', 'lead'].includes(String(rawRole).toLowerCase());
    const isMe = (userId && Number(s.id) === Number(userId)) ||
      (userNameLower && (s.name || '').toLowerCase() === userNameLower);
    const desig = s.student_profile?.designation || s.studentProfile?.designation || s.designation || 'Student';
    membersMap.set(Number(s.id), {
      id: s.id,
      name: s.name || 'Student',
      email: s.email || '',
      designation: capitalizeWord(desig, 'Student'),
      role: rawRole,
      roleDisplay: formatRoleDisplay(rawRole),
      isTeamLead: isLead,
      isCurrentUser: Boolean(isMe),
    });
  });

  // Also include students assigned via modules who may not have a project_student row
  const rawModules = Array.isArray(project.modules) ? project.modules : [];
  rawModules.forEach((m) => {
    (m.students || []).forEach((s) => {
      if (!membersMap.has(Number(s.id))) {
        const isMe = (userId && Number(s.id) === Number(userId)) ||
          (userNameLower && (s.name || '').toLowerCase() === userNameLower);
        const desig = s.student_profile?.designation || s.studentProfile?.designation || 'Student';
        membersMap.set(Number(s.id), {
          id: s.id,
          name: s.name || 'Student',
          email: s.email || '',
          designation: capitalizeWord(desig, 'Student'),
          role: 'developer',
          roleDisplay: 'Developer',
          isTeamLead: false,
          isCurrentUser: Boolean(isMe),
        });
      }
    });
  });

  const membersList = Array.from(membersMap.values());
  const myMember = membersList.find((m) => m.isCurrentUser);

  const modulesList = rawModules.map((m) => {
    const mTasks = (m.tasks || []).map((t) => {
      const assigneeName = t.assignee?.name || (typeof t.assignee === 'string' ? t.assignee : null) || 'Unassigned';
      const isMy = (userId && Number(t.assigned_to) === Number(userId)) ||
        (userNameLower && assigneeName.toLowerCase() === userNameLower);
      const tStatusRaw = String(t.status || 'todo').toLowerCase();
      return {
        id: t.id,
        title: t.title || t.name || 'Task',
        description: t.description || '',
        assignedTo: t.assigned_to,
        assignee: assigneeName,
        isMyTask: Boolean(isMy),
        statusRaw: tStatusRaw,
        status: STATUS_MAP[tStatusRaw] || capitalizeWord(tStatusRaw, 'Todo'),
        weight: t.weight || 1,
        branchName: t.branch_name || '',
        branchUrl: t.branch_url || '',
        githubPrUrl: t.github_pr_url || '',
      };
    });

    const mStatusRaw = String(m.status || 'not_started').toLowerCase();
    const completedMTasks = mTasks.filter((t) => t.status === 'Completed').length;
    return {
      id: m.id,
      name: m.module_name || m.name || 'Module',
      description: m.description || '',
      documentPath: m.document_path || '',
      statusRaw: mStatusRaw,
      status: STATUS_MAP[mStatusRaw] || capitalizeWord(mStatusRaw, 'Todo'),
      tasks: mTasks,
      tasksCount: mTasks.length,
      completedTasksCount: completedMTasks,
    };
  });

  const allTasks = modulesList.flatMap((m) => m.tasks);
  const totalTasksCount = allTasks.length;
  const completedTasksCount = allTasks.filter((t) => t.status === 'Completed').length;

  const pStatusRaw = String(project.status || 'in_progress').toLowerCase();
  const displayStatus = (pStatusRaw === 'closed' || pStatusRaw === 'completed')
    ? 'Completed'
    : (pStatusRaw === 'proposed' ? 'Proposed' : 'In Progress');

  let progress = 0;
  if (displayStatus === 'Completed') {
    progress = 100;
  } else if (totalTasksCount > 0) {
    progress = Math.round((completedTasksCount / totalTasksCount) * 100);
  }

  let timeline = 'Active Session';
  const targetDateVal = project.expected_timeline || project.end_date;
  if (targetDateVal) {
    const d = new Date(targetDateVal);
    if (!Number.isNaN(d.getTime())) {
      timeline = d.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
    }
  }

  const wlSummary = project.work_logs_summary || { total_hours: 0, approved_hours: 0, entries: [] };
  const studentTrack = project.student_designation || currentUser?.designation || myMember?.designation || 'Active Scholar';

  return {
    id: project.id,
    title: project.title || 'Project',
    status: displayStatus,
    statusRaw: pStatusRaw,
    faculty: facultyNames,
    timeline,
    designation: capitalizeWord(studentTrack, 'Active Scholar'),
    description: project.deliverables || project.requirements || project.description || 'No description provided.',
    clientInfo: project.client_name || 'RLabZ Academic ERP',
    progress,
    membersList,
    modulesList,
    totalTasksCount,
    completedTasksCount,
    myRole: myMember?.roleDisplay || 'Member',
    isLead: Boolean(myMember?.isTeamLead),
    loggedHours: Number(wlSummary.total_hours || 0),
    approvedHours: Number(wlSummary.approved_hours || 0),
    workLogEntries: Array.isArray(wlSummary.entries) ? wlSummary.entries : [],
  };
}

export async function exportProjectHistoryToPDF(rawProjects, currentUser, scopeTitle = 'Complete Lifetime Project History') {
  const normalized = (rawProjects || []).map((p) => normalizeProjectForView(p, currentUser));
  if (normalized.length === 0) {
    Swal.fire({ icon: 'info', title: 'No Projects Found', text: 'There are no project records in this scope to export.' });
    return;
  }

  const user = currentUser || {};
  const studentName = user.name || user.username || 'Student';
  const designation = capitalizeWord(user.designation || normalized[0]?.designation, 'Student');
  const studentEmail = user.email || '';

  const totalEffort = normalized.reduce((acc, p) => acc + p.loggedHours, 0);
  const completedCount = normalized.filter((p) => p.status === 'Completed').length;
  const leadCount = normalized.filter((p) => p.isLead).length;
  const totalTasksSum = normalized.reduce((acc, p) => acc + p.totalTasksCount, 0);

  const reportContainer = document.createElement('div');
  reportContainer.style.padding = '24px 28px';
  reportContainer.style.background = '#ffffff';
  reportContainer.style.color = '#0f172a';
  reportContainer.style.fontFamily = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';

  const projectsHtml = normalized.map((p, pIdx) => {
    const moduleNames = p.modulesList.map((m) => m.name).filter(Boolean);
    const allTasks = [];
    p.modulesList.forEach((m) => {
      m.tasks.forEach((t) => {
        allTasks.push({
          code: `TSK-${t.id || '01'}`,
          title: t.title,
          moduleName: m.name,
          assignee: t.assignee || studentName,
          status: t.status,
        });
      });
    });

    if (allTasks.length === 0) {
      allTasks.push({
        code: `TSK-${p.id || '01'}`,
        title: p.description || 'Full-cycle system development and integration',
        moduleName: moduleNames[0] || 'Core Sprint Deliverable',
        assignee: studentName,
        status: p.status,
      });
    }

    const completedTasksCount = allTasks.filter((t) => t.status === 'Completed').length;

    const pdfModulesBadgesHtml = p.modulesList.length > 0
      ? p.modulesList.map((mObj) => {
          const isDone = mObj.status === 'Completed';
          return `
            <span style="display: inline-flex; align-items: center; gap: 4px; background: #ffffff; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px; font-size: 9px; font-weight: 600; color: #1e293b;">
              <span>📦 ${mObj.name}</span>
              <span style="font-size: 8px; font-weight: 800; padding: 1px 4px; border-radius: 3px; ${isDone ? 'background: #dcfce7; color: #166534;' : 'background: #e0f2fe; color: #0369a1;'}">
                ${isDone ? '✓ Completed' : '● Active'}
              </span>
            </span>
          `;
        }).join(' ')
      : '<span style="font-size: 9px; color: #64748b; font-style: italic;">No specific sprint modules listed</span>';

    const pdfTasksRowsHtml = allTasks.map((t, idx) => {
      const isDone = t.status === 'Completed';
      return `
        <tr style="background: ${idx % 2 === 0 ? '#ffffff' : '#f8fafc'}; border-bottom: 1px solid #e2e8f0;">
          <td style="padding: 5px 8px; font-size: 9px; font-weight: 700; color: #0f172a; width: 44%;">
            <div>▪ ${t.title}</div>
            <div style="font-size: 8px; color: #64748b; font-family: monospace;">${t.code}</div>
          </td>
          <td style="padding: 5px 8px; font-size: 8.5px; color: #0284c7; font-weight: 600; width: 26%;">${t.moduleName}</td>
          <td style="padding: 5px 8px; font-size: 8.5px; text-align: center; width: 15%; color: #334155; font-weight: 600;">${t.assignee}</td>
          <td style="padding: 5px 8px; font-size: 8px; text-align: center; width: 15%;">
            <span style="display: inline-block; padding: 2px 6px; border-radius: 4px; font-weight: 800; ${isDone ? 'background: #dcfce7; color: #166534;' : 'background: #e0f2fe; color: #0369a1;'}">
              ${isDone ? 'COMPLETED' : t.status.toUpperCase()}
            </span>
          </td>
        </tr>
      `;
    }).join('');

    const workLogsRowsHtml = p.workLogEntries.map((l, lIdx) => `
      <tr style="background: ${lIdx % 2 === 0 ? '#ffffff' : '#f8fafc'}; border-bottom: 1px solid #e2e8f0;">
        <td style="padding: 4px 6px; font-size: 8.5px; font-weight: 600; color: #475569; width: 15%;">${l.work_date || '—'}</td>
        <td style="padding: 4px 6px; font-size: 8.5px; font-weight: 700; color: #0284c7; width: 25%;">${l.task_title || 'Development Task'}</td>
        <td style="padding: 4px 6px; font-size: 8.5px; color: #334155; line-height: 1.2; width: 40%;">${l.description || 'Sprint implementation & module coding'}</td>
        <td style="padding: 4px 6px; font-size: 8.5px; font-weight: 700; text-align: center; width: 10%; color: #059669;">${Number(l.hours_worked || 0).toFixed(1)}h</td>
        <td style="padding: 4px 6px; font-size: 7.5px; text-align: center; width: 10%;">
          <span style="font-weight: 700; color: ${String(l.approval_status || '').toLowerCase() === 'approved' ? '#166534' : '#92400e'};">
            ${String(l.approval_status || 'PENDING').toUpperCase()}
          </span>
        </td>
      </tr>
    `).join('');

    return `
      <div class="pdf-project-card ${pIdx > 0 ? 'pdf-page-break-before' : ''}" style="border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px; background: #ffffff; ${pIdx > 0 ? 'page-break-before: always; margin-top: 20px;' : ''} page-break-inside: avoid;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; margin-bottom: 10px;">
          <div style="display: flex; align-items: center; gap: 8px;">
            <span style="background: #0284c7; color: #ffffff; font-size: 9px; font-weight: 800; padding: 2px 7px; border-radius: 4px;">PROJECT RECORD #${pIdx + 1}</span>
            <span style="font-size: 10.5px; font-weight: 800; color: #0f172a;">Academic Track Dossier</span>
          </div>
          <span style="display: inline-block; font-size: 9px; font-weight: 800; padding: 2px 8px; border-radius: 4px; ${p.status === 'Completed' ? 'background: #dcfce7; color: #166534;' : 'background: #fef3c7; color: #92400e;'}">
            ${p.status === 'Completed' ? '✓ COMPLETED' : '● IN PROGRESS'} (${p.progress}%)
          </span>
        </div>

        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; margin-bottom: 10px; font-size: 9.5px;">
          <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; align-items: center;">
            <div style="font-weight: 800; color: #475569; text-transform: uppercase; font-size: 8.5px;">👤 Name</div>
            <div style="display: flex; align-items: center; gap: 8px;">
              <span style="font-weight: 800; color: #0f172a; font-size: 11px;">${studentName}</span>
              <span style="background: #e0f2fe; color: #0369a1; padding: 1px 6px; border-radius: 4px; font-size: 8px; font-weight: 700; border: 1px solid #bae6fd;">${designation}</span>
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; align-items: center;">
            <div style="font-weight: 800; color: #475569; text-transform: uppercase; font-size: 8.5px;">📦 Project</div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
              <span style="font-weight: 800; color: #0f172a; font-size: 11.5px;">${p.title}</span>
              <span style="background: #f1f5f9; color: #475569; padding: 1px 6px; border-radius: 4px; font-size: 8px; font-weight: 700; border: 1px solid #e2e8f0;">Track: ${p.designation}</span>
              <span style="color: #0284c7; font-size: 8.5px; font-weight: 700;">⏱ ${p.timeline}</span>
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; align-items: center;">
            <div style="font-weight: 800; color: #475569; text-transform: uppercase; font-size: 8.5px;">★ Role</div>
            <div style="display: flex; align-items: center; gap: 8px;">
              <span style="font-weight: 800; padding: 2px 7px; border-radius: 4px; font-size: 8.5px; ${p.isLead ? 'background: #fef3c7; color: #92400e; border: 1px solid #fde68a;' : 'background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;'}">
                ${p.isLead ? '★ ' : ''}${p.myRole}
              </span>
              <span style="color: #64748b; font-size: 8.5px; font-weight: 600;">
                ${p.isLead ? 'Sprint Lead & Technical Oversight' : 'Core Module Engineer & Development'}
              </span>
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; align-items: center;">
            <div style="font-weight: 800; color: #475569; text-transform: uppercase; font-size: 8.5px;">🧩 Module</div>
            <div style="display: flex; flex-wrap: wrap; gap: 5px;">${pdfModulesBadgesHtml}</div>
          </div>

          <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px; padding: 5px 0; align-items: flex-start;">
            <div style="font-weight: 800; color: #475569; text-transform: uppercase; font-size: 8.5px; padding-top: 2px;">👥 Worked Under - Task</div>
            <div>
              <div style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 5px; padding: 5px 8px; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <span style="font-size: 8px; color: #64748b; font-weight: 700; text-transform: uppercase;">Worked Under:</span>
                  <strong style="color: #0f172a; font-size: 10px; margin-left: 4px;">${p.faculty}</strong>
                  <span style="font-size: 7.5px; color: #0284c7; background: #e0f2fe; padding: 1px 5px; border-radius: 3px; font-weight: 700; margin-left: 5px;">Faculty Project Guide</span>
                </div>
                <span style="font-size: 8px; color: #64748b; font-weight: 700;">${allTasks.length} Assigned Task${allTasks.length === 1 ? '' : 's'}</span>
              </div>
              <table style="width: 100%; border-collapse: collapse; font-size: 8.5px; background: #ffffff; border: 1px solid #cbd5e1;">
                <thead>
                  <tr style="background: #0f172a; color: #ffffff; text-align: left; font-size: 8px; text-transform: uppercase;">
                    <th style="padding: 4px 6px; width: 44%;">Task Title &amp; Scope</th>
                    <th style="padding: 4px 6px; width: 26%;">Assigned Module</th>
                    <th style="padding: 4px 6px; text-align: center; width: 15%;">Assignee</th>
                    <th style="padding: 4px 6px; text-align: center; width: 15%;">Status</th>
                  </tr>
                </thead>
                <tbody>${pdfTasksRowsHtml}</tbody>
              </table>
            </div>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 5px; padding: 6px 8px; margin-bottom: 8px; font-size: 8.5px;">
          <div>
            <div style="color: #64748b; font-size: 7.5px; text-transform: uppercase; font-weight: 700;">Task Completion</div>
            <div style="font-weight: 800; color: #0284c7; margin-top: 1px;">${completedTasksCount} of ${allTasks.length} Tasks (${p.progress}%)</div>
          </div>
          <div>
            <div style="color: #64748b; font-size: 7.5px; text-transform: uppercase; font-weight: 700;">Effort Logged</div>
            <div style="font-weight: 800; color: #059669; margin-top: 1px;">${p.loggedHours.toFixed(1)} hrs (${p.approvedHours.toFixed(1)} approved)</div>
          </div>
          <div>
            <div style="color: #64748b; font-size: 7.5px; text-transform: uppercase; font-weight: 700;">Modules Covered</div>
            <div style="font-weight: 800; color: #0f172a; margin-top: 1px;">${p.modulesList.length} Modules</div>
          </div>
          <div>
            <div style="color: #64748b; font-size: 7.5px; text-transform: uppercase; font-weight: 700;">Client / Domain</div>
            <div style="font-weight: 800; color: #475569; margin-top: 1px;">${p.clientInfo}</div>
          </div>
        </div>

        ${p.workLogEntries.length > 0 ? `
          <div style="margin-top: 8px;">
            <div style="font-size: 8.5px; font-weight: 800; color: #0f172a; margin-bottom: 3px; text-transform: uppercase;">
              Verified Timesheet Activity (${p.workLogEntries.length} Entries • ${p.loggedHours.toFixed(1)}h)
            </div>
            <table style="width: 100%; border-collapse: collapse; font-size: 8px;">
              <thead>
                <tr style="background: #334155; color: #ffffff; text-align: left; font-size: 7.5px; text-transform: uppercase;">
                  <th style="padding: 3px 5px; width: 15%;">Date</th>
                  <th style="padding: 3px 5px; width: 25%;">Task Reference</th>
                  <th style="padding: 3px 5px; width: 40%;">Activity Description</th>
                  <th style="padding: 3px 5px; text-align: center; width: 10%;">Hours</th>
                  <th style="padding: 3px 5px; text-align: center; width: 10%;">Status</th>
                </tr>
              </thead>
              <tbody>${workLogsRowsHtml}</tbody>
            </table>
          </div>
        ` : ''}

        <div style="font-size: 8.5px; color: #64748b; border-top: 1px solid #f1f5f9; padding-top: 5px; margin-top: 6px;">
          <strong style="color: #0f172a;">Development Team:</strong>
          ${p.membersList.map((m) => `${m.name} (${m.roleDisplay}${m.isTeamLead ? ' - Lead' : ''})`).join(', ') || 'Solo Assignment'}
        </div>
      </div>
    `;
  }).join('');

  reportContainer.innerHTML = `
    <div style="border-bottom: 2px solid #0284c7; padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: flex-start;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px;">
          <h1 style="margin: 0; font-size: 18px; font-weight: 800; color: #0f172a;">RLABZ ACADEMIC ERP</h1>
          <span style="background: #e0f2fe; color: #0369a1; font-size: 10px; font-weight: 800; padding: 2px 8px; border-radius: 4px;">PROJECT DOSSIER</span>
        </div>
        <div style="font-size: 12px; font-weight: 700; color: #0284c7; margin-top: 3px;">Comprehensive Project History &amp; Contribution Dossier</div>
      </div>
      <div style="text-align: right; font-size: 10px; color: #64748b;">
        <div><strong>Date Generated:</strong> ${new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })}</div>
        <div><strong>Scope:</strong> ${scopeTitle}</div>
        <div><strong>Doc ID:</strong> PRJ-HIST-${Date.now().toString().slice(-6)}</div>
      </div>
    </div>

    <div style="display: grid; grid-template-columns: 1.2fr 1fr 1fr; gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; margin-bottom: 18px; font-size: 11px;">
      <div>
        <div style="color: #64748b; font-size: 9.5px; text-transform: uppercase; font-weight: 700;">Member Details</div>
        <div style="font-weight: 800; font-size: 12px; color: #0f172a; margin-top: 1px;">${studentName}</div>
        <div style="color: #0284c7; font-weight: 600; font-size: 10px;">Track: ${designation}${studentEmail ? ` • ${studentEmail}` : ''}</div>
      </div>
      <div>
        <div style="color: #64748b; font-size: 9.5px; text-transform: uppercase; font-weight: 700;">Project Track Record</div>
        <div style="font-weight: 800; font-size: 12px; color: #0f172a; margin-top: 1px;">${normalized.length} Projects (${completedCount} Completed)</div>
        <div style="color: #d97706; font-weight: 600; font-size: 10px;">★ ${leadCount} Project${leadCount === 1 ? '' : 's'} as Team Lead</div>
      </div>
      <div>
        <div style="color: #64748b; font-size: 9.5px; text-transform: uppercase; font-weight: 700;">Effort &amp; Tasks Logged</div>
        <div style="font-weight: 800; font-size: 12px; color: #059669; margin-top: 1px;">${totalEffort.toFixed(1)} Total Hours Logged</div>
        <div style="color: #475569; font-weight: 600; font-size: 10px;">Across ${totalTasksSum} Total Milestone Tasks</div>
      </div>
    </div>

    ${projectsHtml}

    <div style="margin-top: 20px; padding-top: 12px; border-top: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: flex-end; font-size: 9.5px; color: #64748b;">
      <div>
        <div style="font-weight: 700; color: #0f172a;">RLabZ Academic Operations &amp; Project Evaluation Board</div>
        <div>This document contains certified academic software development deliverables and effort records.</div>
      </div>
      <div style="text-align: right;">
        <div style="margin-bottom: 24px; border-bottom: 1px dashed #94a3b8; width: 140px; display: inline-block;"></div>
        <div style="font-size: 9px; font-weight: 700; color: #475569;">Authorized Faculty Signature</div>
      </div>
    </div>
  `;

  const filename = normalized.length === 1
    ? `Project_Dossier_${normalized[0].title.replace(/[^a-zA-Z0-9]/g, '_')}_${new Date().toISOString().split('T')[0]}.pdf`
    : `Project_History_Dossier_${studentName.replace(/[^a-zA-Z0-9]/g, '_')}_${new Date().toISOString().split('T')[0]}.pdf`;

  Swal.fire({
    title: 'Generating Project Dossier PDF...',
    text: 'Compiling project history, modules, and effort records.',
    allowOutsideClick: false,
    didOpen: () => Swal.showLoading(),
  });

  try {
    const blob = await html2pdf().set({
      margin: [0.3, 0.3, 0.3, 0.3],
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true, logging: false },
      jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' },
      pagebreak: { mode: ['avoid-all', 'css', 'legacy'], before: '.pdf-page-break-before' },
    }).from(reportContainer).output('blob');

    const blobUrl = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = blobUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);

    Swal.fire({
      toast: true,
      position: 'top-end',
      icon: 'success',
      title: 'Project Dossier PDF Downloaded!',
      text: filename,
      showConfirmButton: false,
      timer: 3000,
      timerProgressBar: true,
    });
  } catch (err) {
    console.error('Failed to generate project history PDF:', err);
    Swal.fire({ icon: 'error', title: 'Export Failed', text: 'Could not generate PDF dossier. Please try again.' });
  }
}

export function exportProjectHistoryToCSV(rawProjects, currentUser) {
  const normalized = (rawProjects || []).map((p) => normalizeProjectForView(p, currentUser));
  if (normalized.length === 0) {
    Swal.fire({ icon: 'info', title: 'No Projects Found', text: 'There are no project records in this scope to export.' });
    return;
  }

  const headers = [
    'Index',
    'Project Title',
    'Student Role',
    'Status',
    'Completion Progress %',
    'Supervisor',
    'Timeline',
    'Client Info',
    'Total Modules',
    'Module Names',
    'Total Tasks',
    'Logged Effort Hours',
    'Approved Hours',
    'Collaborators',
  ];

  const rows = normalized.map((p, idx) => {
    const moduleNames = p.modulesList.map((m) => m.name).filter(Boolean).join('; ');
    const collabs = p.membersList.map((m) => `${m.name} (${m.roleDisplay})`).join('; ');
    return [
      `"${idx + 1}"`,
      `"${p.title.replace(/"/g, '""')}"`,
      `"${p.myRole.replace(/"/g, '""')}"`,
      `"${p.status.replace(/"/g, '""')}"`,
      `"${p.progress}%"`,
      `"${p.faculty.replace(/"/g, '""')}"`,
      `"${p.timeline.replace(/"/g, '""')}"`,
      `"${p.clientInfo.replace(/"/g, '""')}"`,
      `"${p.modulesList.length}"`,
      `"${moduleNames.replace(/"/g, '""')}"`,
      `"${p.totalTasksCount}"`,
      `"${p.loggedHours.toFixed(1)}"`,
      `"${p.approvedHours.toFixed(1)}"`,
      `"${collabs.replace(/"/g, '""')}"`,
    ];
  });

  const csvContent = [headers.join(','), ...rows.map((r) => r.join(','))].join('\n');
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `Project_History_Summary_${new Date().toISOString().split('T')[0]}.csv`;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}
