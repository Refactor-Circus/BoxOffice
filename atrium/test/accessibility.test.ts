import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, type VueWrapper } from '@vue/test-utils'
import FollowUpsPage from '../src/pages/follow-ups.vue'
import GatewayEventsPage from '../src/pages/gateway-events.vue'
import MethodsPage from '../src/pages/methods.vue'
import RecoveriesPage from '../src/pages/recoveries.vue'
import PaymentPage from '../src/pages/payments/[payment].vue'
import PaymentsPage from '../src/pages/payments/index.vue'
import { clearAtriumData, mockAtriumApi, mockPackageApi, mountIntegration, reply, resetPackageApis, settle } from '@refactor-circus/atrium/testing'
import { PAYMENT_ID, approvalRequired, capturedPayment, followUp, gatewayEvent, method, page, payment, paymentEvent, recovery, screenPayload } from './data'

/*
 * WCAG 2.2 AA on every BoxOffice page and the approval dialog (AC 25): each
 * form control has a visible label (1.3.1, 3.3.2, 4.1.2); each icon-only
 * button or link has an accessible name (4.1.2); required fields are marked
 * and said to be (3.3.2); statuses are badge text, not colour alone
 * (1.4.1); and results and errors are announced through `role="status"` /
 * `role="alert"` regions (4.1.3).
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockResolvedValue({ data: screenPayload('box-office.payments', 'list', '/box-office/payments') })
  mockPackageApi('box-office', {
    'GET /payments': page([payment]),
    'GET /payments/{payment}': { data: { ...capturedPayment, status: 'requires_capture', amount_capturable: { value: 500, currency: 'USD' } } },
    'GET /payments/{payment}/events': page([paymentEvent]),
    'GET /methods': page([method]),
    'GET /gateway-events': page([gatewayEvent]),
    'GET /follow-ups': page([followUp]),
    'GET /recoveries': page([recovery]),
    'POST /payments/{payment}/captures': reply(403, approvalRequired())
  })
})

afterEach(() => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
})

/**
 * The name assistive technology reads for `element`, from the sources these
 * pages use. Ids are looked up from the element's root.
 */
function accessibleName(element: Element): string {
  const root = element.getRootNode() as ParentNode
  const byId = (id: string): Element | null => root.querySelector(`[id="${CSS.escape(id)}"]`)
  const labelledBy = element.getAttribute('aria-labelledby')

  if (labelledBy) {
    return labelledBy.split(' ').map(id => byId(id)?.textContent ?? '').join(' ').trim()
  }

  const label = element.getAttribute('aria-label')

  if (label) {
    return label.trim()
  }

  if (element.id) {
    const forLabel = [...root.querySelectorAll('label')].find(candidate => candidate.htmlFor === element.id)

    if (forLabel) {
      return (forLabel.textContent ?? '').trim()
    }
  }

  return (element.closest('label')?.textContent ?? '').trim()
}

// Reka UI's `data-hidden` inputs mirror a control's value for native form
// submission, out of the tab order; the visible control is checked instead.
const CONTROLS = 'input:not([type="hidden"]):not([data-hidden]), textarea, [role="combobox"], [role="checkbox"], [role="radio"]'

const pages: [string, unknown, string][] = [
  ['payments', PaymentsPage, '/box-office/payments'],
  ['payment', PaymentPage, `/box-office/payments/${PAYMENT_ID}`],
  ['methods', MethodsPage, '/box-office/methods'],
  ['webhook inbox', GatewayEventsPage, '/box-office/gateway-events'],
  ['follow-ups', FollowUpsPage, '/box-office/follow-ups'],
  ['recovery runs', RecoveriesPage, '/box-office/recoveries']
]

async function mountPage(component: unknown, path: string): Promise<VueWrapper> {
  mounted = await mountIntegration(component, 'box-office', { route: { path }, attachTo: document.body }) as unknown as VueWrapper
  await settle()

  return mounted
}

function unlabelled(root: Element): string[] {
  return [...root.querySelectorAll(CONTROLS)]
    .filter(control => accessibleName(control) === '')
    .map(control => control.outerHTML.slice(0, 160))
}

