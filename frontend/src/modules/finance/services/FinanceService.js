import { API_BASE } from '@/core/config/api.js';

class FinanceService {
  async _fetch(endpoint, options = {}) {
    const token = localStorage.getItem('token');
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      ...(token ? { 'Authorization': `Bearer ${token}` } : {})
    };
    const response = await fetch(`${API_BASE}${endpoint}`, { ...options, headers });
    if (response.status === 401) {
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      window.location.href = '/auth/login';
      return null;
    }
    const data = await response.json();
    // Surface backend validation errors (Rule A / Rule B) as proper JS Errors
    // so view catch-blocks can display the exact server message to the user.
    if (response.status === 422) {
      const msg = data?.message || data?.error || 'Validation error.';
      throw new Error(msg);
    }
    if (!response.ok) {
      const msg = data?.message || data?.error || `Request failed (${response.status}).`;
      throw new Error(msg);
    }
    return data;
  }

  async getDashboardSummary() {
    return await this._fetch('/finance/dashboard') || { 
      totalBilling: 0, 
      totalCollected: 0, 
      pendingFromClient: 0,
      totalPayroll: 0, 
      totalFaculty: 0, 
      totalOtherExpenses: 0, 
      totalExpenses: 0,
      projectProfit: 0
    };
  }

  _extractArray(res) {
    if (Array.isArray(res)) return res;
    if (Array.isArray(res?.data)) return res.data;
    if (Array.isArray(res?.data?.data)) return res.data.data;
    return [];
  }

  async getProjectFinances() {
    const res = await this._fetch('/finance/projects');
    return this._extractArray(res);
  }

  async getProjectDetails(projectId) {
    return this._fetch(`/finance/projects/${projectId}`);
  }

  async getStudentPayroll(projectId = null) {
    const url = projectId ? `/finance/student-payments?project_id=${projectId}` : '/finance/student-payments';
    const res = await this._fetch(url);
    return this._extractArray(res);
  }

  async getStudentPayrollByProject(projectId) {
    return this.getStudentPayroll(projectId);
  }

  async processPayroll(data) {
    return await this._fetch('/finance/student-payments', { method: 'POST', body: JSON.stringify(data) });
  }

  async getFacultyCosts() {
    const res = await this._fetch('/finance/faculty-payments');
    return this._extractArray(res);
  }

  async getInvoices() {
    const res = await this._fetch('/finance/invoices');
    return this._extractArray(res);
  }

  async getTransactions(params = {}) {
    let query = '';
    if (typeof params === 'object' && params !== null) {
      const sp = new URLSearchParams();
      Object.entries(params).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') {
          sp.append(k, v);
        }
      });
      const qs = sp.toString();
      if (qs) query = `?${qs}`;
    }
    const res = await this._fetch(`/finance/transactions${query}`);
    return this._extractArray(res);
  }
  
  async addProjectFinance(data) {
    return this._fetch('/finance/projects', { method: 'POST', body: JSON.stringify(data) });
  }

  async updateAllocations(projectId, data) {
    return this._fetch(`/finance/projects/${projectId}/allocations`, { method: 'POST', body: JSON.stringify(data) });
  }
  
  async recordClientPayment(data) {
    return this._fetch('/finance/client-payments', { method: 'POST', body: JSON.stringify(data) });
  }
  
  async addFacultyCost(data) {
    return this._fetch('/finance/faculty-payments', { method: 'POST', body: JSON.stringify(data) });
  }

  async addResourceCost(data) {
    return this._fetch('/finance/hosting-charges', { method: 'POST', body: JSON.stringify(data) });
  }

  async addMaintenanceCost(data) {
    return this._fetch('/finance/maintenance-charges', { method: 'POST', body: JSON.stringify(data) });
  }

  async addMarketingExpense(data) {
    return this._fetch('/finance/marketing-expenses', { method: 'POST', body: JSON.stringify(data) });
  }

  async createInvoice(data) {
    return this._fetch('/finance/invoices', { method: 'POST', body: JSON.stringify(data) });
  }

  async getBillingLimits(projectId, options = {}) {
    const query = options?.by ? `?by=${encodeURIComponent(options.by)}` : '';
    return await this._fetch(`/finance/projects/${projectId}/billing-limits${query}`) || {
      total_development_amount: 0,
      remaining_dev_billable: 0,
      total_project_budget: 0,
      overhead_budget: 0,
      consumed_overhead: 0,
      remaining_overhead: 0,
      marketing_budget: 0,
      student_allocation: 0,
      consumed_student_payroll: 0,
      remaining_student_allocation: 0,
      faculty_allocation: 0,
      consumed_faculty_payroll: 0,
      remaining_faculty_allocation: 0,
      marketing_expenses: [],
      hosting_charges: [],
      maintenance_charges: []
    };
  }

  async getProjectStudents(projectId) {
    return await this._fetch(`/finance/projects/${projectId}`).then(data => {
      return (data?.assigned_resources || []).filter(r => r.type === 'Student');
    });
  }

  async getProjectFaculties(projectId) {
    return await this._fetch(`/finance/projects/${projectId}`).then(data => {
      return (data?.assigned_resources || []).filter(r => r.type === 'Faculty');
    });
  }
  
  async getProjectsList() {
    const res = await this._fetch('/finance/projects');
    return (res || []).map(p => ({id: p.id, name: p.title || p.name}));
  }

  async getStudentHourlyRate() {
    const res = await this._fetch('/finance/student-hourly-rate');
    return res ? (res.student_hourly_rate || 0) : 0;
  }

  async getStudentHourlyRateHistory() {
    return await this._fetch('/finance/student-hourly-rate/history') || [];
  }

  async updateStudentHourlyRate(data) {
    return this._fetch('/finance/student-hourly-rate', { method: 'POST', body: JSON.stringify(data) });
  }

  async renewSsl(hostingChargeId, data) {
    return this._fetch(`/finance/hosting-charges/${hostingChargeId}/renew`, { method: 'POST', body: JSON.stringify(data) });
  }

  // ── Design Payroll, Global Design Budget & Deliverable Rate Card ──
  async getDesignBudget() {
    return await this._fetch('/finance/design-budget') || {
      total_allocated: 0,
      total_paid: 0,
      remaining_budget: 0,
      history: []
    };
  }

  async addDesignBudget(data) {
    return this._fetch('/finance/design-budget', { method: 'POST', body: JSON.stringify(data) });
  }

  async getDesignRates() {
    return await this._fetch('/finance/design-rates') || { rates: [], history: [] };
  }

  async updateDesignRates(data) {
    return this._fetch('/finance/design-rates', { method: 'POST', body: JSON.stringify(data) });
  }

  async getDesignPayments() {
    return await this._fetch('/finance/design-payments') || {
      students: [],
      budget: { total_allocated: 0, total_paid: 0, remaining_budget: 0, history: [] },
      rates: [],
      eligible_designers: []
    };
  }

  async recordDesignPayment(data) {
    return this._fetch('/finance/design-payments', { method: 'POST', body: JSON.stringify(data) });
  }
}

export const financeService = new FinanceService();
