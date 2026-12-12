const ICONS = {
  dashboard: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>`,
  projects: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>`,
  users: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>`,
  meetings: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>`,
  certificates: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>`,
  reports: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>`,
  finance: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>`,
  notifications: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>`,
  design: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>`,
  brandKit: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="m4.93 4.93 4.24 4.24"></path><path d="m14.83 9.17 4.24-4.24"></path><path d="m14.83 14.83 4.24 4.24"></path><path d="m9.17 14.83-4.24 4.24"></path><circle cx="12" cy="12" r="4"></circle></svg>`,
  tickets: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"></path></svg>`,
  version: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="6" y1="3" x2="6" y2="15"></line><circle cx="18" cy="6" r="3"></circle><circle cx="6" cy="18" r="3"></circle><path d="M18 9a9 9 0 0 1-9 9"></path></svg>`,
  check: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>`,
  sprints: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>`,
  chat: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>`,
  audit: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>`,
  clock: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>`,
  github: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.87a3.37 3.37 0 0 0-.94-2.61c3.14-.35 6.44-1.54 6.44-7A5.44 5.44 0 0 0 20 4.77 5.07 5.07 0 0 0 19.91 1S18.73.65 16 2.48a13.38 13.38 0 0 0-7 0C6.27.65 5.09 1 5.09 1A5.07 5.07 0 0 0 5 4.77a5.44 5.44 0 0 0-1.5 3.78c0 5.42 3.3 6.61 6.44 7A3.37 3.37 0 0 0 9 18.13V22"></path></svg>`,
  cost: `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect><rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect><line x1="6" y1="6" x2="6.01" y2="6"></line><line x1="6" y1="18" x2="6.01" y2="18"></line></svg>`,
};

export function hasPerm(item, userPerms = []) {
  if (item.perm) return userPerms.includes(item.perm);
  if (item.anyPerms && Array.isArray(item.anyPerms)) {
    return item.anyPerms.some((p) => userPerms.includes(p));
  }
  return true;
}

export function isSidebarLinkActive(href, currentPath) {
  if (!href || !currentPath) return false;
  const exactOnlyRoots = [
    '/',
    '/admin',
    '/coordinator',
    '/design',
    '/developer',
    '/director',
    '/faculty',
    '/finance',
    '/student',
  ];
  if (exactOnlyRoots.includes(href)) {
    return currentPath === href || currentPath === `${href}/`;
  }
  return (
    currentPath === href ||
    currentPath.startsWith(`${href}/`) ||
    (href === '/projects' && (currentPath.startsWith('/projects') || currentPath.startsWith('/admin/projects'))) ||
    (href === '/student/projects' && currentPath.startsWith('/projects')) ||
    (href === '/admin/students' && (currentPath.startsWith('/admin/students') || currentPath.startsWith('/director/students')))
  );
}

/**
 * Full sub-item definitions for every major ERP module.
 * When Admin grants a module permission to any user, these full workspace sub-items
 * expand directly inside that user's existing sidebar.
 */
