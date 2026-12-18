import { defineComponent, h } from 'vue'
import { afterEach, describe, expect, it } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import BoxOfficeAwaitingCapture from '../src/components/BoxOfficeAwaitingCapture.vue'
import BoxOfficeFollowUpsAttention from '../src/components/BoxOfficeFollowUpsAttention.vue'
import BoxOfficeWebhookFailures from '../src/components/BoxOfficeWebhookFailures.vue'
import { useAtrium } from '@refactor-circus/atrium'
import { expectAccessible, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, type PackageCall, type PackageRoutes, withSetup } from '@refactor-circus/atrium/testing'
import { PAYMENT_ID, followUp, gatewayEvent, page, payment, requests } from './data'

/*
 * BoxOffice's widgets (AC 24, B-5): each reads one list with `per_page=5`
 * and shows `meta.total` and up to five links. *Awaiting capture* reads
 * `payments?status=requires_capture`, *Webhook failures*
 * `gateway-events?status=failed`, *Follow-ups needing attention*
 * `follow-ups?needs_attention=1`. A 403 renders the no-access card; any
 * other failure the error card.
 */

const six = <T extends { id?: string, payment?: string }>(row: T) => Array.from({ length: 6 }, (_, index) => ({ ...row, ...(row.id ? { id: `${row.id}${index}` } : {}) }))

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', {
    'GET /payments': page([payment], 12, 5),
    'GET /gateway-events': page([gatewayEvent], 3, 5),
    'GET /follow-ups': page([followUp], 1, 5),
    ...routes
  })
}

const Dashboard = defineComponent({
  setup() {
    return () => h('div', [
      h(BoxOfficeAwaitingCapture, { data: {}, settings: {} }),
      h(BoxOfficeWebhookFailures, { data: {}, settings: {} }),
      h(BoxOfficeFollowUpsAttention, { data: {}, settings: {} })
    ])
  }
})

let mounted: VueWrapper | null = null

async function mountDashboard(): Promise<VueWrapper> {
  const wrapper = await mountIntegration(Dashboard, 'box-office')
  await settle()

  mounted = wrapper as unknown as VueWrapper

  return mounted
}

afterEach(() => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
})

describe('registration', () => {
  it('registers the three widgets under their keys', async () => {
    const atrium = await withSetup(() => useAtrium())

    expect(atrium.widgets.get('box-office.awaiting-capture')).toBe(BoxOfficeAwaitingCapture)
    expect(atrium.widgets.get('box-office.webhook-failures')).toBe(BoxOfficeWebhookFailures)
    expect(atrium.widgets.get('box-office.follow-ups-attention')).toBe(BoxOfficeFollowUpsAttention)
  })
})

describe('box-office.awaiting-capture', () => {
  it('reads payments awaiting capture, five at most, and shows the total and a link to each', async () => {
    const calls = boxOffice()
    const wrapper = await mountDashboard()

    expect(requests(calls, 'GET', '/payments')[0]!.query).toEqual({ status: 'requires_capture', per_page: '5' })

    const widget = wrapper.find('[data-testid="box-office-awaiting-capture"]')
    expect(widget.find('[data-testid="box-office-widget-total"]').text()).toContain('12')

    const items = widget.findAll('[data-testid="box-office-widget-item"]')
    expect(items).toHaveLength(1)
    expect(items[0]!.text()).toContain('ORDER-1001')
    expect(items[0]!.text()).toContain('$125.00')
    expect(items[0]!.find('a').attributes('href')).toBe(`/box-office/payments/${PAYMENT_ID}`)

    await expectAccessible(wrapper)
  })

  it('shows no more than five links', async () => {
    boxOffice({ 'GET /payments': page(six(payment), 6, 5) })
    const wrapper = await mountDashboard()

    expect(wrapper.find('[data-testid="box-office-awaiting-capture"]').findAll('[data-testid="box-office-widget-item"]')).toHaveLength(5)

    await expectAccessible(wrapper)
  })

  it('says so when none await capture', async () => {
    boxOffice({ 'GET /payments': page([], 0, 5) })
    const wrapper = await mountDashboard()

    expect(wrapper.find('[data-testid="box-office-awaiting-capture"] [data-testid="box-office-widget-empty"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })
})

describe('box-office.webhook-failures', () => {
  it('reads failed gateway events and links each to the inbox filtered to its failures', async () => {
    const calls = boxOffice()
    const wrapper = await mountDashboard()

    expect(requests(calls, 'GET', '/gateway-events')[0]!.query).toEqual({ status: 'failed', per_page: '5' })

    const widget = wrapper.find('[data-testid="box-office-webhook-failures"]')
    expect(widget.find('[data-testid="box-office-widget-total"]').text()).toContain('3')

    const item = widget.find('[data-testid="box-office-widget-item"]')
    expect(item.text()).toContain('AUTHORISATION · adyen')
    expect(item.find('a').attributes('href')).toBe('/box-office/gateway-events?status=failed&category=payment&gateway=adyen')

    await expectAccessible(wrapper)
  })
})

describe('box-office.follow-ups-attention', () => {
  it('reads the follow-ups needing attention (needs_attention=1) and links each to its payment', async () => {
    const calls = boxOffice()
    const wrapper = await mountDashboard()

    expect(requests(calls, 'GET', '/follow-ups')[0]!.query).toEqual({ needs_attention: '1', per_page: '5' })

    const widget = wrapper.find('[data-testid="box-office-follow-ups-attention"]')
    expect(widget.find('[data-testid="box-office-widget-total"]').text()).toContain('1')

    const item = widget.find('[data-testid="box-office-widget-item"]')
    expect(item.text()).toContain(`erp-invoice · ${PAYMENT_ID}`)
    expect(item.text()).toContain('Outcome unknown')
    expect(item.find('a').attributes('href')).toBe(`/box-office/payments/${PAYMENT_ID}`)

    await expectAccessible(wrapper)
  })
})

describe('failures', () => {
  it('shows the no-access card on each widget when its list answers 403', async () => {
    boxOffice({ 'GET /payments': reply(403), 'GET /gateway-events': reply(403), 'GET /follow-ups': reply(403) })
    const wrapper = await mountDashboard()

    expect(wrapper.findAll('[data-testid="box-office-widget-total"]')).toHaveLength(0)
    expect(wrapper.text()).not.toContain('failed to load')
    expect(wrapper.text().match(/No access/g)).toHaveLength(3)

    await expectAccessible(wrapper)
  })

  it('shows the error card on each widget when its list fails', async () => {
    boxOffice({ 'GET /payments': reply(500), 'GET /gateway-events': reply(500), 'GET /follow-ups': reply(500) })
    const wrapper = await mountDashboard()

    expect(wrapper.findAll('[data-testid="box-office-widget-item"]')).toHaveLength(0)
    expect(wrapper.text().match(/failed to load/g)).toHaveLength(3)

    await expectAccessible(wrapper)
  })
})