function unnamed(root: Element): string[] {
  return [...root.querySelectorAll('button, a')]
    .filter(control => !control.matches('[role="checkbox"], [role="radio"], [role="combobox"]'))
    .filter(control => (control.textContent ?? '').trim() === '' && accessibleName(control) === '')
    .map(control => control.outerHTML.slice(0, 160))
}

describe.each(pages)('the %s page', (_, component, path) => {
  it('labels every form control', async () => {
    const wrapper = await mountPage(component, path)

    expect(unlabelled(wrapper.element)).toEqual([])
  })

  it('names every icon-only button and link', async () => {
    const wrapper = await mountPage(component, path)

    expect(unnamed(wrapper.element)).toEqual([])
  })

  it('gives every status badge its meaning in text', async () => {
    const wrapper = await mountPage(component, path)
    const badges = wrapper.findAll('[data-testid="box-office-status"]')

    expect(badges.length).toBeGreaterThan(0)

    for (const badge of badges) {
      expect(badge.text()).not.toBe('')
      expect(badge.text()).not.toBe(badge.attributes('data-status'))
    }
  })
})

describe('required fields', () => {
  it('marks the capture and refund amounts required and says what the mark means', async () => {
    const wrapper = await mountPage(PaymentPage, `/box-office/payments/${PAYMENT_ID}`)
    const actions = wrapper.find('[data-testid="box-office-payment-actions"]')

    expect(actions.text()).toContain('Fields marked * are required.')

    for (const form of ['box-office-capture-form', 'box-office-refund-form']) {
      const label = actions.find(`[data-testid="${form}"] label`)

      expect(label.classes().some(name => name.startsWith("after:content-['*']")), form).toBe(true)
      expect(actions.find(`[data-testid="${form}"] input`).attributes('required'), form).toBeDefined()
    }

    const reason = actions.findAll('[data-testid="box-office-refund-form"] label').at(-1)!

    expect(reason.text()).toBe('Reason')
    expect(reason.classes().some(name => name.startsWith("after:content-['*']"))).toBe(false)
  })
})

describe('the approval dialog', () => {
  async function openDialog(): Promise<DOMWrapper<Element>> {
    const wrapper = await mountPage(PaymentPage, `/box-office/payments/${PAYMENT_ID}`)

    await wrapper.find('[data-testid="box-office-capture-form"]').trigger('submit')
    await settle()

    return new DOMWrapper(document.body).find('[role="dialog"]')
  }

  it('is a labelled dialog whose code field is labelled and marked required', async () => {
    const dialog = await openDialog()

    expect(dialog.exists()).toBe(true)
    expect(accessibleName(dialog.element)).toContain('Capture $125.00 of ORDER-1001')
    expect(unlabelled(dialog.element)).toEqual([])
    expect(unnamed(dialog.element)).toEqual([])
    expect(dialog.text()).toContain('Fields marked * are required.')
    expect(dialog.find('label').classes().some(name => name.startsWith("after:content-['*']"))).toBe(true)
    expect(dialog.find('[data-testid="box-office-approval-code"]').attributes('required')).toBeDefined()
  })

  it('announces a new code in a status region and a refused code in an alert region', async () => {
    const dialog = await openDialog()

    expect(dialog.find('[role="status"][data-testid="box-office-approval-status"]').exists()).toBe(true)
    expect(dialog.find('[role="alert"][data-testid="box-office-approval-alert-region"]').exists()).toBe(true)
  })
})

describe('announcements', () => {
  it('puts each write\'s outcome in a status region and its failure in an alert region', async () => {
    for (const [component, path] of [[PaymentPage, `/box-office/payments/${PAYMENT_ID}`], [MethodsPage, '/box-office/methods'], [GatewayEventsPage, '/box-office/gateway-events']] as const) {
      const wrapper = await mountPage(component, path)

      expect(wrapper.findAll('[role="status"][data-testid="box-office-status-region"]'), path).toHaveLength(1)
      expect(wrapper.findAll('[role="alert"][data-testid="box-office-alert-region"]'), path).toHaveLength(1)

      wrapper.unmount()
      mounted = null
    }
  })

  it('announces a failed list as an alert', async () => {
    resetPackageApis()
    mockPackageApi('box-office', { 'GET /payments': reply(500) })
    const wrapper = await mountPage(PaymentsPage, '/box-office/payments')

    expect(wrapper.find('[data-testid="box-office-load-error"]').attributes('role')).toBe('alert')
  })
})
