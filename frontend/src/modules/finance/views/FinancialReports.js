import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import html2pdf from 'html2pdf.js';

export async function FinancialReports(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const esc = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  let data = {};

  const buildPDFHTML = (type, typeLabel, projectLabel, reportHTML) => `
    <div style="position:relative; font-family: Arial, sans-serif; color: #1a1a1a; padding: 40px; max-width: 950px; margin: 0 auto; overflow:hidden;">
      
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

      <!-- ALL PDF REPORT CONTENT (z-index: 1) -->
      <div style="position: relative; z-index: 1;">
        <table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:3px solid var(--primary); padding-bottom:14px; margin-bottom:24px;">
          <tr>
            <td style="vertical-align:bottom;">
              <div style="font-size:20px; font-weight:900; color:var(--primary); margin-bottom:4px;">Financial Report</div>
              <div style="font-size:13px; font-weight:700; color:#333;">${typeLabel}</div>
              <div style="font-size:12px; color:#888; margin-top:4px;">
                Filter: ${projectLabel}&nbsp;&nbsp;|&nbsp;&nbsp;Generated: ${new Date().toLocaleDateString('en-IN', { year: 'numeric', month: 'long', day: 'numeric' })}
              </div>
            </td>
            <td style="vertical-align:top; text-align:right;">
              <img
                src="/assets/RlabZ_Logo.png"
                alt="RLabZ Logo"
                style="height: 56px; width: auto; display: inline-block; object-fit: contain;"
                onerror="this.style.display='none'"
              />
            </td>
          </tr>
        </table>

        ${reportHTML}

        <div style="margin-top:30px; text-align:center; font-size:10px; color:#bbb; border-top:1px solid var(--border-subtle); padding-top:12px;">
          This is a system-generated report from RLabZ ERP. Data is indicative and subject to final verification.
        </div>
      </div>
    </div>
  `;

  const tableStyle = 'width:100%; border-collapse:collapse; margin-bottom:20px; font-size:12px;';
  const thStyle = 'padding:9px 12px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); border-bottom:2px solid var(--border-subtle); font-weight:700; background:var(--bg-canvas-light);';
  const tdStyle = 'padding:9px 12px; border-bottom:1px solid var(--border-subtle);';

  const renderReport = async () => {
    const reportContent = container.querySelector('#report-content');
    const noResults = container.querySelector('#no-report-results');
    const previewPanel = container.querySelector('#report-preview-panel');

    if (!reportContent) return;

    noResults.querySelector('p').textContent = 'No data available for the selected filters.';

    const type = container.querySelector('#report-type').value;
    const projectFilter = container.querySelector('#report-project').value;

    if (type === 'Transactions') {
      const sort = container.querySelector('#report-transaction-sort').value;
      const txnTypeFilter = container.querySelector('#report-transaction-type')?.value || 'All';
      const fetched = await financeService.getTransactions({
        sort,
        project_id: projectFilter === 'All' ? '' : projectFilter
      });
      data.transactions = txnTypeFilter === 'All'
        ? fetched
        : fetched.filter(t => t.type === txnTypeFilter);
    } else if (type === 'DesignPayroll') {
      data.designPayrollFiltered = await financeService.getDesignPayments(
        projectFilter === 'All' ? null : projectFilter
      );
    }

    let html = '';
    let hasData = true;

    if (type === 'ProjectProfitability') {
      if (projectFilter === 'external_design' || projectFilter.startsWith('ticket:')) {
        const pools = data.externalDesignPools || [];
        const filteredPools = projectFilter === 'external_design'
          ? pools
          : pools.filter(p => String(p.design_ticket_id) === projectFilter.slice('ticket:'.length));

        if (!filteredPools.length) {
          hasData = false;
          noResults.querySelector('p').textContent = 'No external design billing or payroll records found for this filter.';
        } else {
          html = `
            <h3 style="margin:0 0 12px 0;font-size:15px;">External Design Profitability Report</h3>
            <table class="fin-table">
              <thead><tr>
                <th>Design Ticket / Client</th><th>Billing (Incl. GST)</th><th>Collected</th><th>Pending from Client</th><th>Design Payroll Expenses</th><th>Net Balance</th>
              </tr></thead>
              <tbody>
                ${filteredPools.map(p => {
                  const billing = Number(p.total_invoiced || 0);
                  const collected = Number(p.total_collected || 0);
                  const pending = Number(p.pending_collection || 0);
                  const expenses = Number(p.consumed_payroll || 0);
                  const net = collected - expenses;
                  return `<tr>
                    <td><div style="font-weight:600">${esc(p.ticket_number)} — ${esc(p.title)}</div><div style="font-size:0.75rem;color:var(--text-muted)">${esc(p.client_name || 'No external invoice client')}</div></td>
                    <td style="font-weight:600">${fmt(billing)}</td>
                    <td style="color:var(--primary);font-weight:600">${fmt(collected)}</td>
                    <td style="color:#d97706;font-weight:600">${fmt(pending)}</td>
                    <td style="color:#ef4444;font-weight:600">${fmt(expenses)}</td>
                    <td style="font-weight:700;color:${net >= 0 ? 'var(--primary)' : '#ef4444'}">${fmt(net)}</td>
                  </tr>`;
                }).join('')}
              </tbody>
            </table>
          `;
        }
      } else {
        const filtered = projectFilter === 'All' ? data.projects : data.projects.filter(p => p.id.toString() === projectFilter);
        if (!filtered.length) { hasData = false; } else {
          html = `
            <h3 style="margin:0 0 12px 0;font-size:15px;">Project Profitability Report</h3>
            <table class="fin-table">
              <thead><tr>
                <th>Project</th><th>Billing</th><th>Collected</th><th>Pending from Client</th><th>Expenses</th><th>Project Profit</th>
              </tr></thead>
              <tbody>
                ${filtered.map(p => {
                  const pf = p.project_finance || {};
                  const billing = pf.total_invoiced || 0;
                  const collected = pf.total_collected || 0;
                  const pending = pf.pending_amount || 0;
                  const expenses = pf.total_expenses || 0;
                  const profit = collected - expenses;
                  return `<tr>
                  <td><div style="font-weight:600">${esc(p.title || p.name || 'Unknown')}</div><div style="font-size:0.75rem;color:var(--text-muted)">${esc(p.client_name || '-')}</div></td>
                  <td style="font-weight:600">${fmt(billing)}</td>
                  <td style="color:var(--primary);font-weight:600">${fmt(collected)}</td>
                  <td style="color:#d97706;font-weight:600">${fmt(pending)}</td>
                  <td style="color:#ef4444;font-weight:600">${fmt(expenses)}</td>
                  <td style="font-weight:700;color:${profit >= 0 ? 'var(--primary)' : '#ef4444'}">${fmt(profit)}</td>
                </tr>`;
                }).join('')}
              </tbody>
            </table>
          `;
        }
      }
    }
    else if (type === 'Payroll') {
      const filtered = projectFilter === 'All'
        ? data.payroll
        : data.payroll.filter(p => (p.project_id || '').toString() === projectFilter);

      if (!filtered.length) {
        hasData = false;
        const noResultsEl = container.querySelector('#no-report-results');
        if (noResultsEl) {
          if (projectFilter === 'external_design' || projectFilter.startsWith('ticket:')) {
            noResultsEl.querySelector('p').textContent = 'Developer Student Payroll applies to ERP Projects only. Select Design Student Payroll or All Transactions for External Design.';
          } else {
            noResultsEl.querySelector('p').textContent = projectFilter !== 'All'
              ? 'No student payroll records found for this project.'
              : 'No payroll records found.';
          }
        }
      } else {
        html = `
          <h3 style="margin:0 0 12px 0;font-size:15px;">Student Payroll Report</h3>
          <table class="fin-table">
            <thead><tr>
              <th>Student</th><th>Designation</th><th>Project</th><th>Approved Hrs</th><th>Rate</th><th>Gross Amount</th><th>Amount Paid</th><th>Status</th>
            </tr></thead>
            <tbody>
              ${filtered.map(pr => {
                const dc = (pr.designation === 'Nova') ? 'nova' : (pr.designation === 'Orbit' ? 'orbit' : 'spark');
                return `<tr>
                  <td><div style="font-weight:600">${esc(pr.student_name || 'Student')}</div><div style="font-size:0.75rem;color:var(--text-muted)">ID:${pr.project_student_id || pr.id}</div></td>
                  <td><span class="fin-badge ${dc}">${esc(pr.designation || 'None')}</span></td>
                  <td>${esc(pr.project_name || '-')}</td>
                  <td style="font-weight:600">${pr.approved_hours || 0}h</td>
                  <td style="font-size:0.82rem">₹${pr.hourly_rate || 0}/hr</td>
                  <td style="font-weight:700">${fmt(pr.gross_amount || 0)}</td>
                  <td style="color:var(--primary);font-weight:600">${fmt(pr.amount_paid || 0)}</td>
                  <td><span class="fin-badge ${pr.status === 'Paid' ? 'success' : 'warning'}">${esc(pr.status || 'Pending')}</span></td>
                </tr>`;
              }).join('')}
            </tbody>
          </table>
        `;
      }
    }
    else if (type === 'DesignPayroll') {
      const ds = data.designPayrollFiltered?.students || [];
      if (!ds.length) {
        hasData = false;
        const noResultsEl = container.querySelector('#no-report-results');
        if (noResultsEl) {
          noResultsEl.querySelector('p').textContent = projectFilter !== 'All'
            ? 'No design student payroll records found for the selected filter.'
            : 'No design student payroll records found.';
        }
      } else {
        const totalExpected = ds.reduce((s, st) => s + Number(st.expected_amount || 0), 0);
        const totalPaid = ds.reduce((s, st) => s + Number(st.amount_paid || 0), 0);
        const totalRem = ds.reduce((s, st) => s + Number(st.remaining_payable || 0), 0);
        html = `
          <h3 style="margin:0 0 12px 0;font-size:15px;">Design Student Payroll Report</h3>
          <table class="fin-table">
            <thead><tr>
              <th>Designer</th><th>Designation</th><th>Verified Deliverables</th><th>Expected Amount</th><th>Amount Paid</th><th>Remaining Payable</th><th>Status</th>
            </tr></thead>
            <tbody>
              ${ds.map(st => `<tr>
                <td><div style="font-weight:600">${esc(st.student_name || 'Designer')}</div><div style="font-size:0.75rem;color:var(--text-muted)">ID: #${st.student_id}</div></td>
                <td><span class="fin-badge neutral">${esc(st.designation || 'Design Team')}</span></td>
                <td style="font-size:0.82rem;color:var(--text-muted)">${esc(st.breakdown_summary || 'None')}</td>
                <td style="font-weight:700">${fmt(st.expected_amount || 0)}</td>
                <td style="color:var(--primary);font-weight:600">${fmt(st.amount_paid || 0)}</td>
                <td style="color:#d97706;font-weight:600">${fmt(st.remaining_payable || 0)}</td>
                <td><span class="fin-badge ${st.status === 'Paid' ? 'success' : 'warning'}">${esc(st.status || 'Pending')}</span></td>
              </tr>`).join('')}
            </tbody>
            <tfoot>
              <tr style="background:#f8fafc; font-weight:700;">
                <td colspan="3" style="text-align:right;">Totals (${ds.length} designer${ds.length === 1 ? '' : 's'}):</td>
                <td>${fmt(totalExpected)}</td>
                <td style="color:var(--primary);">${fmt(totalPaid)}</td>
                <td style="color:#d97706;">${fmt(totalRem)}</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        `;
      }
    }
    else if (type === 'Transactions') {
      const filtered = data.transactions || [];
      if (!filtered.length) {
        hasData = false;
        noResults.querySelector('p').textContent = 'No transactions match the selected project / design source and type filters.';
      } else {
        const totalIncome = filtered.reduce((s, t) => s + (t.incomeExpense === 'Income' ? Number(t.amount || 0) : 0), 0);
        const totalExpense = filtered.reduce((s, t) => s + (t.incomeExpense === 'Expense' ? Number(t.amount || 0) : 0), 0);
        const net = totalIncome - totalExpense;
        html = `
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:12px;">
            <h3 style="margin:0;font-size:15px;">Transaction Report (${filtered.length})</h3>
            <div style="display:flex; gap:1.25rem; font-size:0.84rem; flex-wrap:wrap;">
              <span>Income: <strong style="color:var(--primary)">+${fmt(totalIncome)}</strong></span>
              <span>Expenses: <strong style="color:#ef4444">−${fmt(totalExpense)}</strong></span>
              <span>Net: <strong style="color:${net >= 0 ? 'var(--primary)' : '#ef4444'}">${fmt(net)}</strong></span>
            </div>
          </div>
          <table class="fin-table">
            <thead><tr>
              <th>Txn ID</th><th>Date</th><th>Project / Source</th><th>Type</th><th>Description</th><th>Amount</th><th>Category</th>
            </tr></thead>
            <tbody>
              ${filtered.map(t => `<tr>
                <td style="font-family:monospace;font-size:0.8rem;font-weight:600;color:var(--primary)">${esc(t.id || '—')}</td>
                <td style="white-space:nowrap">${esc(t.date)}</td>
                <td style="font-weight:600">${esc(t.projectName)}</td>
                <td><span class="fin-badge ${t.type === 'Client Payment' ? 'success' : (t.type === 'Design Payroll' ? 'info' : 'neutral')}" style="font-size:0.72rem">${esc(t.type)}</span></td>
                <td style="font-size:0.82rem;color:var(--text-muted)">${esc(t.desc)}</td>
                <td style="font-weight:700">${fmt(t.amount)}</td>
                <td><span class="fin-badge ${t.incomeExpense === 'Income' ? 'success' : 'neutral'}" style="font-size:0.72rem">${esc(t.incomeExpense)}</span></td>
              </tr>`).join('')}
            </tbody>
          </table>
        `;
      }
    }
    else {
      html = `
        <div style="padding:2rem; text-align:center; color:var(--text-muted);">
          <p style="font-size:0.9rem;margin:0">${type} report is available as a configurable placeholder.<br>
          Connect to the Laravel API to populate with real-time aggregated data.</p>
        </div>
      `;
      hasData = true;
    }

    if (!hasData) {
      reportContent.innerHTML = '';
      noResults.style.display = 'block';
    } else {
      noResults.style.display = 'none';
      reportContent.innerHTML = html;
    }

    previewPanel.style.display = 'block';
  };

  const generatePDF = async () => {
    const type = container.querySelector('#report-type').value;
    const typeLabel = container.querySelector('#report-type').options[container.querySelector('#report-type').selectedIndex].text;
    const projectLabel = container.querySelector('#report-project').options[container.querySelector('#report-project').selectedIndex].text;
    const reportHTML = container.querySelector('#report-content').innerHTML;

    if (!reportHTML.trim()) { alert('Please generate a report first.'); return; }

    const fullHTML = buildPDFHTML(type, typeLabel, projectLabel, reportHTML
      .replace(/var\(--primary\)/g, 'var(--primary)')
      .replace(/var\(--text-muted\)/g, 'var(--text-muted)')
      .replace(/var\(--text-main\)/g, '#1a1a1a')
    );

    const wrapper = document.createElement('div');
    wrapper.innerHTML = fullHTML;
    wrapper.querySelectorAll('.fin-badge').forEach(el => {
      const cls = [...el.classList];
      if (cls.includes('success')) { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:var(--border-color);color:var(--primary);'; }
      else if (cls.includes('warning')) { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:#fef3c7;color:#92400e;'; }
      else if (cls.includes('nova')) { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:var(--primary-light);color:var(--primary);border:1px solid var(--border-color);'; }
      else if (cls.includes('orbit')) { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;'; }
      else if (cls.includes('spark')) { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:#fffbeb;color:#92400e;border:1px solid #fde68a;'; }
      else { el.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:700;background:#f1f5f9;color:#475569;'; }
    });

    wrapper.querySelectorAll('.fin-table').forEach(t => {
      t.style.cssText = tableStyle;
    });
    wrapper.querySelectorAll('.fin-table th').forEach(th => { th.style.cssText = thStyle; });
    wrapper.querySelectorAll('.fin-table td').forEach(td => { td.style.cssText = tdStyle; });

    const btn = container.querySelector('#download-pdf-btn');
    const originalHTML = btn.innerHTML;
    btn.innerHTML = '<span class="fin-spinner"></span> Generating...';
    btn.disabled = true;

    try {
      await html2pdf().set({
        margin: [0.45, 0.45, 0.45, 0.45],
        filename: `RLabZ_${typeLabel.replace(/\s+/g, '_')}_Report.pdf`,
        image: { type: 'jpeg', quality: 0.97 },
        html2canvas: { scale: 2, useCORS: true, logging: false, width: 1050 },
        jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape' },
        pagebreak: { mode: 'css', avoid: 'tr' }
      }).from(wrapper).save();
    } catch (err) {
      alert('PDF generation failed: ' + err.message);
    } finally {
      btn.innerHTML = originalHTML;
      btn.disabled = false;
    }
  };

  container.innerHTML = `
    <div class="fin-page-header">
      <div>
        <h1>Financial Reports</h1>
        <p>Generate and export project, payroll, and transaction reports</p>
      </div>
    </div>

    <!-- Report Configurator -->
    <div class="fin-panel">
      <div class="fin-panel-header">
        <div class="fin-panel-title">Report Configuration</div>
      </div>
      <div class="fin-filter-bar" id="report-config-bar" style="margin-bottom:0; box-shadow:none; border:none; padding:1.5rem; background:transparent; display:flex; justify-content:center; align-items:center;">
        <div style="color:var(--text-muted);"><span class="fin-spinner" style="margin-right:10px"></span> Loading report data...</div>
      </div>
    </div>

    <!-- Report Preview -->
    <div id="report-preview-panel" class="fin-panel" style="display:none;">
      <div class="fin-panel-header">
        <div class="fin-panel-title">Report Preview</div>
        <button class="fin-btn outline sm" id="download-pdf-btn">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
          Download PDF
        </button>
      </div>
      <div id="report-content" class="fin-table-wrap"></div>
      <div id="no-report-results" style="display:none;text-align:center;padding:2.5rem;color:var(--text-muted)">
        <p style="margin:0;font-size:0.9rem">No data available for the selected filters.</p>
      </div>
    </div>
  `;

  const loadData = async () => {
    try {
      const [summaryRes, projectsRes, invoicesRes, payrollRes, extTicketsRes, designPayrollRes] = await Promise.all([
        financeService.getDashboardSummary(),
        financeService.getProjectFinances(),
        financeService.getInvoices(),
        financeService.getStudentPayroll(),
        financeService.getExternalDesignTickets().catch(() => []),
        financeService.getDesignPayments().catch(() => ({ external_design_pools: [] }))
      ]);
      data.summary = summaryRes;
      data.projects = projectsRes || [];
      data.invoices = invoicesRes || [];
      data.payroll = payrollRes || [];
      data.externalTickets = (extTicketsRes || []).filter(ticket => ticket.is_external_design);
      data.externalDesignPools = designPayrollRes?.external_design_pools || [];

      const configBar = container.querySelector('#report-config-bar');
      configBar.style = "margin-bottom:0; box-shadow:none; border:none; padding:0; background:transparent;";
      configBar.innerHTML = `
          <div class="fin-filter-group" style="min-width:220px; max-width:340px;">
            <label>Report Type</label>
            <div class="fin-select-wrap">
              <select id="report-type" class="fin-input">
                <option value="ProjectProfitability">Project Profitability</option>
                <option value="Payroll">Student Payroll</option>
                <option value="DesignPayroll">Design Student Payroll</option>
                <option value="Transactions">All Transactions</option>
              </select>
            </div>
          </div>
          <div class="fin-filter-group" style="min-width:220px; max-width:340px;">
            <label>Project / Design Source Filter</label>
            <div class="fin-select-wrap">
              <select id="report-project" class="fin-input">
                <option value="All">All Projects &amp; Sources</option>
                <option value="external_design">External Design Tickets (All)</option>
                ${data.projects.length > 0 ? `<optgroup label="ERP Projects">${data.projects.map(p => `<option value="${p.id}">${esc(p.title || p.name)}</option>`).join('')}</optgroup>` : ''}
                ${data.externalTickets.length > 0 ? `<optgroup label="External Design Tickets">${data.externalTickets.map(t => `<option value="ticket:${t.id}">${esc(t.ticket_number)} — ${esc(t.title)}${t.external_project_name ? ` (${esc(t.external_project_name)})` : ''}</option>`).join('')}</optgroup>` : ''}
              </select>
            </div>
          </div>
          <div class="fin-filter-group" id="report-transaction-type-group" style="min-width:180px; max-width:240px; display:none;">
            <label for="report-transaction-type">Transaction Type</label>
            <div class="fin-select-wrap">
              <select id="report-transaction-type" class="fin-input">
                <option value="All">All Types</option>
                <option value="Client Payment">Client Payment</option>
                <option value="Student Payroll">Student Payroll</option>
                <option value="Design Payroll">Design Payroll</option>
                <option value="Faculty/Resource">Faculty/Resource</option>
                <option value="Hosting & Domain">Hosting &amp; Domain</option>
                <option value="SSL Renewal">SSL Renewal</option>
                <option value="Maintenance Support">Maintenance Support</option>
              </select>
            </div>
          </div>
          <div class="fin-filter-group" id="report-transaction-sort-group" style="min-width:180px; max-width:240px; display:none;">
            <label for="report-transaction-sort">Transaction Order</label>
            <div class="fin-select-wrap">
              <select id="report-transaction-sort" class="fin-input">
                <option value="newest">Newest First</option>
                <option value="income_first">Income First</option>
                <option value="expense_first">Expense First</option>
              </select>
            </div>
          </div>
          <div style="align-self:flex-end;">
            <button class="fin-btn primary" id="generate-btn">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
              Generate Report
            </button>
          </div>
      `;

      container.querySelector('#report-type').addEventListener('change', (event) => {
        const isTxns = event.target.value === 'Transactions';
        container.querySelector('#report-transaction-sort-group').style.display = isTxns ? '' : 'none';
        container.querySelector('#report-transaction-type-group').style.display = isTxns ? '' : 'none';
      });
      container.querySelector('#generate-btn').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
          await renderReport();
        } catch (e) {
          alert(`Failed to generate report: ${e.message}`);
        } finally {
          button.disabled = false;
        }
      });
      container.querySelector('#download-pdf-btn').addEventListener('click', generatePDF);

    } catch (e) {
      container.querySelector('#report-config-bar').innerHTML = `<div class="alert-error" style="width:100%">Failed to load reports module: ${e.message} <button class="fin-btn outline sm" onclick="window.location.reload()" style="margin-left:10px">Retry</button></div>`;
    }
  };

  loadData();

  return container;
}

export default FinancialReports;
