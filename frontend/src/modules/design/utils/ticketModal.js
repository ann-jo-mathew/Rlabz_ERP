import { API_BASE } from '@/core/config/api.js';
import { useRouter } from '@/core/router/index.js';
import Swal from 'sweetalert2';
import '../design.css';

export function getStatusBadge(status) {
  const map = {
    'New': 'blue',
    'Assigned': 'purple',
    'In Progress': 'indigo',
    'Submitted': 'warning',
    'In Review': 'warning',
    'Revision': 'danger',
    'Approved': 'success',
    'Closed': 'neutral',
    'On Hold': 'neutral',
    'Cancelled': 'danger'
  };
  return `<span class="fin-badge ${map[status] || 'neutral'}">${status}</span>`;
}

export function getPriorityBadge(priority) {
  const map = {
    'normal': 'neutral',
    'high': 'warning',
    'urgent': 'danger'
  };
  return `<span class="fin-badge ${map[priority] || 'neutral'}" style="text-transform:uppercase;">${priority}</span>`;
}

export function getBallBadge(ball) {
  const b = ball || 'requester';
  return `<span class="design-ball-pill ${b}">● ${b.replace('_', ' ').toUpperCase()}</span>`;
}

/**
 * Render consistent project linkage badge across Design views.
 */
export function renderProjectBadge(item, { compact = false, showClient = false, showNotes = false } = {}) {
  if (!item) return '';
  const type = item.project_relation_type || (item.project_id && item.project_title ? 'erp' : 'none');
  const padStyle = compact ? 'font-size: 0.7rem; padding: 2px 7px;' : '';

  if (type === 'erp' && item.project_id && item.project_title) {
    const clientSuffix = showClient && item.project_client_name ? ` (${item.project_client_name})` : '';
    const titleAttr = item.project_client_name ? `${item.project_title} — ${item.project_client_name}` : item.project_title;
    if (item.can_view_project) {
      return `<a href="/projects/${item.project_id}" class="asset-project-badge" title="Open ERP Project: ${titleAttr}" style="text-decoration: none; max-width: 100%; white-space: normal; word-break: break-word; ${padStyle}">📁 ${item.project_title}${clientSuffix} ↗</a>`;
    }
    return `<span class="asset-project-badge" title="${titleAttr}" style="max-width: 100%; white-space: normal; word-break: break-word; ${padStyle}">📁 ${item.project_title}${clientSuffix}</span>`;
  }

  if (type === 'external') {
    const extName = item.external_project_name ? `: ${item.external_project_name}` : '';
    return `<span class="fin-badge warning" style="max-width: 100%; white-space: normal; word-break: break-word; ${padStyle}">🌐 External Project${extName}</span>`;
  }

  if (type === 'general') {
    const notes = showNotes && item.project_relation_notes ? ` — ${item.project_relation_notes}` : '';
    return `<span class="fin-badge blue" style="max-width: 100%; white-space: normal; word-break: break-word; ${padStyle}">✨ General Creative Work${notes}</span>`;
  }

  return `<span class="fin-badge neutral" style="max-width: 100%; white-space: normal; word-break: break-word; ${padStyle}">Not Project Linked</span>`;
}

export function resolveMediaUrl(url) {
  if (!url) return '';
  const normalized = url.replace(/^https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?(\/storage\/.*)$/i, '$1');
  if (normalized.startsWith('http://') || normalized.startsWith('https://') || normalized.startsWith('blob:')) {
    return normalized;
  }
  if (normalized.startsWith('/storage/')) {
    const origin = API_BASE.replace(/\/api\/?$/, '');
    return `${origin}${normalized}`;
  }
  return normalized;
}

/**
 * Open the complete Ticket Studio as a dedicated full-page view
 */
export async function openTicketStudioModal(ticketId, onUpdate) {
  try {
    const router = useRouter();
    if (router && typeof router.push === 'function') {
      router.push(`/design/tickets/${ticketId}`);
      return;
    }
  } catch (e) {
    console.warn('Router push fallback:', e);
  }
  window.location.href = `/design/tickets/${ticketId}`;
}

/**
 * Render a responsive visual gallery for Brand Kit logos & downloadable assets.
 */
