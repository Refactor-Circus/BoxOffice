<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeFollowUps from './BoxOfficeFollowUps.vue'
import BoxOfficePaymentActions from './BoxOfficePaymentActions.vue'
import BoxOfficePaymentTimeline from './BoxOfficePaymentTimeline.vue'
import BoxOfficeRecoveries from './BoxOfficeRecoveries.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import {
  boxOfficeData,
  boxOfficeDate,
  boxOfficeMoney,
  useBoxOffice,
  type BoxOfficeCapture,
  type BoxOfficeDispute,
  type BoxOfficeLine,
  type BoxOfficePayment,
  type BoxOfficeRefund
} from './boxOffice'

/**
 * The body of `box-office.payment` (AC 18, 19): one payment
 * (`payments.show`) with its status in words, its amounts (captured,
 * refunded, disputed, capturable), the method it used (brand, last four),
 * its lines, captures, refunds and disputes, its writes, its timeline, and
 * its follow-ups and recovery runs (each hidden when the user may not see
 * them). A write reloads the payment and its timeline.
 */
const props = defineProps<{ paymentId: string }>()

const { t, locale } = useI18n()
const client = useBoxOffice()

const payment = shallowRef<BoxOfficePayment | null>(null)
const loaded = ref(false)
const failed = ref(false)
const forbidden = ref(false)
const missing = ref(false)
const timeline = ref<{ reload: () => Promise<void> } | null>(null)

async function load(): Promise<void> {
  if (!client) {
    loaded.value = true
    return
  }

  try {
    payment.value = boxOfficeData<{ data: BoxOfficePayment }>(await client.GET('/payments/{payment}', { params: { path: { payment: props.paymentId } } })).data
    failed.value = false
    forbidden.value = false
    missing.value = false
  } catch (error) {
    const status = atriumStatus(error)

    forbidden.value = status === 403
    missing.value = status === 404
    failed.value = status !== 403 && status !== 404
  } finally {
    loaded.value = true
  }
}

async function changed(): Promise<void> {
  await Promise.all([load(), timeline.value?.reload()])
}

const method = computed(() => {
  const used = payment.value?.method as { brand?: string | null, last_four?: string | null, type?: string | null } | null | undefined

  if (!used) {
    return t('box-office.payment.no_method')
  }

  return [used.brand ?? used.type, used.last_four ? `•••• ${used.last_four}` : null].filter(Boolean).join(' ')
})

const amounts = computed(() => payment.value === null ? [] : [
  { key: 'amount', label: t('box-office.payment.amount'), value: payment.value.amount },
  { key: 'captured', label: t('box-office.payment.captured'), value: payment.value.amount_captured },
  { key: 'refunded', label: t('box-office.payment.refunded'), value: payment.value.amount_refunded },
  { key: 'disputed', label: t('box-office.payment.disputed'), value: payment.value.amount_disputed },
  { key: 'capturable', label: t('box-office.payment.capturable'), value: payment.value.amount_capturable }
])

const lineColumns = computed<TableColumn<BoxOfficeLine>[]>(() => [
  { id: 'description', header: t('box-office.payment.line') },
  { id: 'quantity', header: t('box-office.payment.quantity') },
  { id: 'amount', header: t('box-office.payment.amount') }
])

const captureColumns = computed<TableColumn<BoxOfficeCapture>[]>(() => [
  { id: 'amount', header: t('box-office.payment.amount') },
  { id: 'status', header: t('box-office.payment.status') },
  { id: 'final', header: t('box-office.payment.final') },
  { id: 'created_at', header: t('box-office.payment.created') }
])

const refundColumns = computed<TableColumn<BoxOfficeRefund>[]>(() => [
  { id: 'amount', header: t('box-office.payment.amount') },
  { id: 'reason', header: t('box-office.payment.reason') },
  { id: 'status', header: t('box-office.payment.status') },
  { id: 'created_at', header: t('box-office.payment.created') }
])

const disputeColumns = computed<TableColumn<BoxOfficeDispute>[]>(() => [
  { id: 'amount', header: t('box-office.payment.amount') },
  { id: 'reason', header: t('box-office.payment.reason') },
  { id: 'status', header: t('box-office.payment.status') },
  { id: 'evidence_due_by', header: t('box-office.payment.evidence_due') }
])

