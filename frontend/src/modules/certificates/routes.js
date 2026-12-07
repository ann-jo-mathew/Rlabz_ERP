import { DashboardLayout } from '@/core/layouts/DashboardLayout.js';

const routes = [
  {
    path: '/certificates',
    component: DashboardLayout,
    children: [
      {
        path: '',
        name: 'certificates-home',
        title: 'CERTIFICATES',
        component: () => import('./views/CertificatesHome.js')
      }
    ]
  }
];

export default routes;