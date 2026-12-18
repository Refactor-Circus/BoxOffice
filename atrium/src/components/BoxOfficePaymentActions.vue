<script setup lang="ts">
import BoxOfficeApprovalDialog from './BoxOfficeApprovalDialog.vue'
import BoxOfficeNotices from './BoxOfficeNotices.vue'
import {
  BOX_OFFICE_REFUND_REASONS,
  boxOfficeDecimal,
  boxOfficeMinorUnits,
  boxOfficeMoney,
  boxOfficeRefundable,
  boxOfficeVoidable,
  useBoxOffice,
  type BoxOfficePayment,
  type BoxOfficeRefundReason
} from './boxOffice'
import { useBoxOfficeWrite } from './useBoxOfficeWrite'

/**
 * A payment's writes (AC 19): capture (an amount, by default all that is
 * capturable) while it `requires_capture`; void (a reason, after a
 * confirmation) while it can still be voided; refund (an amount, by default
 * all that is left, and a reason) while something is captured and not yet
 * refunded. Each posts with an `Idempotency-Key` through Guardian's approval
 * flow (AC 20), shows a 422 beside its fields, and emits `changed` on
 * success so the page reloads.
 */
const props = defineProps<{ payment: BoxOfficePayment }>()
const emit = defineEmits<{ changed: [] }>()

const { t, locale } = useI18n()
const client = useBoxOffice()

const capture = useBoxOfficeWrite()
const voiding = useBoxOfficeWrite()
const refund = useBoxOfficeWrite()
const notice = ref<string | null>(null)

const capturable = computed(() => props.payment.status === 'requires_capture' && props.payment.amount_capturable.value > 0)
const voidable = computed(() => boxOfficeVoidable(props.payment))
const refundable = computed(() => boxOfficeRefundable(props.payment))
const canRefund = computed(() => refundable.value.value > 0)

const captureForm = reactive({ amount: '' })
const voidForm = reactive({ reason: '' })
const refundForm = reactive({ amount: '', reason: '' })
const local = reactive<{ capture: string | null, refund: string | null }>({ capture: null, refund: null })

const reasonItems = computed(() => BOX_OFFICE_REFUND_REASONS.map(reason => ({ value: reason, label: t(`box-office.refund_reason.${reason}`) })))

watch(() => [props.payment.id, props.payment.amount_capturable.value, refundable.value.value], () => {
  captureForm.amount = boxOfficeDecimal(props.payment.amount_capturable)
  refundForm.amount = boxOfficeDecimal(refundable.value)
}, { immediate: true })

async function captureFunds(): Promise<void> {
  notice.value = null
  local.capture = null

  const currency = props.payment.amount_capturable.currency
  const value = boxOfficeMinorUnits(captureForm.amount, currency)

  if (value === null) {
    local.capture = t('box-office.actions.invalid_amount')
    return
  }

  if (!client) {
    return
  }

  const body = { amount: { value, currency } }

  if (await capture.run((answer, key) => client.POST('/payments/{payment}/captures', {
    params: { path: { payment: props.payment.id }, header: { 'Idempotency-Key': key } },
    body: { ...body, ...answer }
  }))) {
    notice.value = t('box-office.actions.captured', { amount: boxOfficeMoney(body.amount, locale.value) })
    emit('changed')
  }
}

async function voidPayment(): Promise<void> {
  notice.value = null

  if (!client || !window.confirm(t('box-office.actions.void_confirm', { payment: props.payment.merchant_reference || props.payment.id }))) {
    return
  }

  const reason = voidForm.reason.trim()
  const body = { reason: reason === '' ? null : reason }

  if (await voiding.run((answer, key) => client.POST('/payments/{payment}/cancel', {
    params: { path: { payment: props.payment.id }, header: { 'Idempotency-Key': key } },
    body: { ...body, ...answer }
  }))) {
    voidForm.reason = ''
    notice.value = t('box-office.actions.voided')
    emit('changed')
  }
}

