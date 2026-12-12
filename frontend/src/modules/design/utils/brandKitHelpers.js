/**
 * Color conversion, validation, typography presets, and live preview helpers
 * for the Design Brand Kit module.
 */

export const PRESET_COLORS = [
  { name: 'RLabZ Teal', hex: '#009688' },
  { name: 'Deep Teal', hex: '#004D40' },
  { name: 'Forest Accent', hex: '#00796B' },
  { name: 'Royal Blue', hex: '#2563EB' },
  { name: 'Indigo', hex: '#312E81' },
  { name: 'Burgundy', hex: '#800020' },
  { name: 'Gold', hex: '#D4AF37' },
  { name: 'Emerald', hex: '#059669' },
  { name: 'Amber', hex: '#F59E0B' },
  { name: 'Slate Dark', hex: '#0F172A' },
  { name: 'Soft Mint', hex: '#F0FAF9' },
  { name: 'Pure White', hex: '#FFFFFF' },
];

export const COLOR_ROLES = [
  'Primary',
  'Secondary',
  'Accent',
  'Background',
  'Surface',
  'Text',
];

export const FONT_PRESETS = [
  {
    label: 'Plus Jakarta Sans (Loaded in ERP)',
    value: "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
  },
  {
    label: 'System Sans-Serif Stack',
    value: "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
  },
  {
    label: 'Classic Editorial Serif Stack',
    value: "Georgia, 'Times New Roman', serif",
  },
  {
    label: 'System Monospace Stack',
    value: "ui-monospace, 'Cascadia Code', Consolas, monospace",
  },
];

export const DEFAULT_TYPOGRAPHY_ROLES = [
  {
    label: 'Primary Headings & Titles',
    family: "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
    size: '24px',
    weight: '700',
    style: 'normal',
    line_height: '1.25',
    letter_spacing: '-0.02em',
    weights: '700 Bold',
    usage: 'Page headers, modal titles, key numerical metrics',
  },
  {
    label: 'Interface Body & Forms',
    family: "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
    size: '14px',
    weight: '400',
    style: 'normal',
    line_height: '1.6',
    letter_spacing: '0em',
    weights: '400 Regular',
    usage: 'Form labels, table text, metadata, card descriptions',
  },
  {
    label: 'Data & Code Elements',
    family: "ui-monospace, 'Cascadia Code', Consolas, monospace",
    size: '13px',
    weight: '500',
    style: 'normal',
    line_height: '1.45',
    letter_spacing: '0.02em',
    weights: '500 Medium',
    usage: 'Ticket IDs (DSN-YYYY-XXXX), color hex values, CSS tokens',
  },
];

export function normalizeHex(input) {
  if (!input || typeof input !== 'string') return null;
  let s = input.trim();
  if (!s.startsWith('#')) s = `#${s}`;
  if (/^#[0-9A-Fa-f]{3}$/.test(s)) {
    s = `#${s[1]}${s[1]}${s[2]}${s[2]}${s[3]}${s[3]}`;
  }
  if (/^#[0-9A-Fa-f]{6}$/.test(s)) {
    return s.toUpperCase();
  }
  return null;
}

export function hexToRgb(hex) {
  const norm = normalizeHex(hex);
  if (!norm) return null;
  return {
    r: parseInt(norm.slice(1, 3), 16),
    g: parseInt(norm.slice(3, 5), 16),
    b: parseInt(norm.slice(5, 7), 16),
  };
}

export function rgbToHex(r, g, b) {
  const clamp = (n) => Math.max(0, Math.min(255, Math.round(Number(n) || 0)));
  const toHex = (n) => clamp(n).toString(16).padStart(2, '0').toUpperCase();
  return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
}

