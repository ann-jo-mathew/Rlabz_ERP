/**
 * Centralized API & Storage Configuration for RLABZ ERP
 * Automatically adapts between local development and production deployment.
 */

/**
 * Base API URL:
 * 1. If VITE_API_URL environment variable is provided, use it directly.
 * 2. Otherwise use relative '/api', routed via Vite dev proxy (Apache by default)
 *    or same-origin serving in production.
 */
export const API_BASE = import.meta.env.VITE_API_URL
  ? `${import.meta.env.VITE_API_URL.replace(/\/+$/, '')}/api`
  : '/api';

/**
 * Base Storage URL (for uploaded files, certificates, avatars, PDFs):
 */
export const STORAGE_BASE = import.meta.env.VITE_API_URL
  ? `${import.meta.env.VITE_API_URL.replace(/\/+$/, '')}/storage`
  : '/storage';

export default {
  API_BASE,
  STORAGE_BASE
};
