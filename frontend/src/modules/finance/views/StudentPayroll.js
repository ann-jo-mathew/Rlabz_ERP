import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import html2pdf from 'html2pdf.js';
import { renderPagination, setupPaginationListeners } from '../utils/pagination.js';

export async function StudentPayroll(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const fmtPool = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(n);
  const fmtDate = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt) ? d : dt.toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' });
  };

  let payrollData = [];
  let allProjects = [];
  let rateHistory = [];
  let currentGlobalRate = 0;
  let currentPage = 1;
  const itemsPerPage = 10;

  // ─── Receipt PDF Generation ───────────────────────────────────
  const generateReceipt = (pr) => {
    const printEl = document.createElement('div');
    printEl.innerHTML = `
      <div style="position: relative; font-family: Arial, sans-serif; color: #1a1a1a; padding: 40px; max-width: 700px; margin: 0 auto; overflow: hidden;">
        
        <!-- BACKGROUND WATERMARK LAYER (z-index: 0) -->
        <img
          src="/assets/RlabZ_Watermark.png"
          alt="RLabZ Watermark"
          style="
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 504px;
            height: auto;
            opacity: 0.096;
            pointer-events: none;
            z-index: 0;
            mix-blend-mode: multiply;
          "
          onerror="this.style.display='none'"
        />

        <!-- ALL PDF RECEIPT CONTENT (z-index: 1) -->
        <div style="position: relative; z-index: 1;">
          <!-- Header -->
          <table width="100%" cellpadding="0" cellspacing="0" style="border-bottom: 3px solid var(--primary); padding-bottom: 18px; margin-bottom: 24px;">
            <tr>
              <td style="vertical-align: top;">
                <img
                  src="/assets/RlabZ_Logo.png"
                  alt="RLabZ Logo"
                  style="height: 70px; width: auto; display: inline-block; object-fit: contain; margin-bottom: 6px;"
                  onerror="this.style.display='none'"
                />
                <div style="font-size:12px; color:#666; margin-top:2px;">Modular Enterprise Resource Planning<br>Rajagiri College of Social Sciences, Kochi</div>
              </td>
              <td style="vertical-align: top; text-align: right;">
                <div style="font-size:18px; font-weight:800; color:#333; margin-bottom:4px; letter-spacing:0.02em;">STUDENT PAYROLL RECEIPT</div>
                <div style="font-size:12px; color:#666; margin-bottom:2px;">Ref: <strong>${pr.txRef}</strong></div>
                <div style="font-size:12px; color:#666;">Payment Date: <strong>${pr.paymentDate}</strong></div>
              </td>
            </tr>
          </table>

          <!-- Student Info -->
          <div style="display:flex; justify-content:space-between; margin-bottom:24px; background:#f8fafb; border-radius:8px; padding:16px 20px;">
            <div>
              <div style="font-size:11px; text-transform:uppercase; color:#888; letter-spacing:0.05em; margin-bottom:4px;">Student Name</div>
              <div style="font-size:16px; font-weight:700;">${pr.studentName}</div>
              <div style="font-size:12px; color:#666; margin-top:2px;">ID: ${pr.id}</div>
            </div>
            <div>
              <div style="font-size:11px; text-transform:uppercase; color:#888; letter-spacing:0.05em; margin-bottom:4px;">Designation</div>
              <div style="font-size:16px; font-weight:700;">${pr.designation}</div>
            </div>
            <div>
              <div style="font-size:11px; text-transform:uppercase; color:#888; letter-spacing:0.05em; margin-bottom:4px;">Project</div>
              <div style="font-size:16px; font-weight:700;">${pr.projectName}</div>
            </div>
          </div>

          <!-- Payroll Details -->
          <table style="width:100%; border-collapse:collapse; margin-bottom:24px; font-size:13px;">
            <thead>
              <tr style="background:#f1f5f9;">
                <th style="padding:10px 14px; text-align:left; color:#555; font-size:11px; text-transform:uppercase; letter-spacing:0.05em; border-bottom:2px solid var(--border-subtle);">Description</th>
                <th style="padding:10px 14px; text-align:right; color:#555; font-size:11px; text-transform:uppercase; letter-spacing:0.05em; border-bottom:2px solid var(--border-subtle);">Value</th>
              </tr>
            </thead>
            <tbody>
              <tr style="border-bottom:1px solid var(--border-subtle);">
                <td style="padding:10px 14px;">Payroll Period</td>
                <td style="padding:10px 14px; text-align:right; font-weight:600;">${pr.period}</td>
              </tr>
              <tr style="border-bottom:1px solid var(--border-subtle);">
                <td style="padding:10px 14px;">Logged Hours</td>
                <td style="padding:10px 14px; text-align:right; color:#666;">${pr.loggedHours} hrs</td>
              </tr>
              <tr style="border-bottom:1px solid var(--border-subtle);">
                <td style="padding:10px 14px; font-weight:600;">Approved Hours</td>
                <td style="padding:10px 14px; text-align:right; font-weight:600;">${pr.approvedHours} hrs</td>
              </tr>
              <tr style="border-bottom:1px solid var(--border-subtle);">
                <td style="padding:10px 14px;">Applicable Rate</td>
                <td style="padding:10px 14px; text-align:right; font-weight:600;">₹${pr.rate}/hr</td>
              </tr>
            </tbody>
          </table>

          <!-- Total -->
          <div style="display:flex; justify-content:flex-end; margin-bottom:28px;">
            <table style="width:280px; font-size:14px;">
              <tr style="border-top:2px solid var(--primary);">
                <td style="padding:12px 14px; font-size:16px; font-weight:800;">Total Paid</td>
                <td style="padding:12px 14px; text-align:right; font-size:18px; font-weight:800; color:var(--primary);">${fmt(pr.grossAmount)}</td>
              </tr>
            </table>
          </div>

          <!-- Payment Status -->
          <div style="background:var(--primary-light); border:1px solid var(--border-color); border-radius:8px; padding:16px 20px;">
            <div style="font-size:11px; text-transform:uppercase; color:var(--primary); letter-spacing:0.05em; margin-bottom:6px;">Payment Status</div>
            <div style="font-size:17px; font-weight:800; color:var(--primary);">PAID</div>
            <div style="font-size:13px; color:var(--primary); margin-top:6px;">
              Paid on: <strong>${pr.paymentDate}</strong>&nbsp;&nbsp;|&nbsp;&nbsp;
              Transaction Ref: <strong style="font-family:monospace;">${pr.txRef}</strong>
            </div>
          </div>

          <div style="margin-top:30px; text-align:center; font-size:11px; color:#aaa; border-top:1px solid var(--border-subtle); padding-top:12px;">
            This is a system-generated payroll receipt from RLabZ ERP. No signature required.
          </div>
        </div>
      </div>
    `;

    const opt = {
      margin: 0.4,
      filename: `Payroll_Receipt_${pr.id}.pdf`,
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true },
      jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' },
      pagebreak: { mode: 'css' }
    };
    return html2pdf().set(opt).from(printEl).save();
  };

  // ─── Render Table ─────────────────────────────────────────────
  const renderTable = () => {
    const tbody = container.querySelector('#payroll-tbody');
    const noResults = container.querySelector('#no-results');
    if (!tbody) return;

    const projectFilter = container.querySelector('#project-filter').value;
    const desgFilter = container.querySelector('#desg-filter').value;
    const statusFilter = container.querySelector('#status-filter').value;
    const searchTerm = (container.querySelector('#search-input')?.value || '').toLowerCase();

    const filtered = payrollData.filter(pr => {
      const projId = pr.project_id || '';
      const sName = pr.student_name || 'Unknown';
      const desg = (pr.designation || '').charAt(0).toUpperCase() + (pr.designation || '').slice(1);
      const status = pr.status || 'Pending';

      const matchProject = projectFilter === 'All' || projId.toString() === projectFilter;
      const matchDesg = desgFilter === 'All' || desg === desgFilter;
      const matchStatus = statusFilter === 'All' || status === statusFilter;
      const matchSearch = !searchTerm || sName.toLowerCase().includes(searchTerm) || (pr.project_student_id || '').toString().includes(searchTerm);
      return matchProject && matchDesg && matchStatus && matchSearch;
    });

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

    tbody.innerHTML = paginated.map((pr, index) => {
      const absIndex = start + index;
      const sName = pr.student_name || 'Unknown';
      const projName = pr.project_name || 'Unknown';
      const desg = (pr.designation || '').charAt(0).toUpperCase() + (pr.designation || '').slice(1);
      const status = pr.status || 'Pending';

      const isPaid = status === 'Paid';
      const isPartial = status === 'Partially Paid';

      let actionHtml = '';
      if (isPaid) {
        actionHtml = `<button class="fin-btn outline sm receipt-btn" data-index="${absIndex}" data-id="${pr.project_student_id}">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
          Download Receipt
        </button>`;
      } else {
        actionHtml = `<button class="fin-btn primary sm process-btn" data-index="${absIndex}" data-id="${pr.project_student_id}" data-project-id="${pr.project_id || ''}" data-desg="${pr.designation}" data-remaining="${pr.remaining_payable}">Process Payment</button>`;
      }

      const desgClass = desg === 'Nova' ? 'nova' : desg === 'Orbit' ? 'orbit' : 'spark';
      const statusClass = isPaid ? 'success' : isPartial ? 'info' : 'warning';

      return `
        <tr>
          <td>
            <div style="font-weight:600">${sName}</div>
            <div style="font-size:0.75rem;color:var(--text-muted)">PS-ID: ${pr.project_student_id}</div>
          </td>
          <td><span class="fin-badge ${desgClass}">${desg}</span></td>
          <td><div style="font-weight:500">${projName}</div></td>
          <td>
            <div class="fin-hours-cell">
              <span class="fin-hours-approved" style="display:block;margin-bottom:2px">Tasks: ${pr.completed_tasks || 0}</span>
              <span class="fin-hours-approved">Hours: ${pr.approved_hours || 0}</span>
            </div>
          </td>
          <td style="font-family:var(--font-mono,monospace);font-size:0.875rem;">₹${pr.hourly_rate || 0}/hr</td>
          <td style="font-weight:700;color:var(--text-main)">${fmt(pr.gross_amount || 0)}</td>
          <td style="color:var(--primary);font-weight:600">${fmt(pr.amount_paid || 0)}</td>
          <td style="color:#d97706;font-weight:600">${fmt(pr.remaining_payable || 0)}</td>
          <td><span class="fin-badge ${statusClass}">${status}</span></td>
          <td>${actionHtml}</td>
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

  const bindTableEvents = (filteredList = payrollData) => {
    container.querySelectorAll('.process-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const absIndex = parseInt(btn.dataset.index, 10);
        const psId = btn.dataset.id;
        const record = (!isNaN(absIndex) && filteredList[absIndex] && String(filteredList[absIndex].project_student_id) === String(psId))
          ? filteredList[absIndex]
          : payrollData.find(p => String(p.project_student_id) === String(psId));
        const desg = record?.designation ?? btn.dataset.desg;
        const remaining = parseFloat(record?.remaining_payable ?? btn.dataset.remaining) || 0;
        const projectId = record?.project_id || btn.dataset.projectId || '';

        // Create payment modal
        const modal = document.createElement('div');
        modal.className = 'fin-modal-overlay';
        modal.innerHTML = `
          <div class="fin-modal">
            <h3 style="margin:0 0 1rem">Process Student Payment</h3>
            <div id="pay-pool-info" style="font-size:0.825rem; color:var(--text-muted); margin-bottom:0.85rem; padding:0.65rem 0.75rem; background:var(--bg-light, #f8fafc); border:1px solid var(--border-subtle, #e2e8f0); border-radius:6px; line-height:1.55;">
              <span class="fin-spinner" style="margin-right:6px"></span> Loading project student allocation pool...
            </div>
            <div class="fin-form-group">
              <label>Amount (Max Remaining: ${fmt(remaining)})</label>
              <input type="number" class="fin-input" id="pay-amount" value="${remaining}" max="${remaining}" step="0.01">
              <div id="pay-pool-warning" style="display:none; background:#fffbeb; color:#92400e; border:1px solid #fde68a; border-radius:6px; padding:0.65rem 0.75rem; font-size:0.8rem; line-height:1.45; margin-top:0.5rem;"></div>
            </div>
            <div class="fin-form-group">
              <label>Payment Date</label>
              <input type="date" class="fin-input" id="pay-date" value="${new Date().toISOString().split('T')[0]}">
            </div>
            <div class="fin-form-actions" style="margin-top:1rem">
              <button class="fin-btn primary" id="confirm-pay">Confirm Payment</button>
              <button class="fin-btn outline" id="cancel-pay">Cancel</button>
            </div>
          </div>
        `;
        document.body.appendChild(modal);

        const payAmountInput = modal.querySelector('#pay-amount');
        const poolInfoEl = modal.querySelector('#pay-pool-info');
        const poolWarningEl = modal.querySelector('#pay-pool-warning');

        let poolLoaded = false;
        let studentAllocation = 0;
        let consumedStudentPayroll = 0;
        let baseRemainingPool = 0;

        const updatePoolState = () => {
          if (!poolLoaded) return;

          const rawVal = parseFloat(payAmountInput.value);
          const enteredAmount = (!isNaN(rawVal) && rawVal > 0) ? rawVal : 0;
          const liveRemaining = baseRemainingPool - enteredAmount;
          const isOver = enteredAmount > 0 && enteredAmount > baseRemainingPool;
          const remainingColor = liveRemaining < 0 ? '#dc2626' : 'var(--primary)';

          poolInfoEl.innerHTML = `
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
              <span>Student Allocation Pool:</span>
              <strong style="color:var(--text-main);">${fmtPool(studentAllocation)}</strong>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:2px;">
              <span>Already Paid (Project Students):</span>
              <span style="color:#ef4444; font-weight:600;">${fmtPool(consumedStudentPayroll)}</span>
            </div>
            <div style="display:flex; justify-content:space-between; border-top:1px solid var(--border-subtle, #e2e8f0); padding-top:4px; margin-top:4px;">
              <span>Remaining Student Pool:</span>
              <strong style="color:${remainingColor};">${fmtPool(liveRemaining)}</strong>
            </div>
          `;

          if (isOver) {
            const exceeded = enteredAmount - baseRemainingPool;
            poolWarningEl.innerHTML = `
              <div>
                <strong>⚠ Exceeds Student Pool:</strong> This payout goes over the project's Student distribution pool by <strong>${fmtPool(exceeded)}</strong>.
                If you intend to pay this amount, consider redistributing the Development Charges split (Student / Faculty / RLabZ).
              </div>
              <button type="button" id="redistribute-split-btn" class="fin-btn outline sm" style="margin-top:0.5rem; background:#fff; border-color:#f59e0b; color:#92400e; font-weight:600;">
                Redistribute Development Split &rarr;
              </button>
            `;
            poolWarningEl.style.display = 'block';
            payAmountInput.style.borderColor = '#f59e0b';

            poolWarningEl.querySelector('#redistribute-split-btn')?.addEventListener('click', () => {
              modal.remove();
              if (router && typeof router.push === 'function') {
                router.push('/finance/cost-distribution');
              } else {
                window.location.href = '/finance/cost-distribution';
              }
            });
          } else {
            poolWarningEl.style.display = 'none';
            poolWarningEl.innerHTML = '';
            payAmountInput.style.borderColor = '';
          }
        };

        payAmountInput.addEventListener('input', updatePoolState);
        modal.querySelector('#cancel-pay').addEventListener('click', () => modal.remove());

        // Fetch project student pool figures
        (async () => {
          try {
            if (!projectId) throw new Error('Missing project ID');
            const limits = await financeService.getBillingLimits(projectId, { by: 'project_id' });
            studentAllocation = parseFloat(limits?.student_allocation) || 0;
            consumedStudentPayroll = parseFloat(limits?.consumed_student_payroll) || 0;
            baseRemainingPool = limits?.remaining_student_allocation !== undefined
              ? parseFloat(limits.remaining_student_allocation)
              : (studentAllocation - consumedStudentPayroll);
          } catch (err) {
            // Fallback if project_finances record is not initialized yet (404)
            studentAllocation = 0;
            consumedStudentPayroll = payrollData
              .filter(p => String(p.project_id) === String(projectId))
              .reduce((sum, p) => sum + (parseFloat(p.amount_paid) || 0), 0);
            baseRemainingPool = studentAllocation - consumedStudentPayroll;
          }
          if (!document.body.contains(modal)) return;
          poolLoaded = true;
          updatePoolState();
        })();

        const confirmBtn = modal.querySelector('#confirm-pay');
        confirmBtn.addEventListener('click', async () => {
          const amount = parseFloat(modal.querySelector('#pay-amount').value);
          const payDate = modal.querySelector('#pay-date').value;
          if (!amount || amount <= 0) { alert('Enter a valid amount'); return; }

          const ogText = confirmBtn.textContent;
          confirmBtn.disabled = true;
          confirmBtn.textContent = 'Processing...';
          try {
            await financeService.processPayroll({
              project_student_id: psId,
              amount: amount,
              payment_date: payDate,
              designation: desg
            });
            modal.remove();

            // set loading state before re-fetching
            const tbody = container.querySelector('#payroll-tbody');
            if (tbody) tbody.innerHTML = `<tr><td colspan="10" style="text-align:center;padding:3rem;color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Updating payroll...</td></tr>`;

            payrollData = await financeService.getStudentPayroll();
            renderTable();
          } catch (e) {
            alert('Payment failed: ' + e.message);
            confirmBtn.disabled = false;
            confirmBtn.textContent = ogText;
          }
        });
      });
    });

    container.querySelectorAll('.receipt-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const absIndex = parseInt(btn.dataset.index, 10);
        const psId = btn.dataset.id;
        const pr = (!isNaN(absIndex) && filteredList[absIndex] && String(filteredList[absIndex].project_student_id) === String(psId))
          ? filteredList[absIndex]
          : payrollData.find(p => p.project_student_id?.toString() === psId);
        if (!pr) return;
        btn.disabled = true;
        btn.innerHTML = '<span class="fin-spinner"></span>';
        try {
          await generateReceipt({
            studentName: pr.student_name,
            id: pr.project_student_id,
            designation: (pr.designation || '').charAt(0).toUpperCase() + (pr.designation || '').slice(1),
            projectName: pr.project_name,
            approvedHours: pr.approved_hours,
            rate: pr.hourly_rate,
            grossAmount: pr.gross_amount,
            txRef: 'SP-' + pr.project_student_id,
            paymentDate: new Date().toLocaleDateString('en-IN'),
            loggedHours: pr.approved_hours,
            period: 'Current Period'
          });
        } catch (e) {
          alert('Failed to generate receipt: ' + e.message);
        } finally {
          btn.disabled = false;
          btn.innerHTML = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg> Download Receipt`;
        }
      });
    });
  };

  try {
    container.innerHTML = `
      <div class="fin-page-header" style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem;">
        <div>
          <h1>Student Payroll</h1>
          <p>Project-based student compensation management</p>
        </div>
        <button id="manage-rate-btn" class="fin-btn primary">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="margin-right:6px"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
          Manage Hourly Rate
        </button>
      </div>


      <!-- Project-first picker -->
      <div class="fin-project-picker">
        <div class="fin-project-picker-title">Project Context</div>
        <div class="fin-select-wrap" style="max-width:400px;">
          <select id="project-filter" class="fin-input">
            <option value="All">All Projects</option>
          </select>
        </div>
      </div>

      <!-- Additional Filters -->
      <div class="fin-filter-bar">
        <div class="fin-filter-group" style="flex:2; min-width:180px;">
          <label>Search Student</label>
          <div class="fin-search-wrap">
            <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="text" id="search-input" class="fin-input" placeholder="Search by student name or ID...">
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:130px; max-width:160px;">
          <label>Designation</label>
          <div class="fin-select-wrap">
            <select id="desg-filter" class="fin-input">
              <option value="All">All</option>
              <option value="Nova">Nova</option>
              <option value="Orbit">Orbit</option>
              <option value="Spark">Spark</option>
            </select>
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:140px; max-width:180px;">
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
        <div style="align-self:flex-end;">
          <button id="clear-filters-btn" class="fin-btn outline">Clear Filters</button>
        </div>
      </div>

      <!-- Table -->
      <div class="fin-panel">
        <div class="fin-panel-header">
          <div class="fin-panel-title">Payroll Ledger</div>
          <div id="payroll-count" style="font-size:0.8rem;color:var(--text-muted)"></div>
        </div>
        <div class="fin-table-wrap">
          <table class="fin-table">
            <thead>
              <tr>
                <th>Student</th>
                <th>Designation</th>
                <th>Project</th>
                <th>Completed Tasks / Hours</th>
                <th>Rate</th>
                <th>Gross Amount</th>
                <th>Paid</th>
                <th>Remaining</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="payroll-tbody">
              <tr><td colspan="10" style="text-align:center;padding:3rem;color:var(--text-muted)"><span class="fin-spinner" style="margin-right:10px"></span> Loading payroll data...</td></tr>
            </tbody>
          </table>
          <div id="no-results" style="display:none;text-align:center;padding:2.5rem;color:var(--text-muted)">
            <p style="margin:0;font-size:0.9rem">No payroll records found for the selected filters.</p>
          </div>
        </div>
        <div id="pagination-container"></div>
      </div>
    `;

    const loadData = async () => {
      try {
        // Fetch current rate from dedicated endpoint (not inferred from payroll data)
        currentGlobalRate = await financeService.getStudentHourlyRate();

        payrollData = await financeService.getStudentPayroll();
        allProjects = await financeService.getProjectsList();

        const projectFilter = container.querySelector('#project-filter');
        projectFilter.innerHTML = '<option value="All">All Projects</option>' + allProjects.map(p => `<option value="${p.id}">${p.name}</option>`).join('');

        renderTable();

        // Fetch and render rate history
        rateHistory = await financeService.getStudentHourlyRateHistory();
        renderRateHistory();

      } catch (e) {
        container.querySelector('#payroll-tbody').innerHTML = `<tr><td colspan="10" style="text-align:center;padding:2rem;color:#ef4444">Failed to load payroll data: ${e.message} <button class="fin-btn outline sm" onclick="window.location.reload()" style="margin-left:10px">Retry</button></td></tr>`;
      }
    };

    const renderRateHistory = (modalTbody) => {
      if (!rateHistory.length) {
        if (modalTbody) modalTbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted)">No history available</td></tr>';
        return;
      }
      const html = rateHistory.map(h => `
        <tr>
          <td>${new Date(h.created_at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' })}</td>
          <td>₹${h.old_rate}</td>
          <td style="font-weight:600; color:var(--primary)">₹${h.new_rate}</td>
          <td>${h.updated_by_name}</td>
        </tr>
      `).join('');
      if (modalTbody) modalTbody.innerHTML = html;
    };

    // Bind Manage Rate Button - opens a full modal
    container.querySelector('#manage-rate-btn')?.addEventListener('click', () => {
      const modal = document.createElement('div');
      modal.className = 'fin-modal-overlay';
      modal.innerHTML = `
        <div class="fin-modal" style="max-width:800px; width:90%;">
          <h3 style="margin:0 0 1rem">Manage Student Hourly Rate</h3>
          
          <div style="display:flex; gap:1.5rem; flex-wrap:wrap;">
            <div style="flex:1; min-width:200px;">
              <div style="background:#f8fafb; border:1px solid var(--border-subtle); border-radius:6px; padding:1rem; margin-bottom:1rem;">
                <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase; margin-bottom:0.25rem;">Current Rate</div>
                <div style="font-size:1.5rem; font-weight:700; color:var(--primary);" id="modal-current-rate">₹${currentGlobalRate}/hour</div>
              </div>
              <div class="fin-form-group">
                <label>New Rate (₹)</label>
                <input type="number" class="fin-input" id="modal-new-rate" placeholder="Enter new rate" min="0" step="0.01" value="${currentGlobalRate}">
              </div>
              <button class="fin-btn primary w-full" id="modal-save-rate" style="margin-top:0.5rem">Save New Rate</button>
            </div>
            
            <div style="flex:2; min-width:300px;">
              <div style="font-size:0.85rem; font-weight:600; margin-bottom:0.5rem">Rate Change History</div>
              <div class="fin-table-wrap" style="max-height: 200px; overflow-y: auto;">
                <table class="fin-table" style="font-size:0.8rem">
                  <thead>
                    <tr>
                      <th>Date</th>
                      <th>Old</th>
                      <th>New</th>
                      <th>By</th>
                    </tr>
                  </thead>
                  <tbody id="modal-rate-history-tbody">
                    <tr><td colspan="4" style="text-align:center;color:var(--text-muted)">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
          
          <div style="margin-top:1.5rem; text-align:right;">
            <button class="fin-btn outline" id="modal-close-btn">Close</button>
          </div>
        </div>
      `;
      document.body.appendChild(modal);

      const modalTbody = modal.querySelector('#modal-rate-history-tbody');
      renderRateHistory(modalTbody);

      modal.querySelector('#modal-close-btn').addEventListener('click', () => modal.remove());
      modal.querySelector('#modal-save-rate').addEventListener('click', async () => {
        const newRateStr = modal.querySelector('#modal-new-rate').value;
        const newRate = parseFloat(newRateStr);
        if (isNaN(newRate) || newRate < 0) { alert('Enter a valid positive rate'); return; }

        const saveBtn = modal.querySelector('#modal-save-rate');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
        try {
          await financeService.updateStudentHourlyRate({ new_rate: newRate });
          currentGlobalRate = newRate;
          modal.querySelector('#modal-current-rate').textContent = '\u20b9' + newRate + '/hour';

          rateHistory = await financeService.getStudentHourlyRateHistory();
          renderRateHistory(modalTbody);

          saveBtn.disabled = false;
          saveBtn.textContent = 'Save New Rate';
        } catch (e) {
          alert('Failed to update rate: ' + e.message);
          saveBtn.disabled = false;
          saveBtn.textContent = 'Save New Rate';
        }
      });
    });

    const projectFilter = container.querySelector('#project-filter');
    const searchInput = container.querySelector('#search-input');
    const desgFilter = container.querySelector('#desg-filter');
    const statusFilter = container.querySelector('#status-filter');

    projectFilter.addEventListener('change', () => { currentPage = 1; renderTable(); });
    searchInput.addEventListener('input', () => { currentPage = 1; renderTable(); });
    desgFilter.addEventListener('change', () => { currentPage = 1; renderTable(); });
    statusFilter.addEventListener('change', () => { currentPage = 1; renderTable(); });

    container.querySelector('#clear-filters-btn').addEventListener('click', () => {
      projectFilter.value = 'All';
      searchInput.value = '';
      desgFilter.value = 'All';
      statusFilter.value = 'All';
      currentPage = 1;
      renderTable();
    });

    loadData();

  } catch (e) {
    container.innerHTML = `<div class="alert-error">Failed to load payroll data: ${e.message}</div>`;
  }

  return container;
}

export default StudentPayroll;
