import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import MethodsPage from '../src/pages/methods.vue'
import { clearAtriumData, expectAccessible, findInput, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle, tableRows, type PackageCall, type PackageRoutes, useRouter } from '@refactor-circus/atrium/testing'
import { APPROVAL_ID, METHOD_ID, approvalRequired, method, page, requests, screenPayload } from './data'

/*
 * `box-office.methods` (AC 21): the caller's methods from `methods.index`
 * (brand, last four, expiry, type, status); a labelled payer type and id
 * form lists another payer's (403 shows no-access); Remove, after a
 * confirmation, sends `methods.destroy` with an Idempotency-Key through the
 * approval flow.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

function boxOffice(routes: PackageRoutes<'box-office'> = {}): PackageCall[] {
  return mockPackageApi('box-office', { 'GET /methods': page([method]), ...routes })
}

async function mountPage(): Promise<VueWrapper> {
  mounted = await mountIntegration(MethodsPage, 'box-office', { route: { path: '/box-office/methods' }, attachTo: document.body }) as unknown as VueWrapper
  await settle()

  return mounted
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.methods', 'list', '/box-office/methods') })
  vi.spyOn(window, 'confirm').mockReturnValue(true)
})

afterEach(async () => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
  vi.restoreAllMocks()
  await useRouter().replace({ query: {} })
})

describe('the payment methods', () => {
  it('lists the caller\'s methods with brand, last four, expiry, type and status', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(requests(calls, 'GET', '/methods')[0]!.query).toEqual({ per_page: '25' })
    expect(wrapper.find('[data-testid="box-office-methods-showing"]').text()).toBe('Showing your saved payment methods.')

    const cells = tableRows(wrapper, 'box-office-methods-table')[0]!.findAll('td').map(cell => cell.text())
    expect(cells.slice(0, 5)).toEqual(['visa', '4242', '03/2030', 'card', 'Active'])

    await expectAccessible(wrapper)
  })

  it('marks a disabled method in words', async () => {
    boxOffice({ 'GET /methods': page([{ ...method, disabled: true }]) })
    const wrapper = await mountPage()

    expect(tableRows(wrapper, 'box-office-methods-table')[0]!.find('[data-testid="box-office-status"]').text()).toBe('Disabled')

    await expectAccessible(wrapper)
  })

  it('lists another payer\'s methods from the payer form', async () => {
    const calls = boxOffice()
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-payer-form"]').text()).toContain('Payer type')
    expect(wrapper.find('[data-testid="box-office-payer-form"]').text()).toContain('Payer id')

    await findInput(wrapper, 'box-office-payer-type').setValue('user')
    await findInput(wrapper, 'box-office-payer-id').setValue('42')
    await wrapper.find('[data-testid="box-office-payer-form"]').trigger('submit')
    await settle()

    expect(requests(calls, 'GET', '/methods').at(-1)!.query).toEqual({ per_page: '25', payer_type: 'user', payer_id: '42' })
    expect(wrapper.find('[data-testid="box-office-methods-showing"]').text()).toBe('Showing the payment methods of user 42.')

    await expectAccessible(wrapper)
  })

  it('shows the no-access notice when another payer\'s methods are refused', async () => {
    boxOffice({ 'GET /methods': call => call.query.payer_id ? reply(403) : page([method]) })
    const wrapper = await mountPage()

    await findInput(wrapper, 'box-office-payer-type').setValue('user')
    await findInput(wrapper, 'box-office-payer-id').setValue('42')
    await wrapper.find('[data-testid="box-office-payer-form"]').trigger('submit')
    await settle()

    expect(wrapper.text()).toContain('No access')
    expect(wrapper.find('[data-testid="box-office-methods-table"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('says so when there are none', async () => {
    boxOffice({ 'GET /methods': page([]) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-no-methods"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })

  it('shows an error with retry when the list fails', async () => {
    boxOffice({ 'GET /methods': reply(500) })
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-retry"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })
})

describe('removing a method', () => {
  it('removes it after a confirmation, with an Idempotency-Key, and reloads', async () => {
    const calls = boxOffice({ 'DELETE /methods/{method}': reply(204) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-method-remove"]').trigger('click')
    await settle()

    expect(window.confirm).toHaveBeenCalled()

    const removal = requests(calls, 'DELETE', '/methods/{method}')
    expect(removal[0]!.path).toBe(`/methods/${METHOD_ID}`)
    expect(removal[0]!.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f-]{36}$/)
    expect(requests(calls, 'GET', '/methods')).toHaveLength(2)
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('visa •••• 4242 removed.')

    await expectAccessible(wrapper)
  })

  it('names the method on its Remove button', async () => {
    boxOffice()
    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="box-office-method-remove"]').attributes('aria-label')).toBe('Remove visa •••• 4242')

    await expectAccessible(wrapper)
  })

  it('removes nothing when the confirmation is refused', async () => {
    vi.mocked(window.confirm).mockReturnValue(false)
    const calls = boxOffice()
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-method-remove"]').trigger('click')
    await settle()

    expect(requests(calls, 'DELETE', '/methods/{method}')).toHaveLength(0)

    await expectAccessible(wrapper)
  })

  it('goes through the approval: the same key with approval_id and approval_code', async () => {
    let sent = 0
    const calls = boxOffice({ 'DELETE /methods/{method}': () => sent++ === 0 ? reply(403, approvalRequired('box-office.method.delete')) : reply(204) })
    const wrapper = await mountPage()

    await wrapper.find('[data-testid="box-office-method-remove"]').trigger('click')
    await settle()

    const body = new DOMWrapper(document.body)
    expect(body.find('[data-testid="box-office-approval"]').exists()).toBe(true)

    await findInput(body, 'box-office-approval-code').setValue('654321')
    await body.find('[data-testid="box-office-approval-form"]').trigger('submit')
    await settle()

    const removal = requests(calls, 'DELETE', '/methods/{method}')
    expect(removal).toHaveLength(2)
    expect(removal[0]!.body).toBeUndefined()
    expect(removal[1]!.body).toEqual({ approval_id: APPROVAL_ID, approval_code: '654321' })
    expect(removal[1]!.headers.get('Idempotency-Key')).toBe(removal[0]!.headers.get('Idempotency-Key'))
    expect(wrapper.find('[data-testid="box-office-notice"]').text()).toBe('visa •••• 4242 removed.')

    await expectAccessible(wrapper)
  })
})
