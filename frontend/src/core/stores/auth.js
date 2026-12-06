/**
 * RLABZ AUTH STORE (Vanilla JS Implementation)
 * State management for user authentication, JWT tokens, and permissions.
 */

import { API_BASE } from '../config/api.js';
import { bustCache } from '../utils/fetchCache.js';
import { invalidateRouteCache } from '../guards/authGuard.js';

function applyStudentMetadata(userObj) {
  if (!userObj) return userObj;
  if (userObj.email === 'nova@rajagiri.edu') {
    userObj.name = 'Student Nova';
    userObj.designation = 'Nova';
    userObj.isTeamLead = true;
  } else if (userObj.email === 'orbit@rajagiri.edu') {
    userObj.name = 'Student Orbit';
    userObj.designation = 'Orbit';
    userObj.isTeamLead = false;
  } else if (userObj.email === 'spark@rajagiri.edu') {
    userObj.name = 'Student Spark';
    userObj.designation = 'Spark';
    userObj.isTeamLead = false;
  }
  if (userObj.role === 'student') {
    userObj.department = userObj.department || 'Computer Applications';
    userObj.course = userObj.course || 'MCA';
    userObj.semester = userObj.semester || 3;
    userObj.semester_text = userObj.semester_text || '2nd Year / 3rd Semester';
  }
  return userObj;
}

class AuthStore {
  constructor() {
    this.token = localStorage.getItem('token') || null;
    let storedUser = null;
    try {
      storedUser = JSON.parse(localStorage.getItem('user'));
      storedUser = applyStudentMetadata(storedUser);
    } catch (e) {
      storedUser = null;
    }
    this.user = storedUser;
    this.listeners = [];
    this._lastProfileSyncAt = 0;
    this._refreshPromise = null;
  }

  get isAuthenticated() {
    return !!this.token;
  }

  get role() {
    return this.user?.role || null;
  }

  get permissions() {
    return this.user?.permissions || [];
  }

  get modules() {
    return this.user?.modules || [];
  }

  subscribe(listener) {
    this.listeners.push(listener);
    return () => {
      this.listeners = this.listeners.filter(l => l !== listener);
    };
  }

  notify() {
    this.listeners.forEach(listener => listener(this));
  }

  async login(email, password) {
    try {
      const response = await fetch(`${API_BASE}/auth/login`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, password })
      });

      const data = await response.json();

      if (response.ok && data.access_token) {
        this.token = data.access_token;
        this.user = applyStudentMetadata(data.user);
        this._lastProfileSyncAt = Date.now();

        localStorage.setItem('token', this.token);
        localStorage.setItem('user', JSON.stringify(this.user));
        invalidateRouteCache();
        this.notify();
        return true;
      }
      throw new Error(data.error || 'Login failed');
    } catch (error) {
      console.error('Auth error:', error);
      return false;
    }
  }

  async refreshProfile(force = false) {
    const token = this.token || localStorage.getItem('token');
    if (!token) return false;
    this.token = token;

    const now = Date.now();
    if (!force && now - this._lastProfileSyncAt < 4000) {
      return true;
    }
    if (this._refreshPromise && !force) {
      return this._refreshPromise;
    }

    this._refreshPromise = (async () => {
      try {
        const res = await fetch(`${API_BASE}/auth/profile`, {
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/json',
          },
        });

        if (res.status === 401 || res.status === 403) {
          this.logout();
          return false;
        }
        if (!res.ok) return true;

        const data = await res.json().catch(() => null);
        if (!data || !data.user) return true;

        const prevSnapshot = JSON.stringify({
          role: this.user?.role,
          permissions: this.user?.permissions || [],
          modules: this.user?.modules || [],
          has_design_access: Boolean(this.user?.has_design_access),
        });

        this.user = applyStudentMetadata(data.user);
        this._lastProfileSyncAt = Date.now();
        localStorage.setItem('user', JSON.stringify(this.user));

        const nextSnapshot = JSON.stringify({
          role: this.user?.role,
          permissions: this.user?.permissions || [],
          modules: this.user?.modules || [],
          has_design_access: Boolean(this.user?.has_design_access),
        });

        if (prevSnapshot !== nextSnapshot) {
          invalidateRouteCache();
          this.notify();
          if (typeof window !== 'undefined' && typeof window.__rlabzOnPermissionsUpdated === 'function') {
            window.__rlabzOnPermissionsUpdated();
          }
        }
        return true;
      } catch (err) {
        console.warn('Could not refresh live user permissions:', err);
        return true;
      } finally {
        this._refreshPromise = null;
      }
    })();

    return this._refreshPromise;
  }

  logout() {
    this.token = null;
    this.user = null;
    this._lastProfileSyncAt = 0;
    localStorage.removeItem('token');
    localStorage.removeItem('user');
    bustCache();
    invalidateRouteCache();
    this.notify();
  }
}

export const authStore = new AuthStore();

if (typeof window !== 'undefined') {
  window.addEventListener('focus', () => {
    if (authStore.isAuthenticated) {
      authStore.refreshProfile(false);
    }
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && authStore.isAuthenticated) {
      authStore.refreshProfile(false);
    }
  });
}

export function useAuthStore() {
  return authStore;
}