export function rgbToHsl(r, g, b) {
  const rn = r / 255;
  const gn = g / 255;
  const bn = b / 255;
  const max = Math.max(rn, gn, bn);
  const min = Math.min(rn, gn, bn);
  let h = 0;
  let s = 0;
  const l = (max + min) / 2;

  if (max !== min) {
    const d = max - min;
    s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
    switch (max) {
      case rn:
        h = (gn - bn) / d + (gn < bn ? 6 : 0);
        break;
      case gn:
        h = (bn - rn) / d + 2;
        break;
      default:
        h = (rn - gn) / d + 4;
        break;
    }
    h /= 6;
  }

  return {
    h: Math.round(h * 360),
    s: Math.round(s * 100),
    l: Math.round(l * 100),
  };
}

export function hslToRgb(h, s, l) {
  const hn = (((Number(h) % 360) + 360) % 360) / 360;
  const sn = Math.max(0, Math.min(100, Number(s))) / 100;
  const ln = Math.max(0, Math.min(100, Number(l))) / 100;

  if (sn === 0) {
    const val = Math.round(ln * 255);
    return { r: val, g: val, b: val };
  }

  const hue2rgb = (p, q, t) => {
    let tt = t;
    if (tt < 0) tt += 1;
    if (tt > 1) tt -= 1;
    if (tt < 1 / 6) return p + (q - p) * 6 * tt;
    if (tt < 1 / 2) return q;
    if (tt < 2 / 3) return p + (q - p) * (2 / 3 - tt) * 6;
    return p;
  };

  const q = ln < 0.5 ? ln * (1 + sn) : ln + sn - ln * sn;
  const p = 2 * ln - q;

  return {
    r: Math.round(hue2rgb(p, q, hn + 1 / 3) * 255),
    g: Math.round(hue2rgb(p, q, hn) * 255),
    b: Math.round(hue2rgb(p, q, hn - 1 / 3) * 255),
  };
}

export function formatRgbString(rgb) {
  if (!rgb) return 'rgb(0, 0, 0)';
  return `rgb(${rgb.r}, ${rgb.g}, ${rgb.b})`;
}

export function formatHslString(hsl) {
  if (!hsl) return 'hsl(0, 0%, 0%)';
  return `hsl(${hsl.h}, ${hsl.s}%, ${hsl.l}%)`;
}

