import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import { renderPagination, setupPaginationListeners } from '../utils/pagination.js';

export async function OperationalCosts(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const fmtDate = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt) ? d : dt.toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' });
  };

  let allCosts = [];
  let renewalHistory = [];
  const urlParams = new URLSearchParams(window.location.search);
  const initialType = (urlParams.get('type') || 'all').toLowerCase();
  const validTypes = ['ssl', 'domain', 'api', 'hosting', 'maintenance', 'all'];
  let currentFilter = validTypes.includes(initialType) ? initialType : 'all';

  let costsCurrentPage = 1;
  let sslCurrentPage = 1;
  const itemsPerPage = 10;

  container.innerHTML = `
    <div class="fin-page-header">
      <div style="display:flex; justify-content:space-between; align-items:center; width: 100%;">
        <div>
          <h1>Operational & Infrastructure Costs</h1>
          <p>Manage project-specific Hosting, Domain, SSL, API services, and Maintenance</p>
        </div>
        <div style="display:flex; gap:0.5rem;">
          <button class="fin-btn primary" id="record-resource-btn">+ Record Resource</button>
          <button class="fin-btn secondary" id="record-maintenance-btn" style="background:#475569; color:#fff;">+ Record Maintenance & Support</button>
        </div>
      </div>
    </div>

    <div class="fin-panel">
      <div class="fin-panel-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div class="fin-panel-title">Operational Costs Ledger</div>
        <div class="fin-filters" style="display:flex; gap:0.5rem;">
          <select class="fin-input" id="type-filter" style="width:200px; padding:0.25rem 0.5rem; height:auto;">
            <option value="ssl" ${currentFilter === 'ssl' ? 'selected' : ''}>SSL</option>
            <option value="domain" ${currentFilter === 'domain' ? 'selected' : ''}>Domain</option>
            <option value="api" ${currentFilter === 'api' ? 'selected' : ''}>API</option>
            <option value="hosting" ${currentFilter === 'hosting' ? 'selected' : ''}>Hosting</option>
            <option value="maintenance" ${currentFilter === 'maintenance' ? 'selected' : ''}>Maintenance & Support</option>
            <option value="all" ${currentFilter === 'all' ? 'selected' : ''}>All</option>
          </select>
        </div>
      </div>
      <div class="fin-table-wrap">
        <table class="fin-table">
          <thead>
            <tr>
              <th>Project</th>
              <th>Category</th>
              <th>Details/Provider</th>
              <th>Amount</th>
              <th>Start/Purchase Date</th>
              <th>Expiry Date</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody id="opcosts-tbody">
            <tr><td colspan="8" style="text-align:center;padding:3rem;color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Loading operational costs...</td></tr>
          </tbody>
        </table>
      </div>
      <div id="pagination-container-costs"></div>
    </div>
    
    <div class="fin-panel" style="margin-top:2rem;">
      <div class="fin-panel-header">
        <div class="fin-panel-title">Renewal History</div>
        <div class="fin-panel-subtitle">Historical record of operational renewals</div>
      </div>
      <div class="fin-table-wrap">
        <table class="fin-table" style="font-size: 0.85rem">
          <thead>
            <tr>
              <th>Date</th>
              <th>Project / Details</th>
              <th>Type</th>
              <th>Prev Expiry</th>
              <th>New Expiry</th>
              <th>Amount</th>
              <th>Reference</th>
              <th>Renewed By</th>
            </tr>
          </thead>
          <tbody id="ssl-history-tbody">
            <tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-muted)">Loading renewal history...</td></tr>
          </tbody>
        </table>
      </div>
      <div id="pagination-container-ssl"></div>
    </div>
  `;

  const renderTable = () => {
    const tbody = container.querySelector('#opcosts-tbody');
    let filtered = allCosts;

    if (currentFilter !== 'all') {
      filtered = allCosts.filter(c => c.category_raw === currentFilter);
    }

    if (filtered.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:2rem">No records found for the selected filter</td></tr>';
      container.querySelector('#pagination-container-costs').innerHTML = '';
      return;
    }

    const totalPages = Math.ceil(filtered.length / itemsPerPage);
    if (costsCurrentPage > totalPages && totalPages > 0) costsCurrentPage = totalPages;

    const start = (costsCurrentPage - 1) * itemsPerPage;
    const paginated = filtered.slice(start, start + itemsPerPage);

    tbody.innerHTML = paginated.map((cost, index) => {
      const absIndex = start + index;
      const isExpired = cost.expiryDate && new Date(cost.expiryDate) < new Date();

      let displayDetails = cost.details;
      let displayExpiry = fmtDate(cost.expiryDate);
      let statusBadge = '<span class="fin-badge neutral">Active</span>';

      if (cost.category_raw === 'ssl') {
        if (cost.domain && cost.domain !== 'Domain not configured') {
          const href = cost.sslData && cost.sslData.ssl_url ? cost.sslData.ssl_url : `https://${cost.domain}`;
          displayDetails = `${cost.details}<br><a href="${href}" target="_blank" onclick="event.stopPropagation()" style="color:var(--primary);text-decoration:none;font-weight:600;">${cost.domain}</a>`;
        } else {
          displayDetails = `${cost.details}<br><span style="color:var(--text-muted);font-style:italic;">${cost.domain}</span>`;
        }

        if (cost.sslData) {
          displayExpiry = cost.sslData.expiry_date ? fmtDate(cost.sslData.expiry_date) : '-';

          if (cost.sslData.error) {
            statusBadge = '<span class="fin-badge danger">Unable to Fetch SSL</span>';
          } else if (cost.sslData.status === 'Expired') {
            statusBadge = '<span class="fin-badge danger">Expired</span>';
          } else if (cost.sslData.status === 'Critical') {
            statusBadge = '<span class="fin-badge danger">Critical</span>';
          } else if (cost.sslData.status === 'Expiring Soon') {
            statusBadge = '<span class="fin-badge warning">Expiring Soon</span>';
          } else {
            statusBadge = '<span class="fin-badge success">Active</span>';
          }
        } else {
          // Fallback if no sslData
          if (!cost.expiryDate) {
            statusBadge = '<span class="fin-badge neutral">No Expiry Set</span>';
          } else {
            const daysRemaining = Math.ceil((new Date(cost.expiryDate) - new Date()) / (1000 * 60 * 60 * 24));
            if (daysRemaining <= 0) statusBadge = '<span class="fin-badge danger">Expired</span>';
            else if (daysRemaining <= 7) statusBadge = '<span class="fin-badge danger">Critical</span>';
            else if (daysRemaining <= 30) statusBadge = '<span class="fin-badge warning">Expiring Soon</span>';
            else statusBadge = '<span class="fin-badge success">Active</span>';
          }
        }
      } else {
        if (!cost.expiryDate) {
          statusBadge = '<span class="fin-badge neutral">No Expiry Set</span>';
        } else {
          const daysRemaining = Math.ceil((new Date(cost.expiryDate) - new Date()) / (1000 * 60 * 60 * 24));
          if (daysRemaining <= 0) statusBadge = '<span class="fin-badge danger">Expired</span>';
          else if (daysRemaining <= 30) statusBadge = '<span class="fin-badge warning">Expiring Soon</span>';
          else statusBadge = '<span class="fin-badge success">Active</span>';
        }
      }

      const actionHtml = (cost.category_raw === 'ssl' || cost.category_raw === 'domain' || cost.category_raw === 'hosting') ?
        `<button class="fin-btn outline sm renew-btn" data-index="${absIndex}" data-pfid="${cost.pfid}" data-hcid="${cost.hcid}" data-type="${cost.category_raw}">Renew</button>` : '-';

      return `
      <tr class="clickable-row" data-project-id="${cost.projectId}" style="cursor: pointer;">
        <td><div style="font-weight:600">${cost.project}</div></td>
        <td><span class="fin-badge indigo">${cost.category}</span></td>
        <td style="max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${displayDetails}</td>
        <td style="font-weight:700">${fmt(cost.amount)}</td>
        <td>${fmtDate(cost.startDate)}</td>
        <td>${displayExpiry}</td>
        <td>${statusBadge}</td>
        <td>${actionHtml}</td>
      </tr>
      `;
    }).join('');

    bindRenewEvents(filtered);

    const paginationContainer = container.querySelector('#pagination-container-costs');
    paginationContainer.innerHTML = renderPagination(filtered.length, costsCurrentPage, itemsPerPage);
    setupPaginationListeners(paginationContainer, (page) => {
      costsCurrentPage = page;
      renderTable();
    });
  };

  const bindRenewEvents = (filteredList = allCosts) => {
    container.querySelectorAll('.renew-btn').forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const absIndex = parseInt(btn.dataset.index, 10);
        const hcid = btn.dataset.hcid;
        const cost = (!isNaN(absIndex) && filteredList[absIndex] && String(filteredList[absIndex].hcid) === String(hcid))
          ? filteredList[absIndex]
          : allCosts.find(c => String(c.hcid) === String(hcid));
        if (!cost) return;

        btn.disabled = true;
        try {
          await openResourceModal(cost.pfid, cost.category_raw, cost.details, true, cost.hcid);
        } finally {
          btn.disabled = false;
        }
      });
    });

    container.querySelectorAll('.clickable-row').forEach(row => {
      row.addEventListener('click', () => {
        const projectId = row.dataset.projectId;
        if (projectId) {
          router.push('/finance/projects/' + projectId);
        }
      });
    });
  };

  const loadData = async () => {
    try {
      const [allProjects, sslResponse] = await Promise.all([
        financeService.getProjectFinances(),
        financeService._fetch('/finance/ssl-status').catch(() => ({ ssl_status: [] }))
      ]);
      const sslStatuses = sslResponse?.ssl_status || [];
      allCosts = [];

      allProjects.forEach(p => {
        const pf = p.project_finance;
        if (!pf) return;
        const projName = p.title || 'Unknown Project';

        if (pf.hosting_charges && pf.hosting_charges.length > 0) {
          pf.hosting_charges.forEach(hc => {
            const isSsl = hc.charge_type === 'ssl';
            const domain = hc.domain_name || 'Domain not configured';
            const sslData = isSsl ? sslStatuses.find(s => s.project_id === p.id) : null;

            allCosts.push({
              hcid: hc.id,
              projectId: p.id,
              pfid: pf.id,
              project: projName,
              category: (hc.charge_type || 'hosting').toUpperCase(),
              category_raw: hc.charge_type || 'hosting',
              details: hc.reference_details || hc.provider || 'Internal/Unknown',
              domain: domain,
              sslData: sslData,
              amount: parseFloat(hc.amount) || 0,
              startDate: hc.purchase_date,
              expiryDate: hc.expiry_date
            });
          });
        }

        if (pf.maintenance_support_charges && pf.maintenance_support_charges.length > 0) {
          pf.maintenance_support_charges.forEach(mc => {
            allCosts.push({
              mcid: mc.id,
              projectId: p.id,
              pfid: pf.id,
              project: projName,
              category: 'MAINTENANCE & SUPPORT',
              category_raw: 'maintenance',
              details: mc.description || 'Maintenance Contract',
              domain: null,
              sslData: null,
              amount: parseFloat(mc.amount) || 0,
              startDate: mc.start_date,
              expiryDate: mc.end_date
            });
          });
        }
      });

      // Sort: Expiring earliest first
      allCosts.sort((a, b) => {
        if (!a.expiryDate) return 1;
        if (!b.expiryDate) return -1;
        return new Date(a.expiryDate) - new Date(b.expiryDate);
      });

      renderTable();

      try {
        renewalHistory = await financeService._fetch('/finance/ssl-renewal-history') || [];
        renderRenewalHistory();
      } catch (err) {
        console.error('Failed to load SSL history:', err);
      }
    } catch (e) {
      container.querySelector('#opcosts-tbody').innerHTML = `<tr><td colspan="8" style="text-align:center;color:#ef4444;padding:2rem">Failed to load operational costs: ${e.message} <button class="fin-btn outline sm" onclick="window.location.reload()" style="margin-left:10px">Retry</button></td></tr>`;
    }
  };

  const renderRenewalHistory = () => {
    const tbody = container.querySelector('#ssl-history-tbody');
    if (!tbody) return;
    if (renewalHistory.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:2rem">No SSL renewals found</td></tr>';
      container.querySelector('#pagination-container-ssl').innerHTML = '';
      return;
    }

    const totalPages = Math.ceil(renewalHistory.length / itemsPerPage);
    if (sslCurrentPage > totalPages && totalPages > 0) sslCurrentPage = totalPages;

    const start = (sslCurrentPage - 1) * itemsPerPage;
    const paginated = renewalHistory.slice(start, start + itemsPerPage);

    tbody.innerHTML = paginated.map(h => {
      let badgeType = 'default';
      let typeLabel = 'SSL';
      if (h.hosting_details && h.hosting_details.toLowerCase().includes('domain')) {
        badgeType = 'warning';
        typeLabel = 'Domain';
      } else if (h.hosting_details && (h.hosting_details.toLowerCase().includes('hosting') || h.hosting_details.toLowerCase().includes('aws') || h.hosting_details.toLowerCase().includes('droplet'))) {
        badgeType = 'primary';
        typeLabel = 'Hosting';
      }

      return `
      <tr>
        <td>${fmtDate(h.renewal_date)}</td>
        <td>
          <div style="font-weight:600">${h.project_name || 'Unknown Project'}</div>
          <div style="font-size:0.75rem; color:var(--text-muted)">${h.hosting_details || ''}</div>
        </td>
        <td><span class="fin-badge ${badgeType}">${typeLabel}</span></td>
        <td style="color:var(--text-muted)">${fmtDate(h.previous_expiry_date)}</td>
        <td style="font-weight:600">${fmtDate(h.new_expiry_date)}</td>
        <td style="font-weight:700">${fmt(h.renewal_amount)}</td>
        <td style="font-family:monospace">${h.payment_reference || '-'}</td>
        <td>${h.renewed_by_name || 'System'}</td>
      </tr>
      `;
    }).join('');

    const paginationContainer = container.querySelector('#pagination-container-ssl');
    paginationContainer.innerHTML = renderPagination(renewalHistory.length, sslCurrentPage, itemsPerPage);
    setupPaginationListeners(paginationContainer, (page) => {
      sslCurrentPage = page;
      renderRenewalHistory();
    });
  };

  container.querySelector('#type-filter').addEventListener('change', (e) => {
    currentFilter = e.target.value;
    costsCurrentPage = 1;
    renderTable();
  });

  const openResourceModal = async (defaultPfId = '', defaultType = 'ssl', defaultProvider = '', isRenewal = false, hcid = null) => {
    const projects = await financeService.getProjectFinances();
    const validProjects = projects.filter(p => p.project_finance && p.project_finance.id);

    const modal = document.createElement('div');
    modal.className = 'fin-modal-overlay';
    modal.innerHTML = `
      <div class="fin-modal" style="max-width: 500px;">
        <h3 style="margin:0 0 1rem">${isRenewal ? 'Renew Resource' : 'Record Resource Payment'}</h3>
        <div class="fin-form-group">
          <label>Project</label>
          <select class="fin-input" id="rr-project" ${isRenewal ? 'disabled' : ''}>
            <option value="">Select Project</option>
            ${validProjects.map(p => `<option value="${p.project_finance.id}" ${p.project_finance.id == defaultPfId ? 'selected' : ''}>${p.title}</option>`).join('')}
          </select>
        </div>
        <div class="fin-form-group">
          <label>Resource Type</label>
          <select class="fin-input" id="rr-type" ${isRenewal ? 'disabled' : ''}>
            <option value="ssl" ${defaultType === 'ssl' ? 'selected' : ''}>SSL Certificate</option>
            <option value="domain" ${defaultType === 'domain' ? 'selected' : ''}>Domain</option>
            <option value="api" ${defaultType === 'api' ? 'selected' : ''}>API Service</option>
            <option value="hosting" ${defaultType === 'hosting' ? 'selected' : ''}>Hosting / Server</option>
          </select>
        </div>
        <div id="rr-pool-info" style="display:none; font-size:0.825rem; color:var(--text-muted); margin-bottom:0.75rem; padding:0.5rem 0.75rem; background:var(--bg-light, #f8fafc); border-radius:6px; line-height:1.5;"></div>
        <div id="rr-pool-warning" style="display:none; color:#dc2626; font-size:0.8rem; font-weight:500; margin-bottom:0.75rem; padding:0.5rem 0.75rem; background:#fee2e2; border:1px solid #fca5a5; border-radius:6px;"></div>
        <div class="fin-form-group">
          <label>Amount ${isRenewal ? '(Renewal Amount)' : ''}</label>
          <input type="number" class="fin-input" id="rr-amount" step="0.01" required>
        </div>
        <div style="display:flex; gap:1rem;">
          <div class="fin-form-group" style="flex:1">
            <label>${isRenewal ? 'Renewal Date' : 'Purchase Date'}</label>
            <input type="date" class="fin-input" id="rr-purchase" value="${new Date().toISOString().split('T')[0]}" required>
          </div>
          <div class="fin-form-group" style="flex:1">
            <label>New Expiry Date</label>
            <input type="date" class="fin-input" id="rr-expiry" required>
          </div>
        </div>
        <div class="fin-form-group">
          <label>Provider / Reference Details</label>
          <input type="text" class="fin-input" id="rr-ref" placeholder="e.g. AWS, GoDaddy, Txn ID">
        </div>
        <div class="fin-form-actions" style="margin-top:1rem">
          <button class="fin-btn primary" id="confirm-rr">Save Record</button>
          <button class="fin-btn outline" id="cancel-rr">Cancel</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    const rrProjectSelect = modal.querySelector('#rr-project');
    const rrTypeSelect = modal.querySelector('#rr-type');
    const rrRefInput = modal.querySelector('#rr-ref');
    if (defaultPfId) rrProjectSelect.value = String(defaultPfId);
    if (defaultType) rrTypeSelect.value = defaultType;
    rrRefInput.value = defaultProvider || '';
    const rrAmountInput = modal.querySelector('#rr-amount');
    const rrPoolInfoEl = modal.querySelector('#rr-pool-info');
    const rrPoolWarningEl = modal.querySelector('#rr-pool-warning');

    const updateRrPoolState = () => {
      const selectedPfId = rrProjectSelect.value;
      const selectedProj = validProjects.find(p => String(p.project_finance?.id) === String(selectedPfId));

      if (!selectedProj || !selectedProj.project_finance) {
        rrPoolInfoEl.style.display = 'none';
        rrPoolWarningEl.style.display = 'none';
        rrAmountInput.style.borderColor = '';
        return;
      }

      const pf = selectedProj.project_finance;
      const overheadBudget = parseFloat(pf.overhead_budget) || 0;
      const consumedOverhead = parseFloat(pf.consumed_overhead) || 0;
      const remainingOverhead = parseFloat(pf.remaining_overhead) || 0;

      rrPoolInfoEl.innerHTML = `Overhead Budget Pool: <strong>${fmt(overheadBudget)}</strong> | Consumed: <span style="color:#ef4444;font-weight:600;">${fmt(consumedOverhead)}</span> | Remaining: <span style="color:#10b981;font-weight:600;">${fmt(remainingOverhead)}</span>`;
      rrPoolInfoEl.style.display = 'block';

      const enteredAmt = parseFloat(rrAmountInput.value);
      if (!isNaN(enteredAmt) && enteredAmt > 0 && enteredAmt > remainingOverhead) {
        const exceeded = enteredAmt - remainingOverhead;
        rrPoolWarningEl.textContent = `⚠ Warning: Entered amount (${fmt(enteredAmt)}) exceeds remaining overhead budget pool (${fmt(remainingOverhead)}) by ${fmt(exceeded)}.`;
        rrPoolWarningEl.style.display = 'block';
        rrAmountInput.style.borderColor = '#ef4444';
      } else {
        rrPoolWarningEl.style.display = 'none';
        rrAmountInput.style.borderColor = '';
      }
    };

    rrProjectSelect.addEventListener('change', updateRrPoolState);
    rrAmountInput.addEventListener('input', updateRrPoolState);
    updateRrPoolState();

    modal.querySelector('#cancel-rr').addEventListener('click', () => modal.remove());
    modal.querySelector('#confirm-rr').addEventListener('click', async () => {
      const pfid = modal.querySelector('#rr-project').value;
      const type = modal.querySelector('#rr-type').value;
      const amt = parseFloat(modal.querySelector('#rr-amount').value);

      if (!pfid || !type || isNaN(amt) || amt < 0) {
        alert('Please fill all required fields properly.');
        return;
      }

      const confirmBtn = modal.querySelector('#confirm-rr');
      const originalText = confirmBtn.textContent;
      confirmBtn.disabled = true;
      confirmBtn.textContent = 'Saving...';

      try {
        let res;
        if (isRenewal && hcid) {
          res = await financeService.renewSsl(hcid, {
            renewal_date: modal.querySelector('#rr-purchase').value,
            new_expiry_date: modal.querySelector('#rr-expiry').value,
            renewal_amount: amt,
            payment_reference: modal.querySelector('#rr-ref').value,
            remarks: 'Renewal'
          });
        } else {
          res = await financeService.addResourceCost({
            project_finance_id: pfid,
            charge_type: type,
            amount: amt,
            purchase_date: modal.querySelector('#rr-purchase').value,
            expiry_date: modal.querySelector('#rr-expiry').value,
            reference_details: modal.querySelector('#rr-ref').value
          });
        }
        if (res?.overhead_check?.warning) {
          alert(res.overhead_check.warning);
        }
        modal.remove();
        loadData();
      } catch (err) {
        alert('Failed to save resource record: ' + err.message);
        confirmBtn.disabled = false;
        confirmBtn.textContent = originalText;
      }
    });
  };

  const openMaintenanceModal = async () => {
    const projects = await financeService.getProjectFinances();
    const validProjects = projects.filter(p => p.project_finance && p.project_finance.id);

    const modal = document.createElement('div');
    modal.className = 'fin-modal-overlay';
    modal.innerHTML = `
      <div class="fin-modal" style="max-width: 500px;">
        <h3 style="margin:0 0 1rem">Record Maintenance & Support</h3>
        <div class="fin-form-group">
          <label>Project</label>
          <select class="fin-input" id="rm-project">
            <option value="">Select Project</option>
            ${validProjects.map(p => `<option value="${p.project_finance.id}">${p.title}</option>`).join('')}
          </select>
        </div>
        <div id="rm-pool-info" style="display:none; font-size:0.825rem; color:var(--text-muted); margin-bottom:0.75rem; padding:0.5rem 0.75rem; background:var(--bg-light, #f8fafc); border-radius:6px; line-height:1.5;"></div>
        <div id="rm-pool-warning" style="display:none; color:#dc2626; font-size:0.8rem; font-weight:500; margin-bottom:0.75rem; padding:0.5rem 0.75rem; background:#fee2e2; border:1px solid #fca5a5; border-radius:6px;"></div>
        <div class="fin-form-group">
          <label>Amount</label>
          <input type="number" class="fin-input" id="rm-amount" step="0.01" required>
        </div>
        <div style="display:flex; gap:1rem;">
          <div class="fin-form-group" style="flex:1">
            <label>Start Date</label>
            <input type="date" class="fin-input" id="rm-start" value="${new Date().toISOString().split('T')[0]}" required>
          </div>
          <div class="fin-form-group" style="flex:1">
            <label>End Date</label>
            <input type="date" class="fin-input" id="rm-end">
          </div>
        </div>
        <div class="fin-form-group">
          <label>Description</label>
          <textarea class="fin-input" id="rm-desc" rows="2" placeholder="Support period details..."></textarea>
        </div>
        <div class="fin-form-actions" style="margin-top:1rem">
          <button class="fin-btn primary" id="confirm-rm">Save Maintenance</button>
          <button class="fin-btn outline" id="cancel-rm">Cancel</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    const rmProjectSelect = modal.querySelector('#rm-project');
    const rmAmountInput = modal.querySelector('#rm-amount');
    const rmPoolInfoEl = modal.querySelector('#rm-pool-info');
    const rmPoolWarningEl = modal.querySelector('#rm-pool-warning');

    const updateRmPoolState = () => {
      const selectedPfId = rmProjectSelect.value;
      const selectedProj = validProjects.find(p => String(p.project_finance?.id) === String(selectedPfId));

      if (!selectedProj || !selectedProj.project_finance) {
        rmPoolInfoEl.style.display = 'none';
        rmPoolWarningEl.style.display = 'none';
        rmAmountInput.style.borderColor = '';
        return;
      }

      const pf = selectedProj.project_finance;
      const overheadBudget = parseFloat(pf.overhead_budget) || 0;
      const consumedOverhead = parseFloat(pf.consumed_overhead) || 0;
      const remainingOverhead = parseFloat(pf.remaining_overhead) || 0;

      rmPoolInfoEl.innerHTML = `Overhead Budget Pool: <strong>${fmt(overheadBudget)}</strong> | Consumed: <span style="color:#ef4444;font-weight:600;">${fmt(consumedOverhead)}</span> | Remaining: <span style="color:#10b981;font-weight:600;">${fmt(remainingOverhead)}</span>`;
      rmPoolInfoEl.style.display = 'block';

      const enteredAmt = parseFloat(rmAmountInput.value);
      if (!isNaN(enteredAmt) && enteredAmt > 0 && enteredAmt > remainingOverhead) {
        const exceeded = enteredAmt - remainingOverhead;
        rmPoolWarningEl.textContent = `⚠ Warning: Entered amount (${fmt(enteredAmt)}) exceeds remaining overhead budget pool (${fmt(remainingOverhead)}) by ${fmt(exceeded)}.`;
        rmPoolWarningEl.style.display = 'block';
        rmAmountInput.style.borderColor = '#ef4444';
      } else {
        rmPoolWarningEl.style.display = 'none';
        rmAmountInput.style.borderColor = '';
      }
    };

    rmProjectSelect.addEventListener('change', updateRmPoolState);
    rmAmountInput.addEventListener('input', updateRmPoolState);
    updateRmPoolState();

    modal.querySelector('#cancel-rm').addEventListener('click', () => modal.remove());
    modal.querySelector('#confirm-rm').addEventListener('click', async () => {
      const pfid = modal.querySelector('#rm-project').value;
      const amt = parseFloat(modal.querySelector('#rm-amount').value);

      if (!pfid || isNaN(amt) || amt < 0) {
        alert('Please fill all required fields properly.');
        return;
      }

      const confirmBtn = modal.querySelector('#confirm-rm');
      const originalText = confirmBtn.textContent;
      confirmBtn.disabled = true;
      confirmBtn.textContent = 'Saving...';

      try {
        const res = await financeService.addMaintenanceCost({
          project_finance_id: pfid,
          amount: amt,
          start_date: modal.querySelector('#rm-start').value,
          end_date: modal.querySelector('#rm-end').value || null,
          description: modal.querySelector('#rm-desc').value
        });
        if (res?.overhead_check?.warning) {
          alert(res.overhead_check.warning);
        }
        modal.remove();
        loadData();
      } catch (err) {
        alert('Failed to save maintenance record: ' + err.message);
        confirmBtn.disabled = false;
        confirmBtn.textContent = originalText;
      }
    });
  };

  container.querySelector('#record-resource-btn').addEventListener('click', () => openResourceModal());
  container.querySelector('#record-maintenance-btn').addEventListener('click', () => openMaintenanceModal());

  loadData();

  return container;
}

export default OperationalCosts;
