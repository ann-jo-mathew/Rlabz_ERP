import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import { renderPagination, setupPaginationListeners } from '../utils/pagination.js';

export async function DesignPayroll(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(n) || 0);
  const fmtWhole = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(Number(n) || 0);
  const fmtDate = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt.getTime()) ? d : dt.toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' });
  };
  const fmtDateTime = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt.getTime()) ? d : dt.toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' });
  };
  const esc = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  let studentsData = [];
  let eligibleDesigners = [];
  let allProjectsList = [];
  let externalDesignPools = [];
  let budgetState = { total_allocated: 0, total_paid: 0, remaining_budget: 0, history: [] };
  let ratesState = [];
  let rateHistory = [];
  let currentPage = 1;
  const itemsPerPage = 10;

  // ─── Render Top KPIs & Rate Strip ──────────────────────────────
  const renderBudgetAndRates = () => {
    const kpiStrip = container.querySelector('#design-kpi-strip');
    const rateStrip = container.querySelector('#design-rate-strip');
    if (!kpiStrip) return;

    const totalAllocated = Number(budgetState.total_allocated || 0);
    const totalPaid = Number(budgetState.total_paid || 0);
    const remainingBudget = Number(budgetState.remaining_budget ?? (totalAllocated - totalPaid));
    const totalPendingPayable = studentsData.reduce((sum, s) => sum + Number(s.remaining_payable || 0), 0);

    const isDepleted = remainingBudget <= 0;
    const isLowBudget = !isDepleted && ((totalAllocated > 0 && remainingBudget <= totalAllocated * 0.2) || remainingBudget < 1000);
    const remainingCardClass = isDepleted ? 'danger' : (isLowBudget ? 'warning' : 'dark-green');
    const remainingSub = isDepleted
      ? (totalAllocated === 0 ? 'No studio budget allocated yet' : 'Studio design budget depleted')
      : (isLowBudget ? 'Low budget alert — approaching ₹0' : 'Available studio design pool');

    kpiStrip.innerHTML = `
      <div class="fin-kpi-card blue">
        <div class="kpi-label">Total Design Budget</div>
        <div class="kpi-value">${fmtWhole(totalAllocated)}</div>
        <div class="kpi-sub">Cumulative studio pool allocated</div>
      </div>
      <div class="fin-kpi-card teal">
        <div class="kpi-label">Total Paid Out</div>
        <div class="kpi-value">${fmtWhole(totalPaid)}</div>
        <div class="kpi-sub">Disbursed across design payouts</div>
      </div>
      <div class="fin-kpi-card ${remainingCardClass}">
        <div class="kpi-label">Remaining Design Budget</div>
        <div class="kpi-value">${fmtWhole(remainingBudget)}</div>
        <div class="kpi-sub">${remainingSub}</div>
      </div>
      <div class="fin-kpi-card ${totalPendingPayable > 0 ? 'warning' : 'primary'}">
        <div class="kpi-label">Pending Verified Payable</div>
        <div class="kpi-value">${fmtWhole(totalPendingPayable)}</div>
        <div class="kpi-sub">Based on Design Head approved tickets</div>
      </div>
    `;

    if (rateStrip) {
      rateStrip.innerHTML = (ratesState || []).map(r => `
        <div style="display:flex; align-items:center; justify-content:space-between; gap:0.75rem; background:var(--bg-main); border:1px solid var(--border-color); border-radius:8px; padding:0.55rem 0.85rem; flex:1; min-width:175px;">
          <span style="font-size:0.78rem; color:var(--text-muted); font-weight:600;">${esc(r.label)}</span>
          <span style="font-size:0.9rem; font-weight:800; color:var(--primary); font-family:monospace;">${fmtWhole(r.unit_rate)}</span>
        </div>
      `).join('');
    }
  };

  // ─── Render Payroll Table ──────────────────────────────────────
  const renderTable = () => {
    const tbody = container.querySelector('#design-payroll-tbody');
    const noResults = container.querySelector('#no-results');
    const countEl = container.querySelector('#payroll-count');
    if (!tbody) return;

    const searchTerm = (container.querySelector('#search-input')?.value || '').trim().toLowerCase();
    const statusFilter = container.querySelector('#status-filter')?.value || 'All';

    const filtered = studentsData.filter(s => {
      const name = (s.student_name || '').toLowerCase();
      const email = (s.email || '').toLowerCase();
      const status = s.status || 'Pending';
      const matchSearch = !searchTerm || name.includes(searchTerm) || email.includes(searchTerm) || String(s.student_id).includes(searchTerm);
      const matchStatus = statusFilter === 'All' || status === statusFilter;
      return matchSearch && matchStatus;
    });

    if (countEl) {
      countEl.textContent = `${filtered.length} designer${filtered.length === 1 ? '' : 's'}`;
    }

    if (filtered.length === 0) {
      tbody.innerHTML = '';
      noResults.style.display = 'block';
      container.querySelector('#pagination-container').innerHTML = '';
      return;
    }

    noResults.style.display = 'none';

    const totalPages = Math.ceil(filtered.length / itemsPerPage);
    if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;

    const start = (currentPage - 1) * itemsPerPage;
    const paginated = filtered.slice(start, start + itemsPerPage);

    tbody.innerHTML = paginated.map((st, idx) => {
      const absIndex = start + idx;
      const status = st.status || 'Pending';
      const statusClass = status === 'Paid' ? 'success' : status === 'Partially Paid' ? 'info' : 'warning';
      const desg = st.designation || 'Design Team';
      const desgLower = desg.toLowerCase();
      const desgClass = desgLower === 'nova' ? 'nova' : desgLower === 'orbit' ? 'orbit' : desgLower === 'spark' ? 'spark' : 'neutral';

      const activeItems = (st.breakdown || []).filter(b => b.count > 0);
      const breakdownLines = activeItems.length > 0
        ? activeItems.map(b => `<span style="display:inline-block; background:var(--bg-main); border:1px solid var(--border-color); border-radius:6px; padding:2px 7px; font-size:0.74rem; margin:2px 4px 2px 0;"><strong>${b.count}</strong> &times; ${esc(b.label.split('/')[0].trim())} (${fmtWhole(b.unit_rate)})</span>`).join('')
        : '<span style="font-size:0.78rem; color:var(--text-muted);">No verified deliverables</span>';

      const pendingNote = st.pending_tickets_count > 0
        ? `<div style="font-size:0.72rem; color:var(--text-muted); margin-top:3px;">${st.pending_tickets_count} unverified ticket${st.pending_tickets_count === 1 ? '' : 's'} in progress (excluded)</div>`
        : '';

      const historyBtn = (st.payments && st.payments.length > 0)
        ? `<button class="fin-btn outline sm history-btn" data-index="${absIndex}" data-id="${st.student_id}" title="View payout history">History (${st.payments.length})</button>`
        : '';

      return `
        <tr>
          <td>
            <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
              <span style="font-weight:600">${esc(st.student_name)}</span>
              <span class="fin-badge ${desgClass}">${esc(desg)}</span>
            </div>
            <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">ID: #${st.student_id}${st.email ? ` &middot; ${esc(st.email)}` : ''}</div>
          </td>
          <td>
            <div style="font-weight:600; font-size:0.84rem; margin-bottom:2px;">${esc(st.breakdown_summary || 'None')}</div>
            <div>${breakdownLines}</div>
            ${pendingNote}
          </td>
          <td style="font-weight:700; color:var(--text-main);">${fmt(st.expected_amount)}</td>
          <td style="color:var(--primary); font-weight:600;">${fmt(st.amount_paid)}</td>
          <td style="color:#d97706; font-weight:700;">${fmt(st.remaining_payable)}</td>
          <td><span class="fin-badge ${statusClass}">${esc(status)}</span></td>
          <td>
            <div style="display:flex; gap:0.45rem; flex-wrap:wrap;">
              <button class="fin-btn primary sm process-btn" data-index="${absIndex}" data-id="${st.student_id}">Process Payment</button>
              ${historyBtn}
            </div>
          </td>
        </tr>
      `;
    }).join('');

    bindTableEvents(filtered);

    const paginationContainer = container.querySelector('#pagination-container');
    paginationContainer.innerHTML = renderPagination(filtered.length, currentPage, itemsPerPage);
    setupPaginationListeners(paginationContainer, (page) => {
      currentPage = page;
      renderTable();
    });
  };

  // ─── Data Loader ───────────────────────────────────────────────
  const loadData = async () => {
    try {
      const [payrollRes, ratesRes, projectsRes] = await Promise.all([
        financeService.getDesignPayments(),
        financeService.getDesignRates(),
        financeService.getProjectFinances().catch(() => [])
      ]);

      studentsData = payrollRes.students || [];
      eligibleDesigners = payrollRes.eligible_designers || [];
      allProjectsList = projectsRes || [];
      externalDesignPools = payrollRes.external_design_pools || [];
      budgetState = payrollRes.budget || { total_allocated: 0, total_paid: 0, remaining_budget: 0, history: [] };
      ratesState = ratesRes.rates || payrollRes.rates || [];
      rateHistory = ratesRes.history || [];

      renderBudgetAndRates();
      renderTable();
    } catch (e) {
      const tbody = container.querySelector('#design-payroll-tbody');
      if (tbody) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:2rem;color:#ef4444">Failed to load design payroll data: ${esc(e.message)} <button class="fin-btn outline sm" onclick="window.location.reload()" style="margin-left:10px">Retry</button></td></tr>`;
      }
    }
  };

  // ─── Modal 1: Manage Deliverable Rates + History ───────────────
  const openRatesModal = () => {
    const modal = document.createElement('div');
    modal.className = 'fin-modal-overlay';

    const renderRateHistoryRows = (list) => {
      if (!list || !list.length) {
        return '<tr><td colspan="5" style="text-align:center;color:var(--text-muted)">No rate changes recorded yet</td></tr>';
      }
      return list.map(h => `
        <tr>
          <td style="white-space:nowrap;">${fmtDateTime(h.created_at)}</td>
          <td style="font-weight:600;">${esc(h.label || h.work_type)}</td>
          <td>${fmt(h.old_rate)}</td>
          <td style="font-weight:700; color:var(--primary);">${fmt(h.new_rate)}</td>
          <td>${esc(h.changed_by_name || 'Finance Admin')}</td>
        </tr>
      `).join('');
    };

    const inputsHtml = (ratesState || []).map(r => `
      <div class="fin-form-group" style="margin-bottom:0.7rem;">
        <label>${esc(r.label)} (₹ / deliverable)</label>
        <input type="number" class="fin-input design-rate-input" data-work-type="${esc(r.work_type)}" value="${Number(r.unit_rate || 0)}" min="0" step="0.01">
      </div>
    `).join('');

    modal.innerHTML = `
      <div class="fin-modal" style="max-width:920px; width:92%; max-height:90vh; overflow-y:auto;">
        <h3 style="margin:0 0 1rem">Manage Deliverable Rate Card</h3>
        <div style="display:flex; gap:1.5rem; flex-wrap:wrap;">
          <div style="flex:1; min-width:250px;">
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.75rem;">
              Unit prices apply to verified (Approved / Closed) deliverables by work type.
            </div>
            ${inputsHtml}
            <button class="fin-btn primary" id="modal-save-rates" style="width:100%; justify-content:center; margin-top:0.5rem;">Save Deliverable Rates</button>
          </div>

          <div style="flex:1.6; min-width:340px;">
            <div style="font-size:0.85rem; font-weight:600; margin-bottom:0.5rem;">Rate Change History</div>
            <div class="fin-table-wrap" style="max-height:330px; overflow-y:auto; border:1px solid var(--border-color); border-radius:8px;">
              <table class="fin-table" style="font-size:0.78rem;">
                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Work Type</th>
                    <th>Old</th>
                    <th>New</th>
                    <th>By</th>
                  </tr>
                </thead>
                <tbody id="modal-rate-history-tbody">
                  ${renderRateHistoryRows(rateHistory)}
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div style="margin-top:1.25rem; text-align:right;">
          <button class="fin-btn outline" id="modal-rates-close">Close</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.querySelector('#modal-rates-close').addEventListener('click', () => modal.remove());
    modal.querySelector('#modal-save-rates').addEventListener('click', async () => {
      const payloadRates = {};
      let invalid = false;
      modal.querySelectorAll('.design-rate-input').forEach(inp => {
        const val = parseFloat(inp.value);
        if (isNaN(val) || val < 0) {
          invalid = true;
        } else {
          payloadRates[inp.dataset.workType] = val;
        }
      });

      if (invalid) {
        alert('All unit rates must be valid non-negative numbers.');
        return;
      }

      const btn = modal.querySelector('#modal-save-rates');
      btn.disabled = true;
      btn.textContent = 'Saving...';
      try {
        const res = await financeService.updateDesignRates({ rates: payloadRates });
        ratesState = res.rates || ratesState;
        rateHistory = res.history || rateHistory;
        modal.querySelector('#modal-rate-history-tbody').innerHTML = renderRateHistoryRows(rateHistory);
        await loadData();
      } catch (e) {
        alert('Failed to update deliverable rates: ' + e.message);
      } finally {
        btn.disabled = false;
        btn.textContent = 'Save Deliverable Rates';
      }
    });
  };

  // ─── Modal 3: Process Design Payment ───────────────────────────
  const openPaymentModal = (studentRecord, allowSelectStudent = false) => {
    const modal = document.createElement('div');
    modal.className = 'fin-modal-overlay';

    const initialRemaining = studentRecord ? Number(studentRecord.remaining_payable || 0) : 0;
    const prefillAmount = initialRemaining > 0 ? initialRemaining : '';

    const studentSelectorHtml = allowSelectStudent
      ? `
        <div class="fin-form-group">
          <label>Select Design Student / Team Member</label>
          <div class="fin-select-wrap">
            <select class="fin-input" id="pay-student-select">
              ${(eligibleDesigners || []).map(d => `<option value="${d.student_id}">${esc(d.name)} (${esc(d.designation)})</option>`).join('')}
            </select>
          </div>
        </div>
      `
      : `
        <div style="background:#f8fafb; border:1px solid var(--border-subtle, #e2e8f0); border-radius:8px; padding:0.75rem 0.9rem; margin-bottom:0.85rem; font-size:0.82rem;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
            <strong style="font-size:0.92rem;">${esc(studentRecord.student_name)}</strong>
            <span class="fin-badge neutral">${esc(studentRecord.designation || 'Design Team')}</span>
          </div>
          <div style="color:var(--text-muted); margin-bottom:4px;">Verified Deliverables: <strong>${esc(studentRecord.breakdown_summary || 'None')}</strong></div>
          <div style="display:flex; gap:1rem; flex-wrap:wrap; font-size:0.78rem;">
            <span>Expected: <strong>${fmt(studentRecord.expected_amount)}</strong></span>
            <span>Paid: <strong style="color:var(--primary);">${fmt(studentRecord.amount_paid)}</strong></span>
            <span>Remaining: <strong style="color:#d97706;">${fmt(studentRecord.remaining_payable)}</strong></span>
          </div>
        </div>
      `;

    const getSourceRecordForStudentId = (sid) => {
      if (!allowSelectStudent) return studentRecord;
      return studentsData.find(s => Number(s.student_id) === Number(sid))
        || eligibleDesigners.find(d => Number(d.student_id) === Number(sid))
        || null;
    };

    const buildBudgetSourceState = (record) => {
      const rawSources = Array.isArray(record?.budget_sources) ? record.budget_sources : [];
      const seen = new Set();
      const options = [];

      rawSources.forEach(src => {
        const key = src.value ?? (src.kind === 'project' ? `project:${src.id}` : (src.kind === 'ticket' ? `ticket:${src.id}` : ''));
        if (seen.has(key)) return;
        seen.add(key);

        if (src.kind === 'project') {
          const p = allProjectsList.find(pr => Number(pr.id) === Number(src.id));
          const title = p?.title || p?.name || src.project_title || `Project #${src.id}`;
          const ticketSuffix = (src.ticket_numbers && src.ticket_numbers.length > 0)
            ? ` [${src.ticket_numbers.join(', ')}]`
            : '';
          const budgetVal = p?.project_finance?.design_payroll_budget || 0;
          const lockSuffix = p?.finance_lock?.locked ? ` — ${p.finance_lock.label}` : (!p?.project_finance ? ' — Not Initialized' : '');
          options.push({
            value: `project:${src.id}`,
            label: `${esc(title)}${esc(ticketSuffix)} (Design Budget: ${fmtWhole(budgetVal)}${esc(lockSuffix)})`
          });
        } else if (src.kind === 'ticket') {
          const t = externalDesignPools.find(ep => Number(ep.design_ticket_id) === Number(src.id));
          const ticketNo = t?.ticket_number || src.ticket_number || `Ticket #${src.id}`;
          const titlePart = (t?.title || src.title) ? ` — ${esc(t?.title || src.title)}` : '';
          const clientPart = t?.client_name ? ` &middot; ${esc(t.client_name)}` : '';
          const collected = fmtWhole(t?.total_collected || 0);
          const billed = fmtWhole(t?.total_invoiced || 0);
          options.push({
            value: `ticket:${src.id}`,
            label: `${esc(ticketNo)}${titlePart}${clientPart} (Collected: ${collected} / Billed: ${billed})`
          });
        } else {
          const ticketSuffix = (src.ticket_numbers && src.ticket_numbers.length > 0)
            ? ` [${src.ticket_numbers.join(', ')}]`
            : '';
          options.push({
            value: '',
            label: `Studio-Wide${esc(ticketSuffix)} (Global Design Budget)`
          });
        }
      });

      let hint = '';
      if (options.length === 0) {
        options.push({ value: '', label: 'Studio-Wide (Global Design Budget)' });
        hint = 'No project or external ticket linked — using Studio-Wide pool.';
      } else if (options.length === 1) {
        hint = 'Auto-selected from this student\u2019s design ticket.';
      } else {
        hint = `Showing ${options.length} budget sources linked to this student\u2019s tickets.`;
      }

      return { options, hint };
    };

    const initialTargetRecord = allowSelectStudent
      ? getSourceRecordForStudentId(eligibleDesigners?.[0]?.student_id)
      : studentRecord;
    const initialSourceState = buildBudgetSourceState(initialTargetRecord);

    const projectSelectorHtml = `
      <div class="fin-form-group">
        <label>Budget Source</label>
        <div class="fin-select-wrap">
          <select class="fin-input" id="pay-project-select">
            ${initialSourceState.options.map((opt, idx) => `<option value="${esc(opt.value)}" ${idx === 0 ? 'selected' : ''}>${opt.label}</option>`).join('')}
          </select>
        </div>
        <div id="pay-source-hint" style="font-size:0.74rem; color:var(--text-muted); margin-top:4px;">${esc(initialSourceState.hint)}</div>
      </div>
    `;

    modal.innerHTML = `
      <div class="fin-modal" style="max-width:520px; width:92%;">
        <h3 style="margin:0 0 0.9rem">${allowSelectStudent ? 'Record Custom Design Payout' : 'Process Design Payment'}</h3>
        ${studentSelectorHtml}
        ${projectSelectorHtml}

        <div id="design-pay-pool-info" style="font-size:0.825rem; color:var(--text-muted); margin-bottom:0.85rem; padding:0.7rem 0.85rem; background:var(--bg-light, #f8fafc); border:1px solid var(--border-subtle, #e2e8f0); border-radius:6px; line-height:1.55;"></div>

        <div class="fin-form-group">
          <label>Amount (₹) <span style="font-weight:400; color:var(--text-muted);">— pre-filled with remaining payable; enter any positive amount for partial, bonus, or Other Work</span></label>
          <input type="number" class="fin-input" id="pay-amount" value="${prefillAmount}" placeholder="Enter payout amount (₹)" min="0.01" step="0.01">
          <div id="design-pay-pool-warning" style="display:none; background:#fffbeb; color:#92400e; border:1px solid #fde68a; border-radius:6px; padding:0.65rem 0.75rem; font-size:0.8rem; line-height:1.45; margin-top:0.5rem;"></div>
        </div>

        <div class="fin-form-group">
          <label>Payment Date</label>
          <input type="date" class="fin-input" id="pay-date" value="${new Date().toISOString().split('T')[0]}">
        </div>

        <div class="fin-form-group">
          <label>Notes (Optional)</label>
          <input type="text" class="fin-input" id="pay-notes" placeholder="e.g. Verified posters payout / Bonus / Other work">
        </div>

        <div class="fin-form-actions" style="margin-top:1rem;">
          <button class="fin-btn primary" id="confirm-pay">Confirm Payment</button>
          <button class="fin-btn outline" id="cancel-pay">Cancel</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    const payProjectSelect = modal.querySelector('#pay-project-select');
    const payStudentSelect = modal.querySelector('#pay-student-select');
    const paySourceHint = modal.querySelector('#pay-source-hint');
    const payAmountInput = modal.querySelector('#pay-amount');
    const poolInfoEl = modal.querySelector('#design-pay-pool-info');
    const poolWarningEl = modal.querySelector('#design-pay-pool-warning');

    const refreshStudentBudgetSources = () => {
      if (!payProjectSelect || !allowSelectStudent) return;
      const rec = getSourceRecordForStudentId(payStudentSelect?.value);
      const nextState = buildBudgetSourceState(rec);
      payProjectSelect.innerHTML = nextState.options
        .map((opt, idx) => `<option value="${esc(opt.value)}" ${idx === 0 ? 'selected' : ''}>${opt.label}</option>`)
        .join('');
      if (paySourceHint) paySourceHint.textContent = nextState.hint;
    };

    const parseSelectedSource = () => {
      const raw = payProjectSelect?.value || '';
      if (raw.startsWith('project:')) {
        return { kind: 'project', id: Number(raw.slice('project:'.length)) };
      }
      if (raw.startsWith('ticket:')) {
        return { kind: 'ticket', id: Number(raw.slice('ticket:'.length)) };
      }
      return { kind: 'studio', id: null };
    };

    const updateLiveBudgetPool = () => {
      const source = parseSelectedSource();
      const selectedProject = source.kind === 'project'
        ? allProjectsList.find(p => Number(p.id) === source.id)
        : null;
      const selectedTicketPool = source.kind === 'ticket'
        ? externalDesignPools.find(t => Number(t.design_ticket_id) === source.id)
        : null;

      const isProjectPool = source.kind === 'project';
      const isTicketPool = source.kind === 'ticket';

      const rawVal = parseFloat(payAmountInput.value);
      const enteredAmount = (!isNaN(rawVal) && rawVal > 0) ? rawVal : 0;

      if (isTicketPool) {
        const ticketPool = selectedTicketPool || {
          ticket_number: `Ticket #${source.id}`,
          total_collected: 0,
          total_invoiced: 0,
          total_billed_ex_gst: 0,
          consumed_payroll: 0,
          remaining_pool: 0,
          is_uncollected: false,
          is_partially_collected: false
        };
        const totalCollected = Number(ticketPool.total_collected || 0);
        const totalInvoiced = Number(ticketPool.total_invoiced || 0);
        const totalExGst = Number(ticketPool.total_billed_ex_gst || 0);
        const totalPaid = Number(ticketPool.consumed_payroll || 0);
        const baseRemaining = Number(ticketPool.remaining_pool ?? (totalCollected - totalPaid));
        const liveRemaining = baseRemaining - enteredAmount;
        const newTotal = totalPaid + enteredAmount;
        const isOver = enteredAmount > 0 && enteredAmount > baseRemaining;
        const isApproaching = !isOver && enteredAmount > 0 && totalCollected > 0 && (newTotal / totalCollected) >= 0.8;
        const remainingColor = liveRemaining < 0 ? '#dc2626' : 'var(--primary)';
        const statusTag = ticketPool.is_uncollected
          ? '<span class="fin-badge warning" style="font-size:0.68rem; margin-left:6px;">Uncollected</span>'
          : (ticketPool.is_partially_collected
              ? '<span class="fin-badge info" style="font-size:0.68rem; margin-left:6px;">Partial Collection</span>'
              : (totalInvoiced === 0 ? '<span class="fin-badge warning" style="font-size:0.68rem; margin-left:6px;">Not Invoiced Yet</span>' : ''));

        poolInfoEl.innerHTML = `
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2px;">
            <span>External Ticket (${esc(ticketPool.ticket_number)}${ticketPool.client_name ? ` &middot; ${esc(ticketPool.client_name)}` : ''}):</span>
            <span>${statusTag}</span>
          </div>
          <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Billed (Ex. GST / Total Incl. GST):</span>
            <strong style="color:var(--text-main);">${fmt(totalExGst)} / ${fmt(totalInvoiced)}</strong>
          </div>
          <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Collected from Client:</span>
            <strong style="color:var(--primary);">${fmt(totalCollected)}</strong>
          </div>
          <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
            <span>Already Paid Out:</span>
            <span style="color:#ef4444; font-weight:600;">${fmt(totalPaid)}</span>
          </div>
          <div style="display:flex; justify-content:space-between; border-top:1px solid var(--border-subtle, #e2e8f0); padding-top:4px; margin-top:4px;">
            <span>Remaining Collected Funds${enteredAmount > 0 ? ' (after payout)' : ''}:</span>
            <strong style="color:${remainingColor};">${fmt(liveRemaining)}</strong>
          </div>
        `;

        if (isOver) {
          const exceeded = enteredAmount - baseRemaining;
          let msg = '';
          if (totalCollected <= 0 && totalInvoiced > 0) {
            msg = `<strong>&#9888; No Client Payment Collected Yet:</strong> ₹0 has been collected of <strong>${fmt(totalInvoiced)}</strong> invoiced for ${esc(ticketPool.ticket_number)}. Proceeding will exceed collected funds by <strong>${fmt(exceeded)}</strong>.`;
          } else if (totalCollected <= 0 && totalInvoiced <= 0) {
            msg = `<strong>&#9888; No External Invoice / Collection Yet:</strong> ${esc(ticketPool.ticket_number)} has ₹0 collected so far. Proceeding will exceed collected funds by <strong>${fmt(exceeded)}</strong>.`;
          } else if (ticketPool.is_partially_collected) {
            msg = `<strong>&#9888; Partial Client Collection:</strong> Only <strong>${fmt(totalCollected)}</strong> of <strong>${fmt(totalInvoiced)}</strong> invoiced has been collected for ${esc(ticketPool.ticket_number)}. This payout exceeds currently collected funds by <strong>${fmt(exceeded)}</strong>, though you can still proceed.`;
          } else {
            msg = `<strong>&#9888; Exceeds Collected Ticket Funds:</strong> This payout exceeds collected client funds (${fmt(totalCollected)}) for ${esc(ticketPool.ticket_number)} by <strong>${fmt(exceeded)}</strong>. You can still proceed.`;
          }
          poolWarningEl.innerHTML = `<div>${msg}</div>`;
          poolWarningEl.style.display = 'block';
          payAmountInput.style.borderColor = '#f59e0b';
        } else if (isApproaching) {
          const pct = Math.round((newTotal / totalCollected) * 100);
          poolWarningEl.innerHTML = `<div><strong>&#9888; Approaching Collected Funds Limit:</strong> Utilization will reach <strong>${pct}%</strong> of collected receipts (${fmt(Math.max(0, liveRemaining))} remaining).</div>`;
          poolWarningEl.style.display = 'block';
          payAmountInput.style.borderColor = '#f59e0b';
        } else if (ticketPool.is_partially_collected) {
          poolWarningEl.innerHTML = `<div><strong>Note (Partial Client Payment):</strong> Client has paid <strong>${fmt(totalCollected)}</strong> out of <strong>${fmt(totalInvoiced)}</strong> invoiced (${fmt(ticketPool.pending_collection)} still pending).</div>`;
          poolWarningEl.style.display = 'block';
          payAmountInput.style.borderColor = '';
        } else {
          poolWarningEl.style.display = 'none';
          poolWarningEl.innerHTML = '';
          payAmountInput.style.borderColor = '';
        }
        return;
      }

      const totalAllocated = isProjectPool
        ? Number(selectedProject?.project_finance?.design_payroll_budget || 0)
        : Number(budgetState.total_allocated || 0);
      const totalPaid = isProjectPool
        ? Number(selectedProject?.project_finance?.consumed_design_payroll || 0)
        : Number(budgetState.total_paid || 0);
      const baseRemaining = isProjectPool
        ? Number(selectedProject?.project_finance?.remaining_design_payroll_budget ?? (totalAllocated - totalPaid))
        : Number(budgetState.remaining_budget ?? (totalAllocated - totalPaid));

      const liveRemaining = baseRemaining - enteredAmount;
      const newTotal = totalPaid + enteredAmount;
      const isOver = enteredAmount > 0 && enteredAmount > baseRemaining;
      const isApproaching = !isOver && enteredAmount > 0 && totalAllocated > 0 && (newTotal / totalAllocated) >= 0.8;
      const remainingColor = liveRemaining < 0 ? '#dc2626' : 'var(--primary)';
      const poolTitle = isProjectPool
        ? `Project Design Budget (${esc(selectedProject?.title || `Project #${source.id}`)}):`
        : 'Global Design Budget Pool:';

      poolInfoEl.innerHTML = `
        <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
          <span>${poolTitle}</span>
          <strong style="color:var(--text-main);">${fmt(totalAllocated)}</strong>
        </div>
        <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
          <span>Already Paid Out:</span>
          <span style="color:#ef4444; font-weight:600;">${fmt(totalPaid)}</span>
        </div>
        <div style="display:flex; justify-content:space-between; border-top:1px solid var(--border-subtle, #e2e8f0); padding-top:4px; margin-top:4px;">
          <span>Remaining Design Budget${enteredAmount > 0 ? ' (after payout)' : ''}:</span>
          <strong style="color:${remainingColor};">${fmt(liveRemaining)}</strong>
        </div>
      `;

      if (isProjectPool && selectedProject?.finance_lock?.locked) {
        poolWarningEl.innerHTML = `<div><strong>&#9888; Project Finance Locked (${esc(selectedProject.finance_lock.label || 'Locked')}):</strong> Write operations on this project are currently restricted by Project Finance rules.</div>`;
        poolWarningEl.style.display = 'block';
        payAmountInput.style.borderColor = '#f59e0b';
      } else if (isProjectPool && !selectedProject?.project_finance) {
        poolWarningEl.innerHTML = `<div><strong>&#9888; Project Finance Not Initialized:</strong> Initialize this project in Project Finance to set a Design Budget.</div>`;
        poolWarningEl.style.display = 'block';
        payAmountInput.style.borderColor = '#f59e0b';
      } else if (isOver) {
        const exceeded = enteredAmount - baseRemaining;
        poolWarningEl.innerHTML = isProjectPool
          ? `<div><strong>&#9888; Exceeds Project Design Budget:</strong> This payout exceeds the project's Design Budget by <strong>${fmt(exceeded)}</strong>. You can still proceed or update the Design Budget on Project Finance.</div>`
          : `<div><strong>&#9888; Exceeds Remaining Design Budget:</strong> This payout exceeds the global Design Budget pool by <strong>${fmt(exceeded)}</strong>. You can still proceed with this payout.</div>`;
        poolWarningEl.style.display = 'block';
        payAmountInput.style.borderColor = '#f59e0b';
      } else if (isApproaching) {
        const pct = Math.round((newTotal / totalAllocated) * 100);
        poolWarningEl.innerHTML = `<div><strong>&#9888; Approaching Design Budget:</strong> Utilization will reach <strong>${pct}%</strong> (${fmt(Math.max(0, liveRemaining))} remaining).</div>`;
        poolWarningEl.style.display = 'block';
        payAmountInput.style.borderColor = '#f59e0b';
      } else {
        poolWarningEl.style.display = 'none';
        poolWarningEl.innerHTML = '';
        payAmountInput.style.borderColor = '';
      }
    };

    updateLiveBudgetPool();
    payStudentSelect?.addEventListener('change', () => {
      refreshStudentBudgetSources();
      updateLiveBudgetPool();
    });
    payProjectSelect?.addEventListener('change', updateLiveBudgetPool);
    payAmountInput.addEventListener('input', updateLiveBudgetPool);
    modal.querySelector('#cancel-pay').addEventListener('click', () => modal.remove());

    const confirmBtn = modal.querySelector('#confirm-pay');
    confirmBtn.addEventListener('click', async () => {
      const targetStudentId = allowSelectStudent
        ? modal.querySelector('#pay-student-select')?.value
        : studentRecord?.student_id;
      const source = parseSelectedSource();
      const selectedProjectId = source.kind === 'project' ? source.id : null;
      const selectedTicketId = source.kind === 'ticket' ? source.id : null;
      const amount = parseFloat(payAmountInput.value);
      const payDate = modal.querySelector('#pay-date').value;
      const notes = modal.querySelector('#pay-notes').value.trim();

      if (!targetStudentId) {
        alert('Please select a designer.');
        return;
      }
      if (isNaN(amount) || amount <= 0) {
        alert('Enter a valid positive amount.');
        return;
      }
      if (!payDate) {
        alert('Select a payment date.');
        return;
      }

      const ogText = confirmBtn.textContent;
      confirmBtn.disabled = true;
      confirmBtn.textContent = 'Processing...';
      try {
        await financeService.recordDesignPayment({
          student_id: Number(targetStudentId),
          project_id: selectedProjectId,
          design_ticket_id: selectedTicketId,
          amount,
          payment_date: payDate,
          notes: notes || null
        });
        modal.remove();

        const tbody = container.querySelector('#design-payroll-tbody');
        if (tbody) {
          tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:3rem;color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Updating design payroll...</td></tr>`;
        }
        await loadData();
      } catch (e) {
        alert('Payment failed: ' + e.message);
        confirmBtn.disabled = false;
        confirmBtn.textContent = ogText;
      }
    });
  };

  // ─── Modal 4: Student Payout History ───────────────────────────
  const openHistoryModal = (st) => {
    const modal = document.createElement('div');
    modal.className = 'fin-modal-overlay';

    const rowsHtml = (st.payments || []).map(p => {
      const sourceLabel = p.project_title
        ? p.project_title
        : (p.design_ticket_number ? `External Ticket (${p.design_ticket_number})` : 'Studio-Wide');
      return `
      <tr>
        <td style="font-family:monospace; color:var(--primary); font-weight:600;">DP-${p.id}</td>
        <td>${fmtDate(p.payment_date)}</td>
        <td>${esc(sourceLabel)}</td>
        <td style="font-weight:700;">${fmt(p.amount)}</td>
        <td>${esc(p.notes || '—')}</td>
        <td>${esc(p.paid_by_name || 'Finance Admin')}</td>
      </tr>
    `;
    }).join('');

    modal.innerHTML = `
      <div class="fin-modal" style="max-width:780px; width:92%; max-height:85vh; overflow-y:auto;">
        <h3 style="margin:0 0 0.75rem">Payout History &mdash; ${esc(st.student_name)}</h3>
        <div class="fin-table-wrap">
          <table class="fin-table" style="font-size:0.82rem;">
            <thead>
              <tr>
                <th>Ref</th>
                <th>Date</th>
                <th>Budget Source</th>
                <th>Amount</th>
                <th>Notes</th>
                <th>Recorded By</th>
              </tr>
            </thead>
            <tbody>
              ${rowsHtml || '<tr><td colspan="6" style="text-align:center;color:var(--text-muted)">No payments recorded</td></tr>'}
            </tbody>
          </table>
        </div>
        <div style="margin-top:1.25rem; text-align:right;">
          <button class="fin-btn outline" id="close-history-modal">Close</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);
    modal.querySelector('#close-history-modal').addEventListener('click', () => modal.remove());
  };

  // ─── Bind Row Events ───────────────────────────────────────────
  const bindTableEvents = (filteredList) => {
    container.querySelectorAll('.process-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const absIndex = parseInt(btn.dataset.index, 10);
        const sid = btn.dataset.id;
        const record = (!isNaN(absIndex) && filteredList[absIndex] && String(filteredList[absIndex].student_id) === String(sid))
          ? filteredList[absIndex]
          : studentsData.find(s => String(s.student_id) === String(sid));
        if (record) openPaymentModal(record, false);
      });
    });

    container.querySelectorAll('.history-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const absIndex = parseInt(btn.dataset.index, 10);
        const sid = btn.dataset.id;
        const record = (!isNaN(absIndex) && filteredList[absIndex] && String(filteredList[absIndex].student_id) === String(sid))
          ? filteredList[absIndex]
          : studentsData.find(s => String(s.student_id) === String(sid));
        if (record) openHistoryModal(record);
      });
    });
  };

  // ─── Initial Page Shell ────────────────────────────────────────
  container.innerHTML = `
    <div class="fin-page-header" style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem;">
      <div>
        <h1>Design Payroll</h1>
        <p>Studio-wide Design Budget Pool, Deliverable Rate Card &amp; Verified Payouts</p>
      </div>
      <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
        <button id="manage-design-rates-btn" class="fin-btn outline">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
          Manage Deliverable Rates
        </button>
      </div>
    </div>

    <!-- Top KPI & Budget Bar -->
    <div id="design-kpi-strip" class="fin-kpi-strip">
      <div class="fin-kpi-card blue"><div class="kpi-label">Total Design Budget</div><div class="kpi-value">...</div></div>
      <div class="fin-kpi-card teal"><div class="kpi-label">Total Paid Out</div><div class="kpi-value">...</div></div>
      <div class="fin-kpi-card dark-green"><div class="kpi-label">Remaining Design Budget</div><div class="kpi-value">...</div></div>
      <div class="fin-kpi-card primary"><div class="kpi-label">Pending Verified Payable</div><div class="kpi-value">...</div></div>
    </div>

    <!-- Active Deliverable Rate Card Strip -->
    <div class="fin-panel" style="padding:1rem 1.25rem; margin-bottom:1.25rem;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.65rem;">
        <div style="font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted);">Active Deliverable Rate Card</div>
        <div style="font-size:0.75rem; color:var(--text-muted);">Only Design Head verified (Approved / Closed) deliverables accrue expected earnings</div>
      </div>
      <div id="design-rate-strip" style="display:flex; gap:0.65rem; flex-wrap:wrap;"></div>
    </div>

    <!-- Filters -->
    <div class="fin-filter-bar">
      <div class="fin-filter-group" style="flex:2; min-width:180px;">
        <label>Search Designer</label>
        <div class="fin-search-wrap">
          <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
          <input type="text" id="search-input" class="fin-input" placeholder="Search by student name, email or ID...">
        </div>
      </div>
      <div class="fin-filter-group" style="min-width:150px; max-width:190px;">
        <label>Payment Status</label>
        <div class="fin-select-wrap">
          <select id="status-filter" class="fin-input">
            <option value="All">All Status</option>
            <option value="Pending">Pending</option>
            <option value="Partially Paid">Partially Paid</option>
            <option value="Paid">Paid</option>
          </select>
        </div>
      </div>
      <div style="align-self:flex-end; display:flex; gap:0.5rem;">
        <button id="clear-filters-btn" class="fin-btn outline">Clear Filters</button>
        <button id="custom-payout-btn" class="fin-btn outline" title="Record a custom payout or bonus for any design team member">+ Custom Payout</button>
      </div>
    </div>

    <!-- Payroll Ledger Table -->
    <div class="fin-panel">
      <div class="fin-panel-header">
        <div class="fin-panel-title">Design Student Payroll Ledger</div>
        <div id="payroll-count" style="font-size:0.8rem;color:var(--text-muted)"></div>
      </div>
      <div class="fin-table-wrap">
        <table class="fin-table">
          <thead>
            <tr>
              <th>Student</th>
              <th>Verified Deliverables</th>
              <th>Expected Amount</th>
              <th>Paid</th>
              <th>Remaining Payable</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody id="design-payroll-tbody">
            <tr><td colspan="7" style="text-align:center;padding:3rem;color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Loading design payroll...</td></tr>
          </tbody>
        </table>
        <div id="no-results" style="display:none;text-align:center;padding:2.5rem;color:var(--text-muted)">
          <p style="margin:0;font-size:0.9rem">No design payroll records found. Students appear here once they have Design Head verified (Approved / Closed) deliverables or existing payouts.</p>
        </div>
      </div>
      <div id="pagination-container"></div>
    </div>
  `;

  container.querySelector('#manage-design-rates-btn')?.addEventListener('click', openRatesModal);
  container.querySelector('#custom-payout-btn')?.addEventListener('click', () => {
    if (!eligibleDesigners || eligibleDesigners.length === 0) {
      alert('No design team members found in Design profiles.');
      return;
    }
    openPaymentModal(null, true);
  });

  const searchInput = container.querySelector('#search-input');
  const statusFilter = container.querySelector('#status-filter');

  searchInput.addEventListener('input', () => { currentPage = 1; renderTable(); });
  statusFilter.addEventListener('change', () => { currentPage = 1; renderTable(); });
  container.querySelector('#clear-filters-btn').addEventListener('click', () => {
    searchInput.value = '';
    statusFilter.value = 'All';
    currentPage = 1;
    renderTable();
  });

  await loadData();

  return container;
}

export default DesignPayroll;