export function parseRgbInput(str) {
  if (!str || typeof str !== 'string') return null;
  const m = str.trim().match(/^(?:rgb\s*\(\s*)?(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)?$/i);
  if (!m) return null;
  const r = Number(m[1]);
  const g = Number(m[2]);
  const b = Number(m[3]);
  if (r > 255 || g > 255 || b > 255) return null;
  return { r, g, b };
}

export function parseHslInput(str) {
  if (!str || typeof str !== 'string') return null;
  const m = str.trim().match(/^(?:hsl\s*\(\s*)?(-?\d{1,3})\s*,\s*(\d{1,3})%?\s*,\s*(\d{1,3})%?\s*\)?$/i);
  if (!m) return null;
  const h = Number(m[1]);
  const s = Number(m[2]);
  const l = Number(m[3]);
  if (s > 100 || l > 100) return null;
  return { h: ((h % 360) + 360) % 360, s, l };
}

export function enrichColorEntry(entry) {
  const norm = normalizeHex(entry?.hex) || '#009688';
  const rgb = hexToRgb(norm);
  const hsl = rgbToHsl(rgb.r, rgb.g, rgb.b);
  return {
    name: entry?.name || 'Brand Color',
    token: entry?.token || 'Primary',
    hex: norm,
    rgb: formatRgbString(rgb),
    hsl: formatHslString(hsl),
    usage: entry?.usage || '',
  };
}

export function normalizeTypographyList(list) {
  const arr = Array.isArray(list) ? list : [];
  return DEFAULT_TYPOGRAPHY_ROLES.map((def, idx) => {
    const existing = arr[idx] || {};
    return {
      label: existing.label || def.label,
      family: existing.family || def.family,
      size: existing.size || def.size,
      weight: String(existing.weight || (String(existing.weights || '').match(/\d{3}/)?.[0]) || def.weight),
      style: existing.style || def.style,
      line_height: existing.line_height || def.line_height,
      letter_spacing: existing.letter_spacing || def.letter_spacing,
      weights: existing.weights || def.weights,
      usage: existing.usage || def.usage,
    };
  });
}

export function renderTypographyPreviewCard(typographyList, brandName = 'Brand Kit') {
  const normalized = normalizeTypographyList(typographyList);
  const heading = normalized[0];
  const body = normalized[1];

  return `
    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1.25rem 1.35rem; margin-top: 1rem;">
      <div style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.04em; margin-bottom: 0.75rem;">
        Live Typography Preview
      </div>
      <div style="font-family: ${heading.family}; font-size: 1.4rem; font-weight: 700; line-height: 1.25; letter-spacing: -0.015em; color: #0f172a; margin-bottom: 0.5rem;">
        ${brandName} – Primary Heading Sample
      </div>
      <p style="font-family: ${body.family}; font-size: 0.92rem; font-weight: 400; line-height: 1.6; color: #334155; margin: 0;">
        This is an example of body text demonstrating how the selected typography appears across cards, creative briefs, and form labels.
      </p>
    </div>
  `;
}

/**
 * Open the rich Add / Edit Brand Kit modal with synchronized Color Management
 * (Picker, HEX, RGB, HSL, Presets, unlimited entries) and simplified Typography + Live Preview.
 */
export async function openBrandKitEditorModal(Swal, existingKit = null) {
  const isEdit = Boolean(existingKit);
  let colorsState = (existingKit?.brandColors && existingKit.brandColors.length > 0)
    ? existingKit.brandColors.map(enrichColorEntry)
    : [];

  const existingTypo = Array.isArray(existingKit?.typography) ? existingKit.typography : [];
  const headingTypo = existingTypo[0] || DEFAULT_TYPOGRAPHY_ROLES[0];
  const bodyTypo = existingTypo[1] || DEFAULT_TYPOGRAPHY_ROLES[1];
  const typographyState = [
    { ...DEFAULT_TYPOGRAPHY_ROLES[0], ...headingTypo, label: 'Heading Font' },
    { ...DEFAULT_TYPOGRAPHY_ROLES[1], ...bodyTypo, label: 'Body Font' },
  ];

  const renderColorRowHtml = (c, idx) => `
    <div class="bk-color-row" data-idx="${idx}" style="border: 1px solid #e2e8f0; border-radius: 10px; padding: 0.75rem; background: #f8fafc; display: flex; flex-direction: column; gap: 8px;">
      <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
        <input type="color" class="bk-c-picker" value="${c.hex}" title="Pick color" style="width: 38px; height: 34px; padding: 2px; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; background: #fff;">
        <div class="bk-c-preview" style="width: 34px; height: 34px; border-radius: 6px; border: 1px solid #cbd5e1; background: ${c.hex}; flex-shrink: 0;"></div>
        <input type="text" class="bk-c-name" value="${c.name.replace(/"/g, '&quot;')}" placeholder="Color Name (e.g. Primary Teal)" style="flex: 1.3; min-width: 140px; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.8rem;">
        <select class="bk-c-role" style="flex: 0.8; min-width: 110px; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.8rem; background: #fff;">
          ${COLOR_ROLES.map(r => `<option value="${r}" ${String(c.token).toLowerCase().includes(r.toLowerCase()) ? 'selected' : ''}>${r}</option>`).join('')}
          ${!COLOR_ROLES.some(r => String(c.token).toLowerCase().includes(r.toLowerCase())) ? `<option value="${c.token}" selected>${c.token}</option>` : ''}
        </select>
        <button type="button" class="bk-c-remove" title="Remove color" style="padding: 5px 9px; border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; border-radius: 6px; cursor: pointer; font-size: 0.78rem; font-weight: 700;">✕</button>
      </div>
      <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px;">
        <div>
          <label style="font-size: 0.68rem; font-weight: 700; color: #64748b; display: block;">HEX</label>
          <input type="text" class="bk-c-hex" value="${c.hex}" placeholder="#009688" style="width: 100%; box-sizing: border-box; padding: 5px 7px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.76rem; font-family: ui-monospace, monospace;">
        </div>
        <div>
          <label style="font-size: 0.68rem; font-weight: 700; color: #64748b; display: block;">RGB</label>
          <input type="text" class="bk-c-rgb" value="${c.rgb}" placeholder="rgb(0, 150, 136)" style="width: 100%; box-sizing: border-box; padding: 5px 7px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.76rem; font-family: ui-monospace, monospace;">
        </div>
        <div>
          <label style="font-size: 0.68rem; font-weight: 700; color: #64748b; display: block;">HSL</label>
          <input type="text" class="bk-c-hsl" value="${c.hsl}" placeholder="hsl(174, 100%, 29%)" style="width: 100%; box-sizing: border-box; padding: 5px 7px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.76rem; font-family: ui-monospace, monospace;">
        </div>
      </div>
      <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
        <span style="font-size: 0.68rem; font-weight: 700; color: #64748b;">Presets:</span>
        ${PRESET_COLORS.map(p => `<button type="button" class="bk-c-preset" data-hex="${p.hex}" title="${p.name} (${p.hex})" style="width: 18px; height: 18px; border-radius: 4px; border: 1px solid #cbd5e1; background: ${p.hex}; cursor: pointer; padding: 0;"></button>`).join('')}
      </div>
      <input type="text" class="bk-c-usage" value="${c.usage.replace(/"/g, '&quot;')}" placeholder="Description / purpose (e.g. Primary CTA buttons, active tabs)" style="width: 100%; box-sizing: border-box; padding: 5px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.76rem;">
    </div>
  `;

  const renderTypographyRowHtml = (ty, idx) => {
    const isPreset = FONT_PRESETS.some(p => p.value === ty.family);
    return `
      <div class="bk-typo-row" data-idx="${idx}" style="border: 1px solid #e2e8f0; border-radius: 10px; padding: 0.85rem; background: #f8fafc; display: flex; flex-direction: column; gap: 8px; font-family: inherit;">
        <div style="font-weight: 800; font-size: 0.88rem; color: #0f172a;">${ty.label}</div>
        <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 8px;">
          <div>
            <label style="font-size: 0.78rem; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">Font Family Preset</label>
            <select class="bk-t-preset" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.84rem; font-family: inherit; background: #fff;">
              ${FONT_PRESETS.map(p => `<option value="${p.value.replace(/"/g, '&quot;')}" ${ty.family === p.value ? 'selected' : ''}>${p.label}</option>`).join('')}
              <option value="custom" ${!isPreset ? 'selected' : ''}>Custom Font Family...</option>
            </select>
          </div>
          <div>
            <label style="font-size: 0.78rem; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">Custom Font Family (Optional)</label>
            <input type="text" class="bk-t-family" value="${ty.family.replace(/"/g, '&quot;')}" placeholder="e.g. 'Georgia', serif" style="width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.84rem; font-family: inherit;">
          </div>
        </div>
      </div>
    `;
  };

  const { value: formValues } = await Swal.fire({
    title: isEdit ? `Edit ${existingKit.name}` : 'Add New Brand Kit',
    width: '860px',
    html: `
      <div id="bk-modal-root" style="display:flex; flex-direction:column; gap:14px; text-align:left; max-height:72vh; overflow-y:auto; padding-right:4px;">
        <div>
          <label style="font-size:0.8rem; font-weight:700;">Brand Kit Name <span style="color:#dc2626;">*</span></label>
          <input id="swal-bk-name" class="swal2-input" value="${(existingKit?.name || '').replace(/"/g, '&quot;')}" placeholder="e.g. Acme Health Client Brand Kit" style="margin:4px 0 0 0; width:100%; box-sizing:border-box;">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div>
            <label style="font-size:0.8rem; font-weight:700;">Institution / External Client</label>
            <input id="swal-bk-client" class="swal2-input" value="${(existingKit?.institution_or_client || existingKit?.applicable_entity || '').replace(/"/g, '&quot;')}" placeholder="e.g. Acme Health Solutions" style="margin:4px 0 0 0; width:100%; box-sizing:border-box;">
          </div>
          <div>
            <label style="font-size:0.8rem; font-weight:700;">Applicable Entity / Division</label>
            <input id="swal-bk-entity" class="swal2-input" value="${(existingKit?.applicable_entity || '').replace(/"/g, '&quot;')}" placeholder="e.g. Healthcare & Training" style="margin:4px 0 0 0; width:100%; box-sizing:border-box;">
          </div>
        </div>
        <div>
          <label style="font-size:0.8rem; font-weight:700;">Official Branding Portal URL</label>
          <input id="swal-bk-portal" class="swal2-input" value="${(existingKit?.brandingPortalUrl || '').replace(/"/g, '&quot;')}" placeholder="https://branding.client.com" style="margin:4px 0 0 0; width:100%; box-sizing:border-box;">
        </div>
        <div>
          <label style="font-size:0.8rem; font-weight:700;">Description &amp; Guidelines Summary</label>
          <textarea id="swal-bk-desc" class="swal2-textarea" placeholder="Describe identity guidelines and visual character..." style="margin:4px 0 0 0; width:100%; height:64px; box-sizing:border-box;">${existingKit?.description || ''}</textarea>
        </div>

        <!-- Unlimited Synchronized Color Entries -->
        <div style="border-top:1px solid #e2e8f0; padding-top:10px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <strong style="font-size:0.88rem; color:#0f172a;">Brand Color Palette</strong>
            <button type="button" id="bk-add-color-btn" class="design-btn design-btn-secondary design-btn-sm">+ Add Color</button>
          </div>
          <div id="bk-colors-list" style="display:flex; flex-direction:column; gap:8px;">
            ${colorsState.length === 0
              ? '<div class="bk-colors-empty" style="font-size:0.8rem; color:#64748b; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:8px; padding:0.85rem; text-align:center;">No theme colors added yet. Click <strong>+ Add Color</strong> if you want to define a color palette.</div>'
              : colorsState.map(renderColorRowHtml).join('')}
          </div>
        </div>

        <!-- Structured Typography + Live Preview -->
        <div style="border-top:1px solid #e2e8f0; padding-top:10px;">
          <strong style="font-size:0.88rem; color:#0f172a; display:block; margin-bottom:8px;">Typography Configuration</strong>
          <div id="bk-typo-list" style="display:flex; flex-direction:column; gap:8px;">
            ${typographyState.map(renderTypographyRowHtml).join('')}
          </div>
          <div id="bk-typo-live-preview">
            ${renderTypographyPreviewCard(typographyState, existingKit?.name || 'Brand Kit')}
          </div>
        </div>
      </div>
    `,
    focusConfirm: false,
    showCancelButton: true,
    confirmButtonText: isEdit ? 'Save Changes' : 'Create Brand Kit',
    confirmButtonColor: '#059669',
    didOpen: () => {
      const root = document.getElementById('bk-modal-root');
      const colorsListEl = document.getElementById('bk-colors-list');
      const previewEl = document.getElementById('bk-typo-live-preview');

      const syncRowFromHex = (rowEl, hex) => {
        const norm = normalizeHex(hex);
        if (!norm) return;
        const rgb = hexToRgb(norm);
        const hsl = rgbToHsl(rgb.r, rgb.g, rgb.b);
        rowEl.querySelector('.bk-c-picker').value = norm;
        rowEl.querySelector('.bk-c-preview').style.background = norm;
        rowEl.querySelector('.bk-c-hex').value = norm;
        rowEl.querySelector('.bk-c-rgb').value = formatRgbString(rgb);
        rowEl.querySelector('.bk-c-hsl').value = formatHslString(hsl);
      };

      const bindColorRow = (rowEl) => {
        rowEl.querySelector('.bk-c-picker').addEventListener('input', (e) => syncRowFromHex(rowEl, e.target.value));
        rowEl.querySelector('.bk-c-hex').addEventListener('input', (e) => {
          const norm = normalizeHex(e.target.value);
          if (norm) {
            const rgb = hexToRgb(norm);
            const hsl = rgbToHsl(rgb.r, rgb.g, rgb.b);
            rowEl.querySelector('.bk-c-picker').value = norm;
            rowEl.querySelector('.bk-c-preview').style.background = norm;
            rowEl.querySelector('.bk-c-rgb').value = formatRgbString(rgb);
            rowEl.querySelector('.bk-c-hsl').value = formatHslString(hsl);
          }
        });
        rowEl.querySelector('.bk-c-rgb').addEventListener('input', (e) => {
          const rgb = parseRgbInput(e.target.value);
          if (rgb) {
            const hex = rgbToHex(rgb.r, rgb.g, rgb.b);
            const hsl = rgbToHsl(rgb.r, rgb.g, rgb.b);
            rowEl.querySelector('.bk-c-picker').value = hex;
            rowEl.querySelector('.bk-c-preview').style.background = hex;
            rowEl.querySelector('.bk-c-hex').value = hex;
            rowEl.querySelector('.bk-c-hsl').value = formatHslString(hsl);
          }
        });
        rowEl.querySelector('.bk-c-hsl').addEventListener('input', (e) => {
          const hsl = parseHslInput(e.target.value);
          if (hsl) {
            const rgb = hslToRgb(hsl.h, hsl.s, hsl.l);
            const hex = rgbToHex(rgb.r, rgb.g, rgb.b);
            rowEl.querySelector('.bk-c-picker').value = hex;
            rowEl.querySelector('.bk-c-preview').style.background = hex;
            rowEl.querySelector('.bk-c-hex').value = hex;
            rowEl.querySelector('.bk-c-rgb').value = formatRgbString(rgb);
          }
        });
        rowEl.querySelectorAll('.bk-c-preset').forEach((pBtn) => {
          pBtn.addEventListener('click', () => syncRowFromHex(rowEl, pBtn.getAttribute('data-hex')));
        });
        rowEl.querySelector('.bk-c-remove').addEventListener('click', () => {
          rowEl.remove();
          if (colorsListEl.querySelectorAll('.bk-color-row').length === 0) {
            colorsListEl.innerHTML = '<div class="bk-colors-empty" style="font-size:0.8rem; color:#64748b; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:8px; padding:0.85rem; text-align:center;">No theme colors added yet. Click <strong>+ Add Color</strong> if you want to define a color palette.</div>';
          }
          Swal.resetValidationMessage();
        });
      };

      colorsListEl.querySelectorAll('.bk-color-row').forEach(bindColorRow);

      document.getElementById('bk-add-color-btn').addEventListener('click', () => {
        colorsListEl.querySelector('.bk-colors-empty')?.remove();
        const idx = colorsListEl.querySelectorAll('.bk-color-row').length;
        const wrapper = document.createElement('div');
        wrapper.innerHTML = renderColorRowHtml(enrichColorEntry({ name: `Color ${idx + 1}`, token: 'Accent', hex: '#009688', usage: '' }), idx);
        const newRow = wrapper.firstElementChild;
        colorsListEl.appendChild(newRow);
        bindColorRow(newRow);
      });

      const refreshTypographyPreview = () => {
        const rows = Array.from(root.querySelectorAll('.bk-typo-row')).map((r, i) => ({
          ...typographyState[i],
          family: r.querySelector('.bk-t-family').value.trim() || typographyState[i].family,
        }));
        const kitName = document.getElementById('swal-bk-name').value.trim() || 'Brand Kit';
        previewEl.innerHTML = renderTypographyPreviewCard(rows, kitName);
      };

      root.querySelectorAll('.bk-typo-row').forEach((rowEl) => {
        const presetSel = rowEl.querySelector('.bk-t-preset');
        const famInput = rowEl.querySelector('.bk-t-family');
        presetSel.addEventListener('change', () => {
          if (presetSel.value !== 'custom') {
            famInput.value = presetSel.value;
          }
          refreshTypographyPreview();
        });
        famInput.addEventListener('input', () => {
          const match = FONT_PRESETS.find(p => p.value === famInput.value.trim());
          presetSel.value = match ? match.value : 'custom';
          refreshTypographyPreview();
        });
      });
      document.getElementById('swal-bk-name').addEventListener('input', refreshTypographyPreview);
    },
    preConfirm: () => {
      const name = document.getElementById('swal-bk-name').value.trim();
      const client = document.getElementById('swal-bk-client').value.trim();
      const entity = document.getElementById('swal-bk-entity').value.trim();
      const portal = document.getElementById('swal-bk-portal').value.trim();
      const description = document.getElementById('swal-bk-desc').value.trim();

      if (!name) {
        Swal.showValidationMessage('Brand Kit Name is required');
        return false;
      }
      if (portal && !portal.match(/^https?:\/\//i)) {
        Swal.showValidationMessage('Branding portal URL must be a valid URL starting with http:// or https://');
        return false;
      }

      const colorRows = Array.from(document.querySelectorAll('#bk-colors-list .bk-color-row'));
      const parsedColors = [];
      for (const row of colorRows) {
        const cName = row.querySelector('.bk-c-name').value.trim();
        const cRole = row.querySelector('.bk-c-role').value.trim() || 'Accent';
        const cHex = normalizeHex(row.querySelector('.bk-c-hex').value);
        const cUsage = row.querySelector('.bk-c-usage').value.trim();
        if (!cName) {
          Swal.showValidationMessage('Every color entry must have a name.');
          return false;
        }
        if (!cHex) {
          Swal.showValidationMessage(`Invalid HEX color for "${cName}". Use #RRGGBB format.`);
          return false;
        }
        parsedColors.push(enrichColorEntry({ name: cName, token: cRole, hex: cHex, usage: cUsage }));
      }

      const typoRows = Array.from(document.querySelectorAll('#bk-typo-list .bk-typo-row'));
      const updatedHeadBody = typoRows.map((row, idx) => {
        const prev = existingTypo[idx] || DEFAULT_TYPOGRAPHY_ROLES[idx];
        return {
          ...prev,
          label: idx === 0 ? (existingTypo[0]?.label || 'Primary Headings & Titles') : (existingTypo[1]?.label || 'Interface Body & Forms'),
          family: row.querySelector('.bk-t-family').value.trim() || prev.family,
        };
      });
      const parsedTypography = existingTypo.length > 2
        ? [...updatedHeadBody, ...existingTypo.slice(2)]
        : updatedHeadBody;

      const payload = {
        name,
        institution_or_client: client || 'Internal / RLabZ',
        applicable_entity: entity || client || 'RLabZ Global',
        branding_portal_url: portal || null,
        description: description || 'Approved brand identity guidelines and asset package.',
        brand_colors: parsedColors,
        typography: parsedTypography,
      };

      if (!isEdit) {
        payload.guidelines = [
          { topic: 'Logo Isolation', rule: 'Maintain minimum 20% clearspace around the primary logo at all times.' },
          { topic: 'Color Consistency', rule: 'Only use verified brand tokens in production deliverables.' },
        ];
        payload.downloadable_kits = [];
      }

      return payload;
    },
  });

  return formValues || null;
}