export function renderBrandAssetGalleryHtml(logos, { heading = 'Brand Logos & Assets', emptyText = '' } = {}) {
  if (!logos || !Array.isArray(logos) || logos.length === 0) {
    return emptyText ? `<div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 2rem; text-align: center; color: #64748b; font-size: 0.85rem;">${emptyText}</div>` : '';
  }

  const availableAssets = logos.filter(logo => {
    if (typeof logo === 'string') return Boolean(resolveMediaUrl(logo));
    return Boolean(logo && logo.is_available !== false && logo.url && logo.url !== '#');
  });

  return `
    <div style="margin-top: 12px; width: 100%; box-sizing: border-box;">
      <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
        <div style="font-size: 0.74rem; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em;">${heading} (${logos.length})</div>
        ${availableAssets.length > 1 ? `
          <button type="button" class="design-btn design-btn-secondary design-btn-sm btn-download-all-brand-assets" style="font-size: 0.76rem;">
            ⬇ Download All Available Assets (${availableAssets.length})
          </button>
        ` : ''}
      </div>
      <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 1rem; width: 100%; box-sizing: border-box;">
        ${logos.map(logo => {
          let title = 'Brand Asset';
          let url = '';
          let format = '';
          let fileSize = '';
          let dimensions = '';
          let note = '';
          let isAvailable = false;

          if (typeof logo === 'string') {
            url = resolveMediaUrl(logo);
            title = logo.split('/').pop() || 'Brand Asset';
            isAvailable = Boolean(url);
          } else if (typeof logo === 'object' && logo !== null) {
            title = logo.title || logo.name || 'Brand Asset';
            url = resolveMediaUrl(logo.url);
            format = logo.format || '';
            fileSize = logo.file_size || '';
            dimensions = logo.dimensions || logo.resolution || '';
            note = logo.note || '';
            isAvailable = Boolean(logo.is_available !== false && url && url !== '#');
          }

          if (!isAvailable) {
            return `
              <div class="brand-asset-card" style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 10px; padding: 0.9rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.75rem; box-sizing: border-box;">
                <div style="height: 110px; border-radius: 8px; background: #f1f5f9; border: 1px solid #e2e8f0; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #64748b; gap: 4px;">
                  <span style="font-size: 1.5rem;">⏳</span>
                  <span style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Pending Upload</span>
                </div>
                <div style="min-width: 0;">
                  <div style="font-weight: 700; font-size: 0.84rem; color: #334155; margin-bottom: 4px; overflow-wrap: anywhere;">${title}</div>
                  <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 4px;">
                    ${format ? `<span class="fin-badge neutral" style="font-size: 0.68rem;">${format}</span>` : ''}
                    <span class="fin-badge neutral" style="font-size: 0.68rem;">Pending Upload</span>
                  </div>
                  <div style="font-size: 0.72rem; color: #64748b; line-height: 1.35;">${note || 'Asset has not been uploaded yet.'}</div>
                </div>
              </div>
            `;
          }

          const lower = `${title} ${format} ${url}`.toLowerCase();
          const isImage = /\.(png|jpe?g|svg|webp|gif)(\?.*)?$/i.test(url) || lower.includes('png') || lower.includes('svg') || lower.includes('logo') || lower.includes('watermark');
          const isDarkSurface = lower.includes('dark') || lower.includes('watermark');
          const previewBg = isDarkSurface ? '#0f172a' : '#f8fafc';
          const previewBgCss = isDarkSurface
            ? 'background: #0f172a; border: 1px solid #1e293b;'
            : 'background-color: #f8fafc; background-image: linear-gradient(45deg, #e2e8f0 25%, transparent 25%), linear-gradient(-45deg, #e2e8f0 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e2e8f0 75%), linear-gradient(-45deg, transparent 75%, #e2e8f0 75%); background-size: 14px 14px; background-position: 0 0, 0 7px, 7px -7px, -7px 0; border: 1px solid #e2e8f0;';
          const fileName = url.split('/').pop() || title.replace(/\s+/g, '_');

          return `
            <div class="brand-asset-card" style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 0.9rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.75rem; box-shadow: 0 1px 2px rgba(0,0,0,0.03); box-sizing: border-box;">
              <div>
                ${isImage ? `
                  <button type="button" class="brand-asset-preview-btn" data-url="${url}" data-title="${title}" data-format="${format}" data-size="${fileSize}" data-bg="${previewBg}" title="Click to view larger preview" style="width: 100%; height: 118px; border-radius: 8px; ${previewBgCss} padding: 12px; display: flex; align-items: center; justify-content: center; cursor: zoom-in; overflow: hidden; margin-bottom: 0.65rem;">
                    <img src="${url}" alt="${title}" onload="const el=this.closest('.brand-asset-card')?.querySelector('.brand-asset-dims'); if(el && this.naturalWidth){ el.textContent = this.naturalWidth + ' × ' + this.naturalHeight + ' px'; el.style.display='inline-flex'; }" onerror="this.style.display='none'; this.parentElement.innerHTML='<span style=&quot;font-size:0.75rem;color:#94a3b8;&quot;>Preview unavailable</span>';" style="max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; display: block;">
                  </button>
                ` : `
                  <div style="width: 100%; height: 118px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; margin-bottom: 0.65rem; font-size: 2rem;">📄</div>
                `}
                <div style="font-weight: 700; font-size: 0.85rem; color: #0f172a; margin-bottom: 5px; overflow-wrap: anywhere;">${title}</div>
                <div style="display: flex; flex-wrap: wrap; gap: 4px; align-items: center;">
                  ${format ? `<span class="fin-badge blue" style="font-size: 0.68rem;">${format}</span>` : ''}
                  ${fileSize && fileSize !== 'Pending' ? `<span class="fin-badge neutral" style="font-size: 0.68rem;">${fileSize}</span>` : ''}
                  <span class="fin-badge neutral brand-asset-dims" style="font-size: 0.68rem; ${dimensions ? 'display: inline-flex;' : 'display: none;'}">${dimensions}</span>
                </div>
              </div>
              <a href="${url}" download="${fileName}" class="design-btn design-btn-secondary design-btn-sm brand-asset-download-link" data-url="${url}" data-filename="${fileName}" style="width: 100%; justify-content: center; text-decoration: none; box-sizing: border-box;">
                ⬇ Download
              </a>
            </div>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

/**
 * Wire preview modal and Download All handlers for a Brand Asset gallery.
 */
export function wireBrandAssetGallery(container) {
  container.querySelectorAll('.brand-asset-preview-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const assetUrl = btn.getAttribute('data-url');
      const assetTitle = btn.getAttribute('data-title') || 'Brand Asset';
      const assetFormat = btn.getAttribute('data-format') || '';
      const assetSize = btn.getAttribute('data-size') || '';
      const bg = btn.getAttribute('data-bg') || '#0f172a';
      const isDark = bg === '#0f172a';
      const stageBg = isDark
        ? 'background: #0f172a;'
        : 'background-color: #f8fafc; background-image: linear-gradient(45deg, #e2e8f0 25%, transparent 25%), linear-gradient(-45deg, #e2e8f0 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e2e8f0 75%), linear-gradient(-45deg, transparent 75%, #e2e8f0 75%); background-size: 16px 16px; background-position: 0 0, 0 8px, 8px -8px, -8px 0;';
      const fileName = assetUrl.split('/').pop() || assetTitle.replace(/\s+/g, '_');

      Swal.fire({
        title: assetTitle,
        html: `
          <div style="${stageBg} border: 1px solid #cbd5e1; border-radius: 10px; padding: 1.5rem; display: flex; align-items: center; justify-content: center; max-height: 70vh; overflow: hidden; margin-bottom: 0.75rem;">
            <img src="${assetUrl}" alt="${assetTitle}" style="max-width: 100%; max-height: 62vh; width: auto; height: auto; object-fit: contain; display: block;" />
          </div>
          <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 0.82rem; color: #475569;">
            <span>${[assetFormat, assetSize].filter(Boolean).join(' · ') || 'Brand Asset'}</span>
            <a href="${assetUrl}" download="${fileName}" class="design-btn design-btn-primary design-btn-sm" style="text-decoration: none;">⬇ Download Asset</a>
          </div>
        `,
        width: 'min(92vw, 860px)',
        showConfirmButton: false,
        showCloseButton: true
      });
    });
  });

  container.querySelectorAll('.btn-download-all-brand-assets').forEach(allBtn => {
    allBtn.addEventListener('click', () => {
      const links = Array.from(container.querySelectorAll('.brand-asset-download-link'));
      if (links.length === 0) return;
      links.forEach((link, idx) => {
        setTimeout(() => {
          const tempA = document.createElement('a');
          tempA.href = link.getAttribute('data-url') || link.href;
          tempA.download = link.getAttribute('data-filename') || '';
          tempA.style.display = 'none';
          document.body.appendChild(tempA);
          tempA.click();
          document.body.removeChild(tempA);
        }, idx * 200);
      });
    });
  });
}
