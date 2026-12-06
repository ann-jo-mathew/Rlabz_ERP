import { useAuthStore } from '../stores/auth.js';
import { modules } from '../../module-manifest.js';

const MODULE_PATH_MAP = {
  dashboard: '/dashboard',
  director: '/director',
  developer: '/developer',
  coordinator: '/coordinator',
  faculty: '/faculty',
  finance: '/finance',
  student: '/student',
  project: '/projects',
  design: '/design',
  github: '/github',
  certificates: '/certificates',
  communication: '/communication',
  'audit-notifications': '/audit-notifications',
  admin: '/admin',
  profile: '/profile'
};

function hasPortalRoleAccess(modName, allowedRoles, userRole) {
  if (modName === 'student' || modName === 'faculty') {
    return userRole === modName;
  }
  if (modName === 'director' || modName === 'developer') {
    return !allowedRoles || allowedRoles.includes(userRole);
  }
  return true;
}

// ─── Fix 4: cache getSafeDefaultRoute per token — avoids re-scanning all
//            modules on every single navigation event ────────────────────────
let _routeCache = { token: null, role: null, route: null };

export function getSafeDefaultRoute(authStore) {
  if (!authStore || !authStore.isAuthenticated) {
    return '/login';
  }

  // Return cached result when nothing about the session has changed
  const token = authStore.token;
  const role  = authStore.role;
  if (_routeCache.token === token && _routeCache.role === role && _routeCache.route) {
    return _routeCache.route;
  }

  // 1. If user object has a defaultRoute, verify user actually has permission for it
  const cand = authStore.user?.defaultRoute;
  const userModules = authStore.modules || [];
  const userRole = authStore.role;

  const adminPerms = ['system.admin', 'admin.manage_users', 'admin.manage_permissions', 'admin.reset_passwords', 'admin.audit_logs'];
  const userHasAdminPerm = userRole === 'admin' || adminPerms.some(p => authStore.permissions?.includes(p));

  if (cand && cand !== '/login') {
    // Check if user has access to cand's module
    const targetMod = modules.find(m => m.path === cand || cand.startsWith(m.path));
    if (targetMod) {
      const modName = targetMod.name;
      const hasMod = userModules.includes(modName) || (modName === 'admin' && userHasAdminPerm);
      const hasAnyPerm = !targetMod.requiredAnyPermissions || targetMod.requiredAnyPermissions.some(p => authStore.permissions?.includes(p));
      const hasRole = hasPortalRoleAccess(modName, targetMod.allowedRoles, userRole);
      
      if (hasMod && (hasAnyPerm || (modName === 'admin' && userHasAdminPerm)) && hasRole) {
        _routeCache = { token, role, route: cand };
        return cand;
      }
    }
  }

  // 2. Find first accessible module in order
  for (const mod of modules) {
    if (mod.name === 'auth') continue;
    if (mod.name === 'profile') continue;

    const hasMod = userModules.includes(mod.name) || (mod.name === 'admin' && userHasAdminPerm);
    if (!hasMod) continue;

    if (!hasPortalRoleAccess(mod.name, mod.allowedRoles, userRole)) continue;

    if (mod.requiredAnyPermissions && !mod.requiredAnyPermissions.some(p => authStore.permissions?.includes(p)) && !(mod.name === 'admin' && userHasAdminPerm)) continue;

    const result = mod.path || MODULE_PATH_MAP[mod.name] || '/profile';
    _routeCache = { token, role, route: result };
    return result;
  }

  _routeCache = { token, role, route: '/profile' };
  return '/profile';
}

// Invalidate the cache on logout so the next login gets a fresh computation
export function invalidateRouteCache() {
  _routeCache = { token: null, role: null, route: null };
}