/**
 * Copy text to clipboard with fallback for non-HTTPS contexts.
 */
export async function copyTextToClipboard(text) {
  if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(text);
    return;
  }
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.style.position = 'fixed';
  ta.style.left = '-9999px';
  document.body.appendChild(ta);
  ta.select();
  document.execCommand('copy');
  document.body.removeChild(ta);
}

/**
 * Generate dynamic CSS custom properties (:root) from a Brand Kit's saved colors and typography.
 */
export function generateBrandKitCss(kit) {
  const colors = Array.isArray(kit?.brandColors) ? kit.brandColors : [];
  const typography = Array.isArray(kit?.typography) ? kit.typography : [];
  const usedNames = new Set();

  const colorLines = colors.map((rawC, idx) => {
    const c = enrichColorEntry(rawC);
    const baseSource = (c.name || c.token || `color-${idx + 1}`)
      .toLowerCase()
      .replace(/^--/, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '') || `color-${idx + 1}`;
    let varName = baseSource.startsWith('brand-') ? `--${baseSource}` : `--brand-${baseSource}`;
    if (usedNames.has(varName)) {
      let n = 2;
      while (usedNames.has(`${varName}-${n}`)) n++;
      varName = `${varName}-${n}`;
    }
    usedNames.add(varName);
    return `  ${varName}: ${c.hex};`;
  });

  const headingFam = typography[0]?.family || DEFAULT_TYPOGRAPHY_ROLES[0].family;
  const bodyFam = typography[1]?.family || typography[0]?.family || DEFAULT_TYPOGRAPHY_ROLES[1].family;

  const lines = [
    ...colorLines,
    `  --font-heading: ${headingFam};`,
    `  --font-body: ${bodyFam};`,
  ];

  return `:root {\n${lines.join('\n')}\n}`;
}

