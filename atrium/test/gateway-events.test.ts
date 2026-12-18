import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import GatewayEventsPage from '../src/pages/gateway-events.vue'
import { chooseOption, clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, tableRows, type PackageCall, type PackageRoutes, useRouter } from '@refactor-circus/atrium/testing'
import { EVENT_ID, gatewayEvent, page, requests, screenPayload } from './data'

/*
 * `box-office.gateway-events`, the webhook inbox (AC 22):
 * `gateway-events.index` with status, category, gateway, event and
 * received time, filtered by status, category and gateway, paged; Replay
 * posts `gateway-events/{event}/replay` with an Idempotency-Key and shows
 * the status the event reached.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', { 'GET /gateway-events': page([gatewayEvent]), ...routes })
}

async function mountPage(route = '/box-office/gateway-events'): Promise<VueWrapper> {
  const wrapper = await mountIntegration(GatewayEventsPage, 'box-office', { route })
  await settle()

  return wrapper as unknown as VueWrapper
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.gateway-events', 'list', '/box-office/gateway-events') })
})

afterEach(async () => {
  resetPackageApis()
  await useRouter().replace({ query: {} })
})

describe('the webhook inbox', () => {
  it('lists each event with its status in words, category, gateway, event and received time', async () => {
    boxOffice()
    const wrapper = await mountPage()

    const cells = tableRows(wrapper, 'box-office-events-table')[0]!.findAll('td').map(cell => cell.text())
    expect(cells[0]).toContain('Failed')
    expect(cells[0]).toContain('handler_failed')
    expect(cells[1]).toBe('Payment')
    expect(cells[2]).toBe('adyen')
    expect(cells[3]).toContain('AUTHORISATION')
    expect(cells[4]).toContain('2026')

    await expectAccessible(wrapper)
  })

  it('filters by status, category and gateway', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    await chooseOption(wrapper, 'box-office-filter-status', 'failed')
    await chooseOption(wrapper, 'box-office-filter-category', 'refund')
    await findInput(wrapper, 'box-office-filter-gateway').setValue('adyen')
    await wrapper.find('[data-testid="box-office-filters"]').trigger('submit')
    await settle()

    expect(requests(calls, 'GET', '/gateway-events').at(-1)!.query).toEqual({ per_page: '25', status: 'failed', category: 'refund', gateway: 'adyen' })

    await expectAccessible(wrapper)
  })

  it('opens filtered from the query, as the webhook failures widget links to it', async () => {
    const calls = boxOffice()
    await mountPage('/box-office/gateway-events?status=failed&category=payment&gateway=adyen')

    expect(requests(calls, 'GET', '/gateway-events')[0]!.query).toEqual({ per_page: '25', status: 'failed', category: 'payment', gateway: 'adyen' })
  })

  it('pages through the events', async () => {
    const calls = boxOffice({ 'GET /gateway-events': page([gatewayEvent], 30) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-pagination"] button[aria-label="Page 2"]').trigger('click')
    await settle()

    expect(requests(calls, 'GET', '/gateway-events').at(-1)!.query).toEqual({ per_page: '25', page: '2' })

    await expectAccessible(wrapper)
  })

  it('says so when no event matches, and shows no-access on a 403', async () => {
    boxOffice({ 'GET /gateway-events': page([]) })
    expect((await mountPage()).find('[data-testid="box-office-no-events"]').exists()).toBe(true)

    resetPackageApis()
    boxOffice({ 'GET /gateway-events': reply(403) })
    expect((await mountPage()).text()).toContain('No access')
  })
})

describe('replay', () => {
  it('replays a failed event with an Idempotency-Key, and announces the status it reached', async () => {
    const calls = boxOffice({ 'POST /gateway-events/{event}/replay': { data: { ...gatewayEvent, status: 'processed', error_code: null } } })
    const wrapper = await mountPage()

    const button = wrapper.find('[data-testid="box-office-event-replay"]')
    expect(button.attributes('aria-label')).toBe(`Replay AUTHORISATION (${EVENT_ID})`)

    await button.trigger('click')
    await settle()

    const replay = requests(calls, 'POST', '/gateway-events/{event}/replay')
    expect(replay[0]!.path).toBe(`/gateway-events/${EVENT_ID}/replay`)
    expect(replay[0]!.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f-]{36}$/)
    expect(wrapper.find('[role="status"] [data-testid="box-office-notice"]').text()).toBe('AUTHORISATION replayed: Processed.')
    expect(requests(calls, 'GET', '/gateway-events')).toHaveLength(2)

    await expectAccessible(wrapper)
  })

  it('shows why a replay was refused in an alert', async () => {
    boxOffice({ 'POST /gateway-events/{event}/replay': reply(500, { type: 'urn:box-office:problem:server_error', title: 'Server error', status: 500, detail: 'The event could not be processed.' }) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-event-replay"]').trigger('click')
    await settle()

    expect(wrapper.find('[data-testid="box-office-alert-region"]').text()).toContain('The event could not be processed.')

    await expectAccessible(wrapper)
  })

  it('offers no replay for an event that processed', async () => {
    boxOffice({ 'GET /gateway-events': page([{ ...gatewayEvent, status: 'processed' }]) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-event-replay"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })
})
