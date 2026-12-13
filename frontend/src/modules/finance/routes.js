import { FinanceLayout } from './layouts/FinanceLayout.js';

const routes = [
  {
    path: '/finance',
    component: FinanceLayout,
    children: [
      {
        path: '',
        name: 'finance-dashboard',
        component: () => import('./views/FinanceDashboard.js')
      },
      {
        path: 'projects',
        name: 'finance-projects-overview',
        component: () => import('./views/ProjectFinance.js')
      },
      {
        path: 'projects/:id',
        name: 'finance-project',
        component: () => import('./views/ProjectFinance.js')
      },
      {
        path: 'cost-distribution',
        name: 'finance-cost-distribution',
        component: () => import('./views/CostDistribution.js').then(m => m.CostDistribution)
      },
      {
        path: 'student-payroll',
        name: 'finance-student-payroll',
        component: () => import('./views/StudentPayroll.js')
      },
      {
        path: 'design-payroll',
        name: 'finance-design-payroll',
        title: 'DESIGN PAYROLL',
        component: () => import('./views/DesignPayroll.js')
      },
      {
        path: 'faculty-costs',
        name: 'finance-faculty-costs',
        component: () => import('./views/FacultyCosts.js')
      },
      {
        path: 'transactions',
        name: 'finance-transactions',
        component: () => import('./views/Transactions.js')
      },
      {
        path: 'invoices',
        name: 'finance-invoices',
        component: () => import('./views/InvoicesBills.js')
      },
      {
        path: 'operational-costs',
        name: 'finance-operational-costs',
        component: () => import('./views/OperationalCosts.js')
      },
      {
        path: 'reports',
        name: 'finance-reports',
        component: () => import('./views/FinancialReports.js')
      },
      {
        path: 'notifications',
        name: 'finance-notifications',
        title: 'FINANCE NOTIFICATIONS',
        component: () => import('./views/FinanceNotifications.js')
      },
      {
        path: 'profile',
        name: 'finance-profile',
        title: 'USER PROFILE & SECURITY',
        component: () => import('@/modules/auth/views/UserProfile.js')
      }
    ]
  }
];

export default routes;