void load()
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="box-office-payment">
    <AtriumNoAccess v-if="forbidden" />
    <USkeleton v-else-if="!loaded" class="h-48" />
    <AtriumState v-else-if="missing" kind="empty" :title="t('box-office.payment.not_found')" data-testid="box-office-not-found" />
    <AtriumState v-else-if="failed" kind="error" :title="t('box-office.payment.load_failed')" data-testid="box-office-load-error">
      <UButton size="sm" variant="outline" icon="i-lucide-refresh-cw" :label="t('box-office.retry')" data-testid="box-office-retry" @click="load()" />
    </AtriumState>

    <template v-else-if="payment">
      <UCard data-testid="box-office-payment-summary">
        <template #header>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-medium" data-testid="box-office-payment-title">{{ payment.merchant_reference || payment.id }}</h2>
            <BoxOfficeStatusBadge kind="payment" :status="payment.status" />
          </div>
        </template>

        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
          <template v-for="amount in amounts" :key="amount.key">
            <dt class="text-muted">{{ amount.label }}</dt>
            <dd :data-testid="`box-office-amount-${amount.key}`">{{ boxOfficeMoney(amount.value, locale) }}</dd>
          </template>
          <dt class="text-muted">{{ t('box-office.payment.method') }}</dt>
          <dd data-testid="box-office-payment-method">{{ method }}</dd>
          <dt class="text-muted">{{ t('box-office.payment.payable_type') }}</dt>
          <dd>{{ payment.payable_type }}</dd>
          <dt class="text-muted">{{ t('box-office.payment.gateway') }}</dt>
          <dd>{{ payment.gateway }}<template v-if="payment.reference"> · {{ payment.reference }}</template></dd>
          <dt class="text-muted">{{ t('box-office.payment.id') }}</dt>
          <dd>{{ payment.id }}</dd>
          <dt class="text-muted">{{ t('box-office.payment.created') }}</dt>
          <dd>{{ boxOfficeDate(payment.created_at, locale) }}</dd>
        </dl>
      </UCard>

      <BoxOfficePaymentActions :payment="payment" @changed="changed" />

      <UCard data-testid="box-office-payment-lines">
        <template #header>
          <h2 class="font-medium">{{ t('box-office.payment.lines') }}</h2>
        </template>
        <UTable :data="payment.lines ?? []" :columns="lineColumns" :caption="t('box-office.payment.lines')" data-testid="box-office-lines-table">
          <template #empty>
            <UEmpty icon="i-lucide-list" :title="t('box-office.payment.no_lines')" size="xs" variant="naked" />
          </template>
          <template #description-cell="{ row }">{{ row.original.description ?? row.original.key }}</template>
          <template #quantity-cell="{ row }">{{ row.original.quantity }}</template>
          <template #amount-cell="{ row }">{{ boxOfficeMoney(row.original.amount, locale) }}</template>
        </UTable>
      </UCard>

      <UCard data-testid="box-office-payment-captures">
        <template #header>
          <h2 class="font-medium">{{ t('box-office.payment.captures') }}</h2>
        </template>
        <UTable :data="payment.captures ?? []" :columns="captureColumns" :caption="t('box-office.payment.captures')" data-testid="box-office-captures-table">
          <template #empty>
            <UEmpty icon="i-lucide-hand-coins" :title="t('box-office.payment.no_captures')" size="xs" variant="naked" />
          </template>
          <template #amount-cell="{ row }">{{ boxOfficeMoney(row.original.amount, locale) }}</template>
          <template #status-cell="{ row }"><BoxOfficeStatusBadge kind="capture" :status="row.original.status" /></template>
          <template #final-cell="{ row }">{{ row.original.final ? t('box-office.yes') : t('box-office.no') }}</template>
          <template #created_at-cell="{ row }">{{ boxOfficeDate(row.original.created_at, locale) }}</template>
        </UTable>
      </UCard>

      <UCard data-testid="box-office-payment-refunds">
        <template #header>
          <h2 class="font-medium">{{ t('box-office.payment.refunds') }}</h2>
        </template>
        <UTable :data="payment.refunds ?? []" :columns="refundColumns" :caption="t('box-office.payment.refunds')" data-testid="box-office-refunds-table">
          <template #empty>
            <UEmpty icon="i-lucide-undo-2" :title="t('box-office.payment.no_refunds')" size="xs" variant="naked" />
          </template>
          <template #amount-cell="{ row }">{{ boxOfficeMoney(row.original.amount, locale) }}</template>
          <template #reason-cell="{ row }">{{ row.original.reason ? t(`box-office.refund_reason.${row.original.reason}`, row.original.reason) : '' }}</template>
          <template #status-cell="{ row }"><BoxOfficeStatusBadge kind="refund" :status="row.original.status" /></template>
          <template #created_at-cell="{ row }">{{ boxOfficeDate(row.original.created_at, locale) }}</template>
        </UTable>
      </UCard>

      <UCard data-testid="box-office-payment-disputes">
        <template #header>
          <h2 class="font-medium">{{ t('box-office.payment.disputes') }}</h2>
        </template>
        <UTable :data="payment.disputes ?? []" :columns="disputeColumns" :caption="t('box-office.payment.disputes')" data-testid="box-office-disputes-table">
          <template #empty>
            <UEmpty icon="i-lucide-shield-alert" :title="t('box-office.payment.no_disputes')" size="xs" variant="naked" />
          </template>
          <template #amount-cell="{ row }">{{ boxOfficeMoney(row.original.amount, locale) }}</template>
          <template #reason-cell="{ row }">{{ row.original.reason ?? '' }}</template>
          <template #status-cell="{ row }"><BoxOfficeStatusBadge kind="dispute" :status="row.original.status" /></template>
          <template #evidence_due_by-cell="{ row }">{{ boxOfficeDate(row.original.evidence_due_by, locale) }}</template>
        </UTable>
      </UCard>

      <BoxOfficePaymentTimeline ref="timeline" :payment-id="paymentId" />

      <BoxOfficeFollowUps :payment="paymentId" />
      <BoxOfficeRecoveries :payment="paymentId" />
    </template>
  </div>
</template>
