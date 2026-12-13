import { financeService } from '../services/FinanceService.js';
import { updateFinanceSidebar } from '../layouts/FinanceLayout.js';
import { renderPagination, setupPaginationListeners } from '../utils/pagination.js';

export async function Transactions(route, router) {
  const container = document.createElement('div');
  container.className = 'finance-module animate-fade-in';
  setTimeout(updateFinanceSidebar, 0);

  const fmt = (n) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n);
  const fmtDate = (d) => {
    if (!d) return '-';
    const dt = new Date(d);
    return isNaN(dt) ? d : dt.toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' });
  };
  const esc = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  let transactions = [];
  let allProjects = [];
  let externalTickets = [];
  let currentPage = 1;
  const itemsPerPage = 10;

  const renderTable = () => {
    const tbody = container.querySelector('#txn-tbody');
    const noResults = container.querySelector('#no-results');
    const summaryStrip = container.querySelector('#txn-summary-strip');
    if (!tbody) return;

    const searchTerm = container.querySelector('#search-input').value.toLowerCase();
    const typeFilter = container.querySelector('#filter-type').value;
    const projectFilter = container.querySelector('#filter-project').value;
    const ieFilter = container.querySelector('#filter-ie').value;
    const dateFrom = container.querySelector('#filter-date-from').value;
    const dateTo = container.querySelector('#filter-date-to').value;
    const sortVal = container.querySelector('#filter-sort').value;

    let filtered = transactions.filter(t => {
      const matchSearch = !searchTerm
        || (t.projectName || '').toLowerCase().includes(searchTerm)
        || (t.id || '').toLowerCase().includes(searchTerm)
        || (t.desc || '').toLowerCase().includes(searchTerm)
        || (t.type || '').toLowerCase().includes(searchTerm)
        || (t.designTicketNumber || '').toLowerCase().includes(searchTerm)
        || (t.externalClientName || '').toLowerCase().includes(searchTerm);
      const matchType = typeFilter === 'All' || t.type === typeFilter;
      let matchProject = true;
      if (projectFilter === 'external_design') {
        matchProject = Boolean(t.isExternalDesign);
      } else if (projectFilter.startsWith('ticket:')) {
        const targetTid = projectFilter.slice('ticket:'.length);
        matchProject = String(t.designTicketId || '') === targetTid;
      } else if (projectFilter !== 'All') {
        matchProject = String(t.projectId || '') === projectFilter;
      }
      const matchIE = ieFilter === 'All' || t.incomeExpense === ieFilter;
      
      let matchDate = true;
      if (dateFrom || dateTo) {
         const tDate = new Date(t.date);
         tDate.setHours(0,0,0,0); // normalize for comparison
         if (dateFrom) {
            const dFrom = new Date(dateFrom);
            dFrom.setHours(0,0,0,0);
            if (tDate < dFrom) matchDate = false;
         }
         if (dateTo) {
            const dTo = new Date(dateTo);
            dTo.setHours(0,0,0,0);
            if (tDate > dTo) matchDate = false;
         }
      }
      
      return matchSearch && matchType && matchProject && matchIE && matchDate;
    });

    filtered.sort((a, b) => {
      if (sortVal === 'date-desc') return new Date(b.date) - new Date(a.date);
      if (sortVal === 'date-asc') return new Date(a.date) - new Date(b.date);
      if (sortVal === 'amt-desc') return b.amount - a.amount;
      if (sortVal === 'amt-asc') return a.amount - b.amount;
      return 0;
    });

    const totalIncome = filtered.reduce((sum, t) => sum + (t.incomeExpense === 'Income' ? Number(t.amount || 0) : 0), 0);
    const totalExpense = filtered.reduce((sum, t) => sum + (t.incomeExpense === 'Expense' ? Number(t.amount || 0) : 0), 0);
    const designPayrollTotal = filtered.reduce((sum, t) => sum + (t.type === 'Design Payroll' ? Number(t.amount || 0) : 0), 0);
    const netFlow = totalIncome - totalExpense;

    if (summaryStrip) {
      summaryStrip.innerHTML = `
        <div class="fin-kpi-card dark-green">
          <div class="kpi-label">Filtered Income</div>
          <div class="kpi-value">${fmt(totalIncome)}</div>
          <div class="kpi-sub">Project &amp; external client receipts</div>
        </div>
        <div class="fin-kpi-card warning">
          <div class="kpi-label">Filtered Expenses</div>
          <div class="kpi-value">${fmt(totalExpense)}</div>
          <div class="kpi-sub">Payroll, faculty &amp; operational costs</div>
        </div>
        <div class="fin-kpi-card blue">
          <div class="kpi-label">Design Payroll</div>
          <div class="kpi-value">${fmt(designPayrollTotal)}</div>
          <div class="kpi-sub">Design student payouts in view</div>
        </div>
        <div class="fin-kpi-card ${netFlow >= 0 ? 'primary' : 'danger'}">
          <div class="kpi-label">Net Cash Flow</div>
          <div class="kpi-value">${fmt(netFlow)}</div>
          <div class="kpi-sub">Income minus expenses</div>
        </div>
      `;
    }

    const countEl = container.querySelector('#results-count');
    if (countEl) countEl.textContent = `${filtered.length} transactions`;

    if (filtered.length === 0) {
      tbody.innerHTML = '';
      noResults.style.display = 'block';
      container.querySelector('#pagination-container').innerHTML = '';
    } else {
      noResults.style.display = 'none';

      const totalPages = Math.ceil(filtered.length / itemsPerPage);
      if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;

      const start = (currentPage - 1) * itemsPerPage;
      const paginated = filtered.slice(start, start + itemsPerPage);

      tbody.innerHTML = paginated.map(t => {
        const isIncome = t.incomeExpense === 'Income';
        const amtColor = isIncome ? 'color:var(--primary)' : 'color:var(--text-main)';
        const amtPrefix = isIncome ? '+' : '−';
        const typeBadgeClass = t.type === 'Client Payment'
          ? 'success'
          : (t.type === 'Design Payroll' ? 'info' : 'neutral');
        return `
          <tr>
            <td style="font-family:monospace;font-size:0.8rem;color:var(--primary);font-weight:600;">${esc(t.id || '—')}</td>
            <td style="white-space:nowrap;color:var(--text-muted)">${fmtDate(t.date)}</td>
            <td>
              <div style="font-weight:600; display:flex; align-items:center; gap:0.4rem; flex-wrap:wrap;">
                <span>${esc(t.projectName)}</span>
                ${t.isExternalDesign ? '<span class="fin-badge info" style="font-size:0.66rem;">External Design</span>' : ''}
              </div>
            </td>
            <td><span class="fin-badge ${typeBadgeClass}" style="font-size:0.72rem">${esc(t.type)}</span></td>
            <td style="font-size:0.825rem;color:var(--text-muted);max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${esc(t.desc)}">${esc(t.desc)}</td>
            <td style="font-weight:700;${amtColor}">${amtPrefix} ${fmt(t.amount)}</td>
            <td>
              <span class="fin-badge ${isIncome ? 'success' : 'neutral'}" style="font-size:0.72rem">${esc(t.incomeExpense)}</span>
            </td>
            <td><span class="fin-badge success" style="font-size:0.72rem">${esc(t.status)}</span></td>
          </tr>
        `;
      }).join('');

      const paginationContainer = container.querySelector('#pagination-container');
      paginationContainer.innerHTML = renderPagination(filtered.length, currentPage, itemsPerPage);
      setupPaginationListeners(paginationContainer, (page) => {
        currentPage = page;
        renderTable();
      });
    }
  };

  try {
    const [txnsRes, projectsRes, extTicketsRes] = await Promise.all([
      financeService.getTransactions(),
      financeService.getProjectsList(),
      financeService.getExternalDesignTickets().catch(() => [])
    ]);
    transactions = txnsRes || [];
    allProjects = projectsRes || [];
    externalTickets = (extTicketsRes || []).filter(ticket => ticket.is_external_design);

    container.innerHTML = `
      <div class="fin-page-header">
        <div>
          <h1>Financial Transactions</h1>
          <p>Master ledger — all RLabZ financial activities</p>
        </div>
      </div>

      <div id="txn-summary-strip" class="fin-kpi-strip" style="margin-bottom:1.25rem;"></div>

      <!-- Filter Bar -->
      <div class="fin-filter-bar">
        <div class="fin-filter-group" style="flex:2; min-width:180px;">
          <label>Search</label>
          <div class="fin-search-wrap">
            <svg class="search-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="text" id="search-input" class="fin-input" placeholder="Search ID, project, ticket, client, description...">
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:170px; max-width:240px;">
          <label>Project / Design Source</label>
          <div class="fin-select-wrap">
            <select id="filter-project" class="fin-input">
              <option value="All">All Projects &amp; Sources</option>
              <option value="external_design">All External Design</option>
              ${allProjects.length > 0 ? `<optgroup label="ERP Projects">${allProjects.map(p => `<option value="${p.id}">${esc(p.name)}</option>`).join('')}</optgroup>` : ''}
              ${externalTickets.length > 0 ? `<optgroup label="External Design Tickets">${externalTickets.map(t => `<option value="ticket:${t.id}">${esc(t.ticket_number)} — ${esc(t.title)}</option>`).join('')}</optgroup>` : ''}
            </select>
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:140px; max-width:180px;">
          <label>Type</label>
          <div class="fin-select-wrap">
            <select id="filter-type" class="fin-input">
              <option value="All">All Types</option>
              <option value="Client Payment">Client Payment</option>
              <option value="Student Payroll">Student Payroll</option>
              <option value="Design Payroll">Design Payroll</option>
              <option value="Faculty/Resource">Faculty/Resource</option>
              <option value="Hosting & Domain">Hosting & Domain</option>
              <option value="SSL Renewal">SSL Renewal</option>
              <option value="Maintenance Support">Maintenance Support</option>
              <option value="Other Expense">Other Expense</option>
            </select>
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:130px; max-width:160px;">
          <label>Income / Expense</label>
          <div class="fin-select-wrap">
            <select id="filter-ie" class="fin-input">
              <option value="All">All</option>
              <option value="Income">Income</option>
              <option value="Expense">Expense</option>
            </select>
          </div>
        </div>
        <div class="fin-filter-group" style="min-width:130px;">
          <label>Date From</label>
          <input type="date" id="filter-date-from" class="fin-input">
        </div>
        <div class="fin-filter-group" style="min-width:130px;">
          <label>Date To</label>
          <input type="date" id="filter-date-to" class="fin-input">
        </div>
        <div class="fin-filter-group" style="min-width:160px;">
          <label>Sort</label>
          <div class="fin-select-wrap">
            <select id="filter-sort" class="fin-input">
              <option value="date-desc">Newest &rarr; Oldest</option>
              <option value="date-asc">Oldest &rarr; Newest</option>
              <option value="amt-desc">Amount: High &rarr; Low</option>
              <option value="amt-asc">Amount: Low &rarr; High</option>
            </select>
          </div>
        </div>
        <div style="align-self:flex-end;">
          <button id="clear-filters-btn" class="fin-btn outline">Clear</button>
        </div>
      </div>

      <div class="fin-panel">
        <div class="fin-panel-header">
          <div class="fin-panel-title">Transaction Ledger</div>
          <div id="results-count" style="font-size:0.8rem;color:var(--text-muted)"></div>
        </div>
        <div class="fin-table-wrap">
          <table class="fin-table">
            <thead>
              <tr>
                <th>Transaction ID</th>
                <th>Date</th>
                <th>Project</th>
                <th>Type</th>
                <th>Description</th>
                <th>Amount</th>
                <th>Category</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="txn-tbody"></tbody>
          </table>
          <div id="no-results" style="display:none;text-align:center;padding:2.5rem;color:var(--text-muted)">
            <p style="margin:0;font-size:0.9rem">No transactions match the current filters.</p>
          </div>
        </div>
        <div id="pagination-container"></div>
      </div>
    `;

    const resetPageAndRender = () => { currentPage = 1; renderTable(); };
    
    const urlParams = new URLSearchParams(window.location.search);
    const paramIe = urlParams.get('ie');
    const paramType = urlParams.get('type');
    const paramProject = urlParams.get('project');
    const paramSearch = urlParams.get('search');
    if (paramIe) container.querySelector('#filter-ie').value = paramIe;
    if (paramType) container.querySelector('#filter-type').value = paramType;
    if (paramProject) container.querySelector('#filter-project').value = paramProject;
    if (paramSearch) container.querySelector('#search-input').value = paramSearch;

    container.querySelector('#search-input').addEventListener('input', resetPageAndRender);
    container.querySelector('#filter-type').addEventListener('change', resetPageAndRender);
    container.querySelector('#filter-project').addEventListener('change', resetPageAndRender);
    container.querySelector('#filter-ie').addEventListener('change', resetPageAndRender);
    container.querySelector('#filter-date-from').addEventListener('change', resetPageAndRender);
    container.querySelector('#filter-date-to').addEventListener('change', resetPageAndRender);
    container.querySelector('#filter-sort').addEventListener('change', resetPageAndRender);

    container.querySelector('#clear-filters-btn').addEventListener('click', () => {
      container.querySelector('#search-input').value = '';
      container.querySelector('#filter-type').value = 'All';
      container.querySelector('#filter-project').value = 'All';
      container.querySelector('#filter-ie').value = 'All';
      container.querySelector('#filter-date-from').value = '';
      container.querySelector('#filter-date-to').value = '';
      container.querySelector('#filter-sort').value = 'date-desc';
      currentPage = 1;
      renderTable();
    });

    renderTable();

  } catch (e) {
    container.innerHTML = `<div class="alert-error">Failed to load transactions: ${e.message}</div>`;
  }

  return container;
}

export default Transactions;