export async function authGuard(to, from, next) {
  const authStore = useAuthStore();
  if (authStore.isAuthenticated) {
    const stillValid = await authStore.refreshProfile(false);
    if (!stillValid) {
      return to.path === '/login' || to.path === '/auth/login' ? next() : next('/login');
    }
  }
  const isAuthenticated = authStore.isAuthenticated;
  const safeDefaultRoute = getSafeDefaultRoute(authStore);

  // Helper redirect function to prevent infinite recursion
  const safeRedirect = (target) => {
    const dest = (target === to.path || target === to.fullPath) ? (safeDefaultRoute !== to.path ? safeDefaultRoute : '/profile') : target;
    if (dest === to.path) {
      // Already at the destination, proceed to prevent recursive loop
      return next();
    }
    return next(dest);
  };

  // 1. Unauthenticated users accessing protected routes -> redirect to /login
  if (to.meta?.requiresAuth && !isAuthenticated) {
    return next('/login');
  }

  // 2. Authenticated users accessing login pages -> redirect to safe default route
  const isAuthRoute = to.path === '/login' || to.path === '/auth' || to.path === '/auth/login' || to.name === 'login';
  if (isAuthRoute && isAuthenticated) {
    return safeRedirect(safeDefaultRoute);
  }

  // Admin explicitly does not have access to director or developer dashboards
  if (authStore.role === 'admin' && (to.path.startsWith('/director') || to.path.startsWith('/developer') || to.meta?.moduleName === 'director' || to.meta?.moduleName === 'developer')) {
    return safeRedirect(safeDefaultRoute);
  }

  // 3. Module permission check for authenticated users
  if (isAuthenticated && to.meta?.moduleName && to.meta.moduleName !== 'auth' && to.meta.moduleName !== 'profile') {
    const rawModules = authStore.user?.modules;

    // Failsafe: if modules array is entirely missing on user (stale localStorage), force logout
    if (!authStore.user || !Array.isArray(rawModules)) {
      authStore.logout();
      return next('/login');
    }
    const allowedModules = rawModules;

    const adminPerms = ['system.admin', 'admin.manage_users', 'admin.manage_permissions', 'admin.reset_passwords', 'admin.audit_logs'];
    const hasAdminPerm = to.meta?.moduleName === 'admin' && (
      authStore.role === 'admin' ||
      adminPerms.some(p => authStore.permissions?.includes(p))
    );

    if (!allowedModules.includes(to.meta.moduleName) && !hasAdminPerm) {
      return safeRedirect(safeDefaultRoute);
    }

    // Check module-level role restrictions for role-exclusive portals (director, developer, student, faculty)
    // so explicit Admin permission grants across other modules (Coordinator, Design, Finance, etc.) work seamlessly.
    const targetModule = modules.find(m => m.name === to.meta.moduleName);
    if (targetModule && !hasPortalRoleAccess(targetModule.name, targetModule.allowedRoles, authStore.role)) {
      return safeRedirect(safeDefaultRoute);
    }

    // Check module-level requiredAnyPermissions from manifest
    if (targetModule && targetModule.requiredAnyPermissions && Array.isArray(targetModule.requiredAnyPermissions)) {
      const userPermissions = authStore.permissions || [];
      const hasAny = targetModule.requiredAnyPermissions.some(p => userPermissions.includes(p));
      if (!hasAny && !hasAdminPerm) {
        return safeRedirect(safeDefaultRoute);
      }
    }
  }

  // 4. Specific granular permissions check
  if (to.meta?.requiredPermissions && isAuthenticated) {
    const userPermissions = authStore.permissions || [];
    const hasPermission = to.meta.requiredPermissions.every(p =>
      userPermissions.includes(p)
    );
    if (!hasPermission) {
      return safeRedirect(safeDefaultRoute);
    }
  }

  if (to.meta?.requiredAnyPermissions && isAuthenticated) {
    const userPermissions = authStore.permissions || [];
    const hasAny = to.meta.requiredAnyPermissions.some(p =>
      userPermissions.includes(p)
    );
    if (!hasAny) {
      return safeRedirect(safeDefaultRoute);
    }
  }

  next();
}