const WORKSPACE_DEFINITIONS = [
  {
    key: 'admin',
    label: 'Administration',
    excludeForRoles: ['admin'],
    entryAnyPerms: ['system.admin', 'admin.manage_users', 'admin.manage_permissions'],
    items: [
      { title: 'User & Role Admin', path: '/admin', icon: ICONS.users, anyPerms: ['system.admin', 'admin.manage_users', 'admin.manage_permissions'] },
      { title: 'All Projects (Admin)', path: '/admin/projects', icon: ICONS.projects, anyPerms: ['view-projects', 'project.view_global', 'project.view_assigned'] },
      { title: 'Admin Notifications', path: '/admin/notifications', icon: ICONS.notifications, anyPerms: ['system.admin', 'admin.manage_users', 'admin.manage_permissions'] },
    ],
  },
  {
    key: 'coordinator',
    label: 'Coordinator Workspace',
    excludeForRoles: ['coordinator', 'admin'],
    entryAnyPerms: ['view-coordinator'],
    items: [
      { title: 'Coordinator Overview', path: '/coordinator', icon: ICONS.dashboard, perm: 'view-coordinator' },
      { title: 'Coord. Projects', path: '/coordinator/projects', icon: ICONS.projects, perm: 'view-coordinator' },
      { title: 'Coord. Students', path: '/coordinator/students', icon: ICONS.users, perm: 'view-coordinator' },
      { title: 'Coord. Meetings', path: '/coordinator/meetings', icon: ICONS.meetings, perm: 'view-coordinator' },
      { title: 'Coord. Certificates', path: '/coordinator/certificates', icon: ICONS.certificates, perm: 'view-coordinator' },
      { title: 'Coord. Reports', path: '/coordinator/reports', icon: ICONS.reports, perm: 'view-coordinator' },
      { title: 'Coord. Finance', path: '/coordinator/finance', icon: ICONS.finance, anyPerms: ['view-finance', 'view-finance-readonly'] },
      { title: 'Coord. Notifications', path: '/coordinator/notifications', icon: ICONS.notifications, perm: 'view-coordinator' },
    ],
  },
  {
    key: 'design',
    label: 'Design Studio',
    excludeForRoles: ['design_head', 'admin'],
    entryAnyPerms: ['view-design'],
    items: [
      { title: 'Design Dashboard', path: '/design', icon: ICONS.design },
      { title: 'Design Team & Roles', path: '/design/users', icon: ICONS.users },
      { title: 'Brand Kit', path: '/design/brand-kit', icon: ICONS.brandKit },
      { title: 'Design Requests', path: '/design/requests', icon: ICONS.reports },
      { title: 'Assignment & Scheduling', path: '/design/scheduling', icon: ICONS.meetings },
      { title: 'Design Tickets', path: '/design/tickets', icon: ICONS.tickets },
      { title: 'Version Control', path: '/design/version-control', icon: ICONS.version },
      { title: 'Approval & Sign-off', path: '/design/approvals', icon: ICONS.check },
      { title: 'Asset Library', path: '/design/assets', icon: ICONS.projects },
      { title: 'Design Notifications', path: '/design/notifications', icon: ICONS.notifications },
      { title: 'Design Reports', path: '/design/reports', icon: ICONS.certificates },
      { title: 'Design Audit Log', path: '/design/audit-log', icon: ICONS.audit },
    ],
  },
  {
    key: 'faculty',
    label: 'Faculty Workspace',
    allowedForRoles: ['faculty'],
    excludeForRoles: ['faculty', 'admin'],
    entryAnyPerms: ['view-faculty'],
    items: [
      { title: 'Faculty Dashboard', path: '/faculty', icon: ICONS.dashboard, perm: 'view-faculty' },
      { title: 'Faculty Projects', path: '/faculty/projects', icon: ICONS.projects, anyPerms: ['view-projects', 'project.view_assigned', 'project.view_global'] },
      { title: 'Faculty Chat', path: '/faculty/chat', icon: ICONS.chat, perm: 'view-communication' },
      { title: 'Faculty Students', path: '/faculty/students', icon: ICONS.users, perm: 'view-faculty' },
      { title: 'Assign Module & Task', path: '/faculty/sprints', icon: ICONS.sprints, anyPerms: ['project.module.create', 'project.task.create', 'view-faculty'] },
      { title: 'Verify Task', path: '/faculty/verify-tasks', icon: ICONS.check, perm: 'view-faculty' },
      { title: 'Faculty Meetings', path: '/faculty/meetings', icon: ICONS.meetings, perm: 'view-communication' },
      { title: 'Faculty Reports', path: '/faculty/reports', icon: ICONS.reports, perm: 'view-faculty' },
      { title: 'Faculty Notifications', path: '/faculty/notifications', icon: ICONS.notifications, perm: 'view-faculty' },
    ],
  },
  {
    key: 'finance',
    label: 'Finance & Payroll',
    excludeForRoles: ['finance', 'admin'],
    // Director/Developer/Coordinator already show read-only finance in their base sidebar;
    // expand full Finance module items if they gain full `view-finance` or for any other role with finance access.
    shouldInclude: (role, perms) => {
      if (['director', 'developer', 'coordinator'].includes(role)) {
        return perms.includes('view-finance');
      }
      return perms.includes('view-finance') || perms.includes('view-finance-readonly');
    },
    items: [
      { title: 'Finance Overview', path: '/finance', icon: ICONS.dashboard },
      { title: 'Project Finance', path: '/finance/projects', icon: ICONS.projects },
      { title: 'Cost Distribution', path: '/finance/cost-distribution', icon: ICONS.cost },
      { title: 'Student Payroll', path: '/finance/student-payroll', icon: ICONS.users },
      { title: 'Faculty / Resource Costs', path: '/finance/faculty-costs', icon: ICONS.reports },
      { title: 'Transactions', path: '/finance/transactions', icon: ICONS.finance },
      { title: 'Invoices & Bills', path: '/finance/invoices', icon: ICONS.reports },
      { title: 'Operational Costs', path: '/finance/operational-costs', icon: ICONS.cost },
      { title: 'Financial Reports', path: '/finance/reports', icon: ICONS.certificates },
      { title: 'Finance Notifications', path: '/finance/notifications', icon: ICONS.notifications },
    ],
  },
  {
    key: 'student',
    label: 'Student Portal',
    allowedForRoles: ['student'],
    // Coordinator uses view-student for /coordinator/students directory; avoid cluttering Coordinator defaults.
    excludeForRoles: ['student', 'coordinator', 'admin'],
    entryAnyPerms: ['view-student'],
    items: [
      { title: 'Student Dashboard', path: '/student', icon: ICONS.dashboard, perm: 'view-student' },
      { title: 'Student Projects', path: '/student/projects', icon: ICONS.projects, anyPerms: ['view-projects', 'project.view_assigned'] },
      { title: 'Progress Reports', path: '/student/reports', icon: ICONS.reports, perm: 'view-student' },
      { title: 'Work Logs', path: '/student/work-logs', icon: ICONS.clock, perm: 'view-student' },
      { title: 'Student Certificates', path: '/student/certificates', icon: ICONS.certificates, anyPerms: ['view-certificates', 'view-certificates-read'] },
      { title: 'Student Meetings', path: '/student/meetings', icon: ICONS.meetings, perm: 'view-communication' },
      { title: 'Student GitHub', path: '/student/github', icon: ICONS.github, perm: 'view-github' },
      { title: 'Student Chat', path: '/student/chat', icon: ICONS.chat, perm: 'view-communication' },
      { title: 'Student Notifications', path: '/student/notifications', icon: ICONS.notifications, perm: 'view-student' },
    ],
  },
  {
    key: 'director',
    label: 'Executive Overview',
    excludeForRoles: ['director', 'developer', 'design_head', 'admin'],
    entryAnyPerms: ['view-dashboard'],
    items: [
      { title: 'Executive Overview', path: '/director', icon: ICONS.dashboard, perm: 'view-dashboard' },
      { title: 'Projects & Proposals', path: '/director/projects', icon: ICONS.projects, anyPerms: ['view-projects', 'project.view_global'] },
      { title: 'Student Track Roster', path: '/director/students', icon: ICONS.users, anyPerms: ['view-dashboard', 'view-student'] },
      { title: 'Client Requirements', path: '/director/clients', icon: ICONS.reports, anyPerms: ['project.client_requirements.view', 'project.client_requirements.create'] },
      { title: 'Finance Summary', path: '/director/finance', icon: ICONS.finance, anyPerms: ['view-finance', 'view-finance-readonly'] },
      { title: 'Director Notifications', path: '/director/notifications', icon: ICONS.notifications, anyPerms: ['view-audit-notifications', 'view-dashboard'] },
      { title: 'System Audit Log', path: '/director/audit', icon: ICONS.audit, perm: 'view-audit-notifications' },
    ],
  },
  {
    key: 'shared-tools',
    label: 'Additional Access',
    excludeForRoles: ['admin'],
    shouldInclude: () => true,
    items: [
      {
        title: 'Projects Workspace',
        path: '/projects',
        icon: ICONS.projects,
        condition: (role, perms) =>
          ['finance', 'design_head'].includes(role) &&
          (perms.includes('project.view_global') || perms.includes('project.view_assigned')),
      },
      {
        title: 'Certificates',
        path: '/certificates',
        icon: ICONS.certificates,
        condition: (role, perms) =>
          !['coordinator', 'student'].includes(role) &&
          (perms.includes('view-certificates') || perms.includes('view-certificates-read')),
      },
      {
        title: 'GitHub Integration',
        path: '/github',
        icon: ICONS.github,
        condition: (role, perms) =>
          ['finance', 'design_head'].includes(role) && perms.includes('view-github'),
      },
    ],
  },
];

