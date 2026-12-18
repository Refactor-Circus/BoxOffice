import type { RouteRecordRaw } from 'vue-router'

/**
 * BoxOffice's pages, added to Atrium's router before its first navigation.
 * Names follow Nuxt's file-based ones (`pages/{pkg}/payments/[payment].vue`
 * -> `{pkg}-payments-payment`), which the screen declarations name.
 */
export const routes: RouteRecordRaw[] = [
  { path: '/box-office/payments/:payment', name: 'box-office-payments-payment', component: () => import('./pages/payments/[payment].vue') },
  { path: '/box-office/payments', name: 'box-office-payments', component: () => import('./pages/payments/index.vue') },
  { path: '/box-office/methods', name: 'box-office-methods', component: () => import('./pages/methods.vue') },
  { path: '/box-office/gateway-events', name: 'box-office-gateway-events', component: () => import('./pages/gateway-events.vue') },
  { path: '/box-office/follow-ups', name: 'box-office-follow-ups', component: () => import('./pages/follow-ups.vue') },
  { path: '/box-office/recoveries', name: 'box-office-recoveries', component: () => import('./pages/recoveries.vue') }
]
