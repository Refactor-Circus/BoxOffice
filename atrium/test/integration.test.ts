import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import boxOffice, { screens } from '../src/atrium'
import BoxOfficeAwaitingCapture from '../src/components/BoxOfficeAwaitingCapture.vue'
import BoxOfficeFollowUpsAttention from '../src/components/BoxOfficeFollowUpsAttention.vue'
import BoxOfficeWebhookFailures from '../src/components/BoxOfficeWebhookFailures.vue'
import locale from '../src/locales/box-office.en.json'
import { expectIntegrationManifest, hasI18nKey, missingI18nKeys, useRouter, withSetup } from '@refactor-circus/atrium/testing'

// Read through a variable: Vite rewrites `new URL('…', import.meta.url)`
// into a served asset URL, which `fileURLToPath()` refuses.
const here = import.meta.url

/*
 * BoxOffice's integration manifest (`src/integration.json`) and the module
 * that renders it (AC 15, 16, 26): the manifest passes the checks Atrium
 * makes when it registers it; every screen and nav path it declares has its
 * page; `src/atrium.ts` maps each screen key to that page's route, registers
 * a component for every widget and nothing else, and opens with what it does
 * not port (B-8); and every `t()` key the module uses exists.
 */

interface Declarations {
  key: string
  version: number
  features: string[]
  navigation: { label: string, path: string, group: string }[]
  widgets: { key: string, component?: string }[]
  settings?: unknown
  search_sources?: unknown
  screens: { key: string, kind: string, path: string }[]
  hooks?: unknown
}

const manifest = expectIntegrationManifest('src/integration.json', 'box-office') as unknown as Declarations

const indexSource = readFileSync(fileURLToPath(new URL('../src/atrium.ts', here)), 'utf8')

describe('the box-office manifest', () => {
  it('declares six screens, a Payments nav group and three widgets', () => {
    expect(manifest.key).toBe('box-office')
    expect(manifest.version).toBe(1)
    expect(manifest.features).toEqual(['box-office.atrium'])
    expect(manifest.screens.map(screen => [screen.key, screen.kind, screen.path])).toEqual([
      ['box-office.payments', 'list', '/box-office/payments'],
      ['box-office.payment', 'detail', '/box-office/payments/:payment'],
      ['box-office.methods', 'list', '/box-office/methods'],
      ['box-office.gateway-events', 'list', '/box-office/gateway-events'],
      ['box-office.follow-ups', 'list', '/box-office/follow-ups'],
      ['box-office.recoveries', 'list', '/box-office/recoveries']
    ])
    expect(manifest.navigation.map(item => [item.group, item.label, item.path])).toEqual([
      ['Payments', 'Payments', '/box-office/payments'],
      ['Payments', 'Payment methods', '/box-office/methods'],
      ['Payments', 'Webhook inbox', '/box-office/gateway-events'],
      ['Payments', 'Follow-ups', '/box-office/follow-ups'],
      ['Payments', 'Recovery runs', '/box-office/recoveries']
    ])
    expect(manifest.widgets.map(widget => widget.component ?? widget.key)).toEqual([
      'box-office.awaiting-capture',
      'box-office.webhook-failures',
      'box-office.follow-ups-attention'
    ])
    expect(manifest.settings).toBeUndefined()
    expect(manifest.hooks).toBeUndefined()
    expect(manifest.search_sources).toBeUndefined()
  })

  it('has a screens entry in src/atrium.ts for every screen key, and nothing else', () => {
    expect(Object.keys(screens).sort()).toEqual(manifest.screens.map(screen => screen.key).sort())
  })

  it('has a page for every screen, at the path the manifest declares', async () => {
    const routes = (await withSetup(() => useRouter())).getRoutes()

    for (const screen of manifest.screens) {
      const route = routes.find(candidate => candidate.name === screens[screen.key])

      expect(route, screen.key).toBeDefined()
      expect(route!.path, screen.key).toBe(screen.path)
    }
  })

  it('resolves each nav path and a payment\'s path to its page', async () => {
    const router = await withSetup(() => useRouter())

    expect(manifest.navigation.map(item => router.resolve(item.path).name)).toEqual([
      screens['box-office.payments'],
      screens['box-office.methods'],
      screens['box-office.gateway-events'],
      screens['box-office.follow-ups'],
      screens['box-office.recoveries']
    ])
    expect(router.resolve('/box-office/payments/pay_01j').name).toBe('box-office-payments-payment')
  })
})

describe('the box-office registrations', () => {
  it('registers a component for each widget, and nothing else', () => {
    expect(Object.keys(boxOffice.widgets ?? {})).toEqual(manifest.widgets.map(widget => widget.component ?? widget.key))
    expect(boxOffice.widgets?.['box-office.awaiting-capture']).toBe(BoxOfficeAwaitingCapture)
    expect(boxOffice.widgets?.['box-office.webhook-failures']).toBe(BoxOfficeWebhookFailures)
    expect(boxOffice.widgets?.['box-office.follow-ups-attention']).toBe(BoxOfficeFollowUpsAttention)
    expect(Object.keys(boxOffice.searchSources ?? {})).toEqual([])
    expect(Object.keys(boxOffice.extensions ?? {})).toEqual([])
    expect(Object.keys(boxOffice.settingsPanels ?? {})).toEqual([])
    expect(Object.keys(boxOffice.liveResolvers ?? {})).toEqual([])
  })

  it('lists what it does not port at the top of src/atrium.ts (B-8)', () => {
    expect(indexSource.startsWith('// Not ported (B-8')).toBe(true)
    expect(indexSource).toContain('card entry')
    expect(indexSource).toContain('Running a recovery')
    expect(indexSource).toContain('disputes screen')
  })
})

describe('the box-office strings', () => {
  it('uses only t() keys its locale file holds', () => {
    expect(missingI18nKeys('box-office')).toEqual([])
  })

  it('words every status, category, reason and outcome the API documents', () => {
    const statuses: Record<string, string[]> = {
      payment: ['requires_payment_method', 'requires_action', 'processing', 'requires_capture', 'succeeded', 'canceled', 'failed', 'unknown'],
      capture: ['pending', 'succeeded', 'failed', 'unknown'],
      refund: ['pending', 'succeeded', 'failed', 'canceled', 'unknown'],
      dispute: ['needs_response', 'under_review', 'won', 'lost', 'accepted'],
      event: ['pending', 'processed', 'ignored', 'mismatch', 'unmatched', 'failed', 'unsupported', 'requires_reconciliation'],
      follow_up: ['pending', 'sending', 'delivered', 'unknown', 'failed'],
      recovery: ['previewed', 'refused', 'applied', 'not_applied'],
      method: ['active', 'disabled']
    }

    for (const [kind, values] of Object.entries(statuses)) {
      for (const value of values) {
        expect(hasI18nKey(locale, `box-office.status.${kind}.${value}`), `${kind}.${value}`).toBe(true)
      }
    }

    for (const key of [
      'box-office.category.payment', 'box-office.category.capture', 'box-office.category.cancel', 'box-office.category.refund',
      'box-office.category.dispute', 'box-office.category.token', 'box-office.category.other',
      'box-office.refund_reason.duplicate', 'box-office.refund_reason.fraudulent', 'box-office.refund_reason.requested_by_customer', 'box-office.refund_reason.other',
      'box-office.reconciliation.matched', 'box-office.reconciliation.pending', 'box-office.reconciliation.not_found',
      'box-office.reconciliation.mismatch', 'box-office.reconciliation.failed', 'box-office.reconciliation.unavailable'
    ]) {
      expect(hasI18nKey(locale, key), key).toBe(true)
    }
  })
})