/**
 * Compute extra granted workspace sections to expand inside a user's current sidebar.
 */
export function getExtraWorkspaceSections(authStore) {
  const role = authStore?.role || '';
  const perms = authStore?.permissions || [];
  if (!role) return [];

  const sections = [];

  for (const ws of WORKSPACE_DEFINITIONS) {
    if (ws.allowedForRoles && !ws.allowedForRoles.includes(role)) continue;
    if (ws.excludeForRoles && ws.excludeForRoles.includes(role)) continue;

    if (typeof ws.shouldInclude === 'function') {
      if (!ws.shouldInclude(role, perms)) continue;
    } else if (ws.entryAnyPerms) {
      if (!ws.entryAnyPerms.some((p) => perms.includes(p))) continue;
    }

    const visibleItems = ws.items.filter((item) => {
      if (typeof item.condition === 'function') {
        return item.condition(role, perms);
      }
      return hasPerm(item, perms);
    });

    if (visibleItems.length > 0) {
      sections.push({
        key: ws.key,
        label: ws.label,
        items: visibleItems,
      });
    }
  }

  return sections;
}

export function renderExtraSectionsHTML(sections, currentPath, useDataPath = false) {
  if (!sections || sections.length === 0) return '';

  return sections.map((sec) => `
    <div class="sidebar-section-title" style="padding: 0.85rem 1.25rem 0.25rem; font-size: 0.7rem; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.05em; border-top: 1px solid rgba(148, 163, 184, 0.16); margin-top: 0.5rem;">
      ${sec.label}
    </div>
    <ul>
      ${sec.items.map((item) => {
        const active = isSidebarLinkActive(item.path, currentPath);
        const attr = useDataPath ? `data-path="${item.path}"` : '';
        return `
          <li>
            <a href="${item.path}" ${attr} class="${active ? 'active' : ''}">
              ${item.icon}
              <span>${item.title}</span>
            </a>
          </li>
        `;
      }).join('')}
    </ul>
  `).join('');
}