/**
 * Format readable complete Brand Kit details for developer/designer handoff copy.
 */
export function formatBrandKitDetailsText(kit) {
  if (!kit) return '';
  const colors = (Array.isArray(kit.brandColors) ? kit.brandColors : []).map(enrichColorEntry);
  const typography = Array.isArray(kit.typography) ? kit.typography : [];
  const guidelines = Array.isArray(kit.guidelines) ? kit.guidelines : [];

  const sections = [];
  sections.push(`BRAND KIT: ${kit.name || 'Untitled Brand Kit'}`);
  sections.push(`Status: ${kit.is_active === false ? 'Archived' : 'Active'}`);
  if (kit.institution_or_client || kit.applicable_entity) {
    sections.push(`Client / Entity: ${kit.institution_or_client || kit.applicable_entity}`);
  }
  if (kit.description) {
    sections.push(`Description: ${kit.description}`);
  }

  if (colors.length > 0) {
    sections.push('\nCOLORS:');
    colors.forEach(c => {
      sections.push(`- ${c.name} (${c.token}): ${c.hex} | ${c.rgb} | ${c.hsl}${c.usage ? ` — ${c.usage}` : ''}`);
    });
  } else {
    sections.push('\nCOLORS: None defined');
  }

  const headingFam = typography[0]?.family || DEFAULT_TYPOGRAPHY_ROLES[0].family;
  const bodyFam = typography[1]?.family || typography[0]?.family || DEFAULT_TYPOGRAPHY_ROLES[1].family;
  sections.push('\nTYPOGRAPHY:');
  sections.push(`- Heading Font: ${headingFam}`);
  sections.push(`- Body Font: ${bodyFam}`);

  if (guidelines.length > 0) {
    sections.push('\nGUIDELINES:');
    guidelines.forEach(g => {
      if (typeof g === 'string') sections.push(`- ${g}`);
      else if (g) sections.push(`- ${g.topic || 'Rule'}: ${g.rule || ''}`);
    });
  }

  return sections.join('\n');
}
