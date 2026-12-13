import { API_BASE } from '@/core/config/api.js';
import { authStore } from '@/core/stores/auth.js';
import { updateDesignSidebar } from '../layouts/DesignLayout.js';
import { renderBrandAssetGalleryHtml, wireBrandAssetGallery } from '../utils/ticketModal.js';
import { enrichColorEntry, normalizeTypographyList, renderTypographyPreviewCard, openBrandKitEditorModal, generateBrandKitCss, formatBrandKitDetailsText, copyTextToClipboard } from '../utils/brandKitHelpers.js';
import Swal from 'sweetalert2';
import '../design.css';

export async function DesignBrandKit(route, router) {
  setTimeout(updateDesignSidebar, 0);

  const container = document.createElement('div');
  container.className = 'design-module animate-fade-in';

  const token = localStorage.getItem('token');
  const headers = token ? { Authorization: `Bearer ${token}` } : {};
  const storedUser = JSON.parse(localStorage.getItem('user') || '{}');
  const activeRole = String(authStore?.role || storedUser?.role || '').toLowerCase();
  const canManageBrandKits = ['design_head', 'admin'].includes(activeRole);

  let brandKitData = null;
  let selectedBrandKitKey = 'rlabz_core';
  let brandSearchQuery = '';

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
      const res = await fetch(`${API_BASE}/design/brand-kit`, { headers });
      if (res.ok) {
        brandKitData = await res.json();
      }
    } catch (e) {
      console.error('Error loading brand kit:', e);
    }
    render();
  }

  function render() {
    const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
    const b = kits.find(k => k.id === selectedBrandKitKey) || kits[0] || brandKitData || {
      id: 'rlabz_core',
      name: 'RLabZ Core Platform Brand Kit',
      description: 'Default master brand kit for RLabZ internal digital products and student portal initiatives.',
      applicable_entity: 'RLabZ Academy / Digital Platforms',
      institution_or_client: 'RLabZ Foundation / Rajagiri',
      brandingPortalUrl: 'https://branding.rlabz.rajagiri.edu',
      brandColors: [],
      typography: [],
      guidelines: [],
      downloadableKits: [],
      is_active: true
    };

    const isCoreKit = (b.id === 'rlabz_core' || b.slug === 'rlabz_core');

    const filteredColors = (b.brandColors || []).filter(c => {
      if (!brandSearchQuery) return true;
      const q = brandSearchQuery.toLowerCase();
      return (c.name || '').toLowerCase().includes(q) || (c.hex || '').toLowerCase().includes(q) || (c.usage || '').toLowerCase().includes(q);
    });

    container.innerHTML = `
      <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03);">
        <!-- Top Header & Search Bar -->
        <div style="margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;">
          <div>
            <h2 style="margin: 0; font-size: 1.4rem; font-weight: 800; color: #0f172a;">Multi-Brand Kits &amp; Guidelines Library</h2>
            <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.88rem;">
              Maintain verified brand standards for RLabZ and external institutional clients. Link assets to briefs and deliverables.
            </p>
          </div>

          <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div class="fin-search-wrap" style="min-width: 240px;">
              <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
              <input type="text" id="brand-search-input" class="fin-input" placeholder="Search brand tokens or assets..." value="${brandSearchQuery}">
            </div>

            ${canManageBrandKits ? `
              <button class="fin-btn primary" id="btn-add-brand-kit">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                + Add Brand Kit
              </button>
            ` : ''}
          </div>
        </div>

        <!-- Kit Selector Switcher Pills -->
        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 1.5rem;">
          ${kits.map(k => `
            <button class="brand-kit-pill ${k.id === selectedBrandKitKey ? 'active' : ''}" data-kit-id="${k.id}" style="${k.is_active === false ? 'opacity: 0.72; border-style: dashed;' : ''}">
              <span>🎨</span>
              <span>${k.name}</span>
              ${k.is_active === false ? '<span style="font-size:0.68rem; background:#fef3c7; color:#92400e; padding:1px 6px; border-radius:9999px; margin-left:4px; font-weight:700;">Archived</span>' : ''}
            </button>
          `).join('')}
        </div>

        <!-- Active Brand Kit Banner & Governance Controls -->
        <div style="background: ${b.is_active !== false ? 'linear-gradient(135deg, #064e3b, #059669)' : 'linear-gradient(135deg, #334155, #475569)'}; color: #ffffff; border-radius: 14px; padding: 1.75rem; margin-bottom: 1.5rem; display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 1.25rem;">
          <div style="flex: 1; min-width: 280px;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 0.5rem; flex-wrap: wrap;">
              <span style="background: rgba(255,255,255,0.2); padding: 3px 10px; border-radius: 9999px; font-size: 0.74rem; font-weight: 700; text-transform: uppercase;">
                ${isCoreKit ? 'Default Master Brand Kit' : 'Institutional / Client Brand'}
              </span>
              <span style="background: ${b.is_active !== false ? 'rgba(16, 185, 129, 0.35)' : 'rgba(245, 158, 11, 0.35)'}; padding: 3px 10px; border-radius: 9999px; font-size: 0.74rem; font-weight: 700;">
                ${b.is_active !== false ? '● Active' : '● Archived (Hidden from new requests)'}
              </span>
              <span style="font-size: 0.78rem; opacity: 0.9;">
                Client/Institution: <strong>${b.institution_or_client || b.applicable_entity || 'RLabZ Global'}</strong>
              </span>
            </div>
            <h2 style="font-size: 1.5rem; font-weight: 800; margin: 0 0 0.35rem 0;">${b.name}</h2>
            <p style="opacity: 0.92; margin: 0 0 0.75rem 0; font-size: 0.88rem; max-width: 680px; line-height: 1.45;">
              ${b.description || 'Verified brand assets, guidelines, and digital standards.'}
            </p>
            <div style="font-size: 0.78rem; opacity: 0.85;">
              Associated Entity: <strong>${b.applicable_entity || 'All Academic & Research Divisions'}</strong>
            </div>
          </div>

          <div style="display: flex; flex-direction: column; gap: 8px; align-items: flex-end;">
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; justify-content: flex-end;">
              ${b.brandingPortalUrl ? `
                <a href="${b.brandingPortalUrl}" target="_blank" class="design-btn" style="background: #ffffff; color: #065f46; font-weight: 700; padding: 0.5rem 0.95rem; font-size: 0.82rem; text-decoration: none; border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,0.12);">
                  Official Branding Portal ↗
                </a>
              ` : ''}
              ${canManageBrandKits ? `
                <button type="button" class="design-btn" id="btn-edit-active-brand" title="Edit Brand Kit details, colors, and typography" style="background: rgba(255,255,255,0.18); color: #ffffff; border: 1px solid rgba(255,255,255,0.4); font-weight: 600; padding: 0.5rem 0.95rem; font-size: 0.82rem; border-radius: 8px;">
                  ✏️ Edit
                </button>
                <button type="button" class="design-btn" id="btn-toggle-active-status" title="${isCoreKit ? 'Default master Brand Kit cannot be archived' : (b.is_active !== false ? 'Hide from new requests while preserving historical tickets' : 'Make this Brand Kit selectable for new requests again')}" style="background: ${b.is_active !== false ? '#d97706' : '#10b981'}; color: #ffffff; border: 1px solid ${b.is_active !== false ? '#fbbf24' : '#6ee7b7'}; font-weight: 700; padding: 0.5rem 0.95rem; font-size: 0.82rem; border-radius: 8px; ${isCoreKit ? 'opacity: 0.6;' : ''}">
                  ${b.is_active !== false ? '📦 Archive Kit' : '♻️ Restore Kit'}
                </button>
                <button type="button" class="design-btn" id="btn-delete-active-brand" title="${isCoreKit ? 'Default master Brand Kit cannot be deleted' : 'Permanently delete (only allowed if unused by any ticket or asset)'}" style="background: #dc2626; color: #ffffff; border: 1px solid #fca5a5; font-weight: 700; padding: 0.5rem 0.95rem; font-size: 0.82rem; border-radius: 8px; ${isCoreKit ? 'opacity: 0.6;' : ''}">
                  🗑️ Delete Kit
                </button>
              ` : ''}
            </div>
            <div style="font-size: 0.72rem; opacity: 0.85; text-align: right; max-width: 420px; line-height: 1.35;">
              ${isCoreKit
                ? 'Master RLabZ brand kit is system protected'
                : (canManageBrandKits
                    ? 'Archive hides from new requests & keeps history · Delete permanently removes unused kits'
                    : 'External client identity kit')}
            </div>
          </div>
        </div>

        <!-- Official Branding Reference Notice -->
        <div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 0.75rem 1rem; margin-bottom: 1.5rem; font-size: 0.8rem; color: #475569; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
          <div style="display: flex; align-items: center; gap: 8px;">
            <span>🌐</span>
            <span><strong>RLabZ Reference Web:</strong> The official reference website is <a href="https://branding.rlabz.rajagiri.edu" target="_blank" style="color:#059669; font-weight:700;">branding.rlabz.rajagiri.edu</a>. The system stores complete in-ERP color swatches, typography, rules, and downloadable asset packs below.</span>
          </div>
          <span class="fin-badge neutral">Multi-Brand Enabled</span>
        </div>

        <!-- Color Swatches Grid -->
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
          <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0; color: #0f172a;">Verified Brand Color Palette</h3>
          <span style="font-size: 0.8rem; color: #64748b;">${filteredColors.length} Approved Swatches</span>
        </div>

        <div class="brand-swatches-grid">
          ${filteredColors.map(rawC => {
            const c = enrichColorEntry(rawC);
            return `
              <div class="brand-swatch-box">
                <div class="swatch-color-header" style="background: ${c.hex};"></div>
                <div class="swatch-info-body">
                  <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px;">
                    <div class="swatch-name" style="margin: 0;">${c.name}</div>
                    <span class="fin-badge neutral" style="font-size: 0.68rem;">${c.token}</span>
                  </div>
                  <div style="font-family: ui-monospace, monospace; font-size: 0.72rem; color: #334155; display: flex; flex-direction: column; gap: 2px;">
                    <div><strong>HEX:</strong> ${c.hex}</div>
                    <div><strong>RGB:</strong> ${c.rgb}</div>
                    <div><strong>HSL:</strong> ${c.hsl}</div>
                  </div>
                  ${c.usage ? `<p style="font-size: 0.75rem; color: #64748b; margin: 0.45rem 0 0 0;">${c.usage}</p>` : ''}
                  <div style="display: flex; gap: 4px; flex-wrap: wrap; margin-top: 0.6rem; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
                    <button type="button" class="design-btn design-btn-secondary design-btn-sm btn-copy-color-token" data-copy-val="${c.hex}" data-copy-label="HEX" style="font-size: 0.68rem; padding: 2px 7px;">Copy HEX</button>
                    <button type="button" class="design-btn design-btn-secondary design-btn-sm btn-copy-color-token" data-copy-val="${c.rgb}" data-copy-label="RGB" style="font-size: 0.68rem; padding: 2px 7px;">Copy RGB</button>
                    <button type="button" class="design-btn design-btn-secondary design-btn-sm btn-copy-color-token" data-copy-val="${c.hsl}" data-copy-label="HSL" style="font-size: 0.68rem; padding: 2px 7px;">Copy HSL</button>
                  </div>
                </div>
              </div>
            `;
          }).join('')}
        </div>

        <!-- Developer Export & Complete Brand Kit Copy -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; margin-bottom: 2rem;">
          <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 0.9rem;">
            <div>
              <h3 style="font-size: 1.1rem; font-weight: 700; margin: 0; color: #0f172a;">Developer Handoff &amp; CSS Export</h3>
              <p style="margin: 2px 0 0 0; font-size: 0.8rem; color: #64748b;">Copy complete brand specifications or export dynamic CSS custom properties from the saved Brand Kit.</p>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
              <button type="button" id="btn-copy-brand-details" class="design-btn design-btn-secondary design-btn-sm">📋 Copy Brand Kit Details</button>
              <button type="button" id="btn-copy-brand-css" class="design-btn design-btn-secondary design-btn-sm">🎨 Copy CSS</button>
              <button type="button" id="btn-download-brand-css" class="design-btn design-btn-primary design-btn-sm">⬇ Download CSS (.css)</button>
            </div>
          </div>
          <pre style="margin: 0; background: #0f172a; color: #e2e8f0; padding: 1rem; border-radius: 8px; font-family: ui-monospace, monospace; font-size: 0.78rem; line-height: 1.5; overflow-x: auto;">${generateBrandKitCss(b)}</pre>
        </div>

        <!-- Typography Guidelines & Live Preview -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; margin-bottom: 2rem;">
          <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0 0 1rem 0; color: #0f172a;">Typography Scale &amp; Rules</h3>
          <div style="display: grid; gap: 0.85rem;">
            ${(b.typography && b.typography.length > 0 ? b.typography : normalizeTypographyList([])).map(ty => `
              <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 0.75rem; flex-wrap: wrap; gap: 8px;">
                <div>
                  <strong style="color: #0f172a;">${ty.label || 'Typography'}</strong>
                  <div style="font-size: 0.82rem; color: #475569; margin-top: 2px;">
                    ${ty.family || 'Plus Jakarta Sans'}${ty.weights ? ` <span style="color: #64748b;">(${ty.weights})</span>` : ''}
                  </div>
                </div>
                ${ty.usage ? `<span style="font-size: 0.78rem; color: #059669; font-weight: 600;">${ty.usage}</span>` : ''}
              </div>
            `).join('')}
          </div>
          ${renderTypographyPreviewCard(b.typography, b.name)}
        </div>

        <!-- Logo Usage Rules & Guidelines -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; margin-bottom: 2rem;">
          <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0 0 1rem 0; color: #0f172a;">Logo Usage Rules &amp; Creative Do's / Don'ts</h3>
          ${(b.guidelines && b.guidelines.length > 0) ? `
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1rem;">
              ${b.guidelines.map(g => {
                const topic = (typeof g === 'object' && g && g.topic) ? g.topic : 'Brand Standard';
                const rule = (typeof g === 'object' && g && g.rule) ? g.rule : (typeof g === 'string' ? g : '');
                return `
                  <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px;">
                    <div style="display: flex; align-items: center; gap: 6px; font-weight: 700; font-size: 0.85rem; color: #0f172a; margin-bottom: 4px;">
                      <span>📌</span>
                      <span>${topic}</span>
                    </div>
                    <div style="font-size: 0.8rem; color: #475569; line-height: 1.45;">${rule}</div>
                  </div>
                `;
              }).join('')}
            </div>
          ` : `
            <div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 1.5rem; text-align: center; color: #64748b; font-size: 0.85rem;">
              No specific usage rules recorded for this brand kit yet.
            </div>
          `}
        </div>

        <!-- Downloadable Master Kits -->
        <div style="margin-bottom: 2rem;">
          <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0 0 0.5rem 0; color: #0f172a;">Downloadable Official Asset Packages</h3>
          ${renderBrandAssetGalleryHtml(b.downloadableKits, {
            heading: 'Official Brand Logos & Asset Packages',
            emptyText: 'No downloadable official asset packages uploaded for this brand kit yet.'
          })}
        </div>
      </div>
    `;

    attachEvents();
  }

  function attachEvents() {
    wireBrandAssetGallery(container);
    container.querySelectorAll('.brand-kit-pill').forEach(btn => {
      btn.addEventListener('click', () => {
        selectedBrandKitKey = btn.dataset.kitId;
        render();
      });
    });

    const searchInp = container.querySelector('#brand-search-input');
    if (searchInp) {
      searchInp.addEventListener('input', (e) => {
        brandSearchQuery = e.target.value;
        render();
      });
    }

    // + Add Brand Kit Modal
    const addBtn = container.querySelector('#btn-add-brand-kit');
    if (addBtn) {
      addBtn.addEventListener('click', async () => {
        const formValues = await openBrandKitEditorModal(Swal, null);
        if (formValues) {
          try {
            const res = await fetch(`${API_BASE}/design/brand-kits`, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                Authorization: `Bearer ${token}`
              },
              body: JSON.stringify(formValues)
            });
            const data = await res.json();
            if (data.status === 'success') {
              toast(data.message, 'success');
              selectedBrandKitKey = data.kit_id;
              await loadData();
            } else {
              toast(data.message || 'Error creating brand kit', 'error');
            }
          } catch (e) {
            console.error(e);
            toast('Network error creating brand kit', 'error');
          }
        }
      });
    }

    // Edit Active Brand Kit
    const editBtn = container.querySelector('#btn-edit-active-brand');
    if (editBtn) {
      editBtn.addEventListener('click', async () => {
        const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
        const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
        if (!currentKit) return;

        const formValues = await openBrandKitEditorModal(Swal, currentKit);
        if (formValues) {
          try {
            const res = await fetch(`${API_BASE}/design/brand-kits/${currentKit.id}`, {
              method: 'PUT',
              headers: {
                'Content-Type': 'application/json',
                Authorization: `Bearer ${token}`
              },
              body: JSON.stringify(formValues)
            });
            const data = await res.json();
            if (data.status === 'success') {
              toast(data.message, 'success');
              await loadData();
            } else {
              toast(data.message || 'Error updating brand kit', 'error');
            }
          } catch (e) {
            console.error(e);
            toast('Network error updating brand kit', 'error');
          }
        }
      });
    }

    // Toggle Brand Kit Active/Archived Status
    const toggleBtn = container.querySelector('#btn-toggle-active-status');
    if (toggleBtn) {
      toggleBtn.addEventListener('click', async () => {
        const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
        const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
        if (!currentKit) return;

        const isCurrentlyActive = currentKit.is_active !== false;
        if (currentKit.id === 'rlabz_core' || currentKit.slug === 'rlabz_core') {
          Swal.fire('System Protected', 'The default RLabZ Core Brand Kit cannot be archived or deactivated.', 'info');
          return;
        }
        if (isCurrentlyActive) {
          const confirm = await Swal.fire({
            title: `Archive "${currentKit.name}"?`,
            text: 'Archived Brand Kits are hidden from new design requests, while existing tickets keep their historical Brand Kit information.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Archive Brand Kit',
            confirmButtonColor: '#d97706'
          });
          if (!confirm.isConfirmed) return;
        }

        try {
          const res = await fetch(`${API_BASE}/design/brand-kits/${currentKit.id}/status`, {
            method: 'PATCH',
            headers: { Authorization: `Bearer ${token}` }
          });
          const data = await res.json();
          if (data.status === 'success') {
            toast(data.message, 'success');
            await loadData();
          } else {
            toast(data.message || 'Failed to update status', 'error');
          }
        } catch (e) {
          console.error(e);
          toast('Network error updating status', 'error');
        }
      });
    }

    // Safe Delete Brand Kit
    const deleteBtn = container.querySelector('#btn-delete-active-brand');
    if (deleteBtn) {
      deleteBtn.addEventListener('click', async () => {
        const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
        const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
        if (!currentKit) return;

        if (currentKit.id === 'rlabz_core' || currentKit.slug === 'rlabz_core') {
          Swal.fire('System Protected', 'The default RLabZ Core Brand Kit cannot be permanently deleted.', 'info');
          return;
        }

        const confirm = await Swal.fire({
          title: `Delete "${currentKit.name}" permanently?`,
          text: 'Only unused Brand Kits can be permanently deleted. If this Brand Kit is referenced by existing tickets or assets, archiving is recommended instead.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Yes, Delete Permanently',
          confirmButtonColor: '#dc2626'
        });
        if (!confirm.isConfirmed) return;

        try {
          const res = await fetch(`${API_BASE}/design/brand-kits/${currentKit.id}`, {
            method: 'DELETE',
            headers: { Authorization: `Bearer ${token}` }
          });
          const data = await res.json();
          if (res.ok && data.status === 'success') {
            toast(data.message, 'success');
            selectedBrandKitKey = 'rlabz_core';
            await loadData();
          } else if (res.status === 422 && data.in_use) {
            const archiveRes = await Swal.fire({
              title: 'Cannot Delete Brand Kit in Use',
              html: `<p style="font-size:0.9rem; color:#475569;">${data.message}</p>`,
              icon: 'info',
              showCancelButton: true,
              confirmButtonText: 'Archive Instead',
              confirmButtonColor: '#d97706'
            });
            if (archiveRes.isConfirmed && currentKit.is_active !== false) {
              const stRes = await fetch(`${API_BASE}/design/brand-kits/${currentKit.id}/status`, {
                method: 'PATCH',
                headers: { Authorization: `Bearer ${token}` }
              });
              const stData = await stRes.json();
              if (stData.status === 'success') {
                toast(stData.message, 'success');
                await loadData();
              }
            }
          } else {
            toast(data.message || 'Failed to delete Brand Kit', 'error');
          }
        } catch (e) {
          console.error(e);
          toast('Network error deleting Brand Kit', 'error');
        }
      });
    }

    // Individual Color Copy (HEX / RGB / HSL)
    container.querySelectorAll('.btn-copy-color-token').forEach(btn => {
      btn.addEventListener('click', async () => {
        const val = btn.getAttribute('data-copy-val') || '';
        const label = btn.getAttribute('data-copy-label') || 'Color';
        try {
          await copyTextToClipboard(val);
          toast(`Copied ${label}: ${val}`, 'success');
        } catch (e) {
          toast('Failed to copy to clipboard', 'error');
        }
      });
    });

    // Copy Complete Brand Kit Details
    container.querySelector('#btn-copy-brand-details')?.addEventListener('click', async () => {
      const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
      const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
      if (!currentKit) return;
      try {
        await copyTextToClipboard(formatBrandKitDetailsText(currentKit));
        toast('Brand Kit details copied to clipboard', 'success');
      } catch (e) {
        toast('Failed to copy Brand Kit details', 'error');
      }
    });

    // Copy CSS Variables
    container.querySelector('#btn-copy-brand-css')?.addEventListener('click', async () => {
      const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
      const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
      if (!currentKit) return;
      try {
        await copyTextToClipboard(generateBrandKitCss(currentKit));
        toast('CSS variables copied to clipboard', 'success');
      } catch (e) {
        toast('Failed to copy CSS', 'error');
      }
    });

    // Download CSS File (.css)
    container.querySelector('#btn-download-brand-css')?.addEventListener('click', () => {
      const kits = (brandKitData && brandKitData.brandKits) ? brandKitData.brandKits : [];
      const currentKit = kits.find(k => k.id === selectedBrandKitKey) || kits[0];
      if (!currentKit) return;
      const cssContent = generateBrandKitCss(currentKit);
      const blob = new Blob([cssContent], { type: 'text/css;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `${currentKit.id || 'brand-kit'}.css`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
      toast('CSS file downloaded', 'success');
    });
  }

  await loadData();
  return container;
}

export default DesignBrandKit;
