<script setup lang="ts">
import { boxOfficeDate } from './boxOffice'
import type { BoxOfficeWrite } from './useBoxOfficeWrite'

/**
 * Guardian's approval for a BoxOffice write (AC 20, B-6), opened while
 * `write.approval` holds an `approval_required` problem's approval: what is
 * being approved (title and summary), where the code went (the masked
 * destination, else the method) and when it expires, with a labelled code
 * field. Approving sends the write again (same body and key) with the code;
 * "Send a new code" asks for another; a refused code shows in an alert.
 * Closing it gives the write up.
 */
const props = defineProps<{ write: BoxOfficeWrite }>()

const { t, locale } = useI18n()

const form = reactive({ code: '' })

const approval = computed(() => props.write.approval.value)
const open = computed(() => approval.value !== null)
const summary = computed(() => Object.entries((approval.value?.summary ?? {}) as Record<string, string>))

const sentTo = computed(() => {
  const current = approval.value

  if (!current) {
    return ''
  }

  return current.destination
    ? t('box-office.approval.sent_to', { destination: current.destination })
    : t('box-office.approval.by_method', { method: current.method ?? current.methods.join(', ') })
})

watch(() => approval.value?.id, () => {
  form.code = ''
})

function close(opened: boolean): void {
  if (!opened) {
    props.write.cancel()
  }
}

async function approve(): Promise<void> {
  if (form.code.trim() !== '') {
    await props.write.submit(form.code)
  }
}
</script>

<template>
  <UModal
    :open="open"
    :title="approval?.title ?? t('box-office.approval.title')"
    :description="t('box-office.approval.description')"
    @update:open="close"
  >
    <template #body>
      <div v-if="approval" class="flex flex-col gap-4" data-testid="box-office-approval">
        <dl v-if="summary.length > 0" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm" data-testid="box-office-approval-summary">
          <template v-for="[label, value] in summary" :key="label">
            <dt class="text-muted">{{ label }}</dt>
            <dd>{{ value }}</dd>
          </template>
        </dl>

        <p class="text-sm" data-testid="box-office-approval-destination">{{ sentTo }}</p>
        <p class="text-sm text-muted" data-testid="box-office-approval-expiry">{{ t('box-office.approval.expires', { date: boxOfficeDate(approval.expires_at, locale) }) }}</p>

        <div role="status" aria-live="polite" data-testid="box-office-approval-status">
          <UAlert v-if="write.resent.value" color="info" variant="subtle" icon="i-lucide-send" :title="t('box-office.approval.resent')" data-testid="box-office-approval-resent" />
        </div>
        <div role="alert" data-testid="box-office-approval-alert-region">
          <UAlert v-if="write.approvalAlert.value" color="error" variant="subtle" icon="i-lucide-circle-alert" :title="write.approvalAlert.value" data-testid="box-office-approval-alert" />
        </div>

        <UForm :state="form" class="flex flex-col gap-3" data-testid="box-office-approval-form" @submit="approve">
          <p class="text-sm text-muted">{{ t('box-office.required_note') }}</p>
          <UFormField :label="t('box-office.approval.code')" name="code" required>
            <UInput v-model="form.code" required inputmode="numeric" autocomplete="one-time-code" class="w-full" data-testid="box-office-approval-code" />
          </UFormField>
          <div class="flex flex-wrap gap-2">
            <UButton type="submit" icon="i-lucide-check" :label="t('box-office.approval.approve')" :loading="write.busy.value" data-testid="box-office-approval-approve" />
            <UButton color="neutral" variant="outline" icon="i-lucide-send" :label="t('box-office.approval.resend')" :disabled="write.busy.value" data-testid="box-office-approval-resend" @click="write.resend()" />
            <UButton color="neutral" variant="ghost" :label="t('box-office.approval.cancel')" data-testid="box-office-approval-cancel" @click="write.cancel()" />
          </div>
        </UForm>
      </div>
    </template>
  </UModal>
</template>
