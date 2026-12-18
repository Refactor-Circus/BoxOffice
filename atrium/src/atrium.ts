// Not ported (B-8, decided during build, pending owner review):
// - Taking a payment or saving a payment method in the admin: card entry
//   belongs to the gateway's drop-in on the host's checkout (SAQ A), so no
//   screen calls `payments.store`, `payments.sessions.store` or
//   `methods.store`; the API and the generated client carry them.
// - Running a recovery: recovery stays an operator tool on the CLI (v0.1
//   Q-4); the module only lists the runs (`recoveries.index`).
// - A standalone disputes screen: disputes show on their payment's page;
//   `disputes.index` is in the API and the client.

import BoxOfficeAwaitingCapture from './components/BoxOfficeAwaitingCapture.vue'
import BoxOfficeFollowUpsAttention from './components/BoxOfficeFollowUpsAttention.vue'
import BoxOfficeWebhookFailures from './components/BoxOfficeWebhookFailures.vue'
import './atrium.css'
import { defineAtriumModule, mergeAtriumMessages } from '@refactor-circus/atrium'
import box_office_en from './locales/box-office.en.json'
import { routes } from './routes'

/**
 * BoxOffice (refactor-circus/box-office): payments. Its pages call
 * BoxOffice's API through `useAtriumIntegration('box-office')`, its writes
 * go through Guardian's approval flow, and each of its three widgets reads
 * one list with `per_page=5`. It declares no search source, settings panel,
 * extension or live nav resolver (B-7).
 */
export const screens: Record<string, string> = {
  'box-office.payments': 'box-office-payments',
  'box-office.payment': 'box-office-payments-payment',
  'box-office.methods': 'box-office-methods',
  'box-office.gateway-events': 'box-office-gateway-events',
  'box-office.follow-ups': 'box-office-follow-ups',
  'box-office.recoveries': 'box-office-recoveries'
}

/**
 * BoxOffice's Atrium module: everything above, registered while the
 * box-office integration is active.
 */
export default defineAtriumModule({
  key: 'box-office',
  routes,
  screens,
  widgets: {
    'box-office.awaiting-capture': BoxOfficeAwaitingCapture,
    'box-office.webhook-failures': BoxOfficeWebhookFailures,
    'box-office.follow-ups-attention': BoxOfficeFollowUpsAttention
  },
  messages: { en: mergeAtriumMessages(box_office_en) }
})