async function refundFunds(): Promise<void> {
  notice.value = null
  local.refund = null

  const currency = refundable.value.currency
  const value = boxOfficeMinorUnits(refundForm.amount, currency)

  if (value === null) {
    local.refund = t('box-office.actions.invalid_amount')
    return
  }

  if (!client) {
    return
  }

  const body = {
    amount: { value, currency },
    reason: refundForm.reason === '' ? null : refundForm.reason as BoxOfficeRefundReason
  }

  if (await refund.run((answer, key) => client.POST('/payments/{payment}/refunds', {
    params: { path: { payment: props.payment.id }, header: { 'Idempotency-Key': key } },
    body: { ...body, ...answer }
  }))) {
    refundForm.reason = ''
    notice.value = t('box-office.actions.refunded', { amount: boxOfficeMoney(body.amount, locale.value) })
    emit('changed')
  }
}
</script>

<template>
  <UCard data-testid="box-office-payment-actions">
    <template #header>
      <h2 class="font-medium">{{ t('box-office.actions.title') }}</h2>
    </template>

    <div class="flex flex-col gap-6">
      <BoxOfficeNotices
        :notice="notice"
        :message="capture.message.value ?? voiding.message.value ?? refund.message.value"
        :forbidden="capture.forbidden.value || voiding.forbidden.value || refund.forbidden.value"
      />

      <p v-if="!capturable && !voidable && !canRefund" class="text-sm text-muted" data-testid="box-office-no-actions">{{ t('box-office.actions.none') }}</p>

      <p v-if="capturable || canRefund" class="text-sm text-muted">{{ t('box-office.required_note') }}</p>

      <UForm v-if="capturable" :state="captureForm" class="flex flex-col gap-3" data-testid="box-office-capture-form" @submit="captureFunds">
        <h3 class="text-sm font-medium">{{ t('box-office.actions.capture') }}</h3>
        <UFormField
          :label="t('box-office.actions.capture_amount', { currency: payment.amount_capturable.currency })"
          name="amount"
          required
          :hint="t('box-office.actions.capturable', { amount: boxOfficeMoney(payment.amount_capturable, locale) })"
          :error="local.capture ?? capture.error('amount')"
        >
          <UInput v-model="captureForm.amount" required inputmode="decimal" class="w-full" data-testid="box-office-capture-amount" />
        </UFormField>
        <UButton type="submit" icon="i-lucide-hand-coins" :label="t('box-office.actions.capture')" :loading="capture.busy.value" class="self-start" data-testid="box-office-capture" />
      </UForm>

      <UForm v-if="voidable" :state="voidForm" class="flex flex-col gap-3" data-testid="box-office-void-form" @submit="voidPayment">
        <h3 class="text-sm font-medium">{{ t('box-office.actions.void') }}</h3>
        <UFormField :label="t('box-office.actions.void_reason')" name="reason" :error="voiding.error('reason')">
          <UInput v-model="voidForm.reason" maxlength="255" class="w-full" data-testid="box-office-void-reason" />
        </UFormField>
        <UButton type="submit" color="error" variant="outline" icon="i-lucide-ban" :label="t('box-office.actions.void')" :loading="voiding.busy.value" class="self-start" data-testid="box-office-void" />
      </UForm>

      <UForm v-if="canRefund" :state="refundForm" class="flex flex-col gap-3" data-testid="box-office-refund-form" @submit="refundFunds">
        <h3 class="text-sm font-medium">{{ t('box-office.actions.refund') }}</h3>
        <UFormField
          :label="t('box-office.actions.refund_amount', { currency: refundable.currency })"
          name="amount"
          required
          :hint="t('box-office.actions.refundable', { amount: boxOfficeMoney(refundable, locale) })"
          :error="local.refund ?? refund.error('amount')"
        >
          <UInput v-model="refundForm.amount" required inputmode="decimal" class="w-full" data-testid="box-office-refund-amount" />
        </UFormField>
        <UFormField :label="t('box-office.actions.refund_reason')" name="reason" :error="refund.error('reason')">
          <AtriumSelect v-model="refundForm.reason" :items="reasonItems" :blank="t('box-office.actions.no_reason')" class="w-full" data-testid="box-office-refund-reason" />
        </UFormField>
        <UButton type="submit" icon="i-lucide-undo-2" :label="t('box-office.actions.refund')" :loading="refund.busy.value" class="self-start" data-testid="box-office-refund" />
      </UForm>
    </div>

    <BoxOfficeApprovalDialog :write="capture" />
    <BoxOfficeApprovalDialog :write="voiding" />
    <BoxOfficeApprovalDialog :write="refund" />
  </UCard>
</template>
