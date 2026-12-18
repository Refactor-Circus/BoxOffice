<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeApprovalDialog from './BoxOfficeApprovalDialog.vue'
import BoxOfficeListFrame from './BoxOfficeListFrame.vue'
import BoxOfficeNotices from './BoxOfficeNotices.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import type { BoxOfficeMethod } from './boxOffice'
import { boxOfficeFilter, useBoxOfficeList } from './useBoxOfficeList'
import { useBoxOfficeWrite } from './useBoxOfficeWrite'

/**
 * The body of `box-office.methods` (AC 21): the caller's saved payment
 * methods (`methods.index`), or another payer's when a payer type and id
 * are given (staff; a 403 shows the no-access notice), each with its brand,
 * last four, expiry, type and status. Remove (after a confirmation) sends
 * `methods.destroy` with an `Idempotency-Key`, through Guardian's approval.
 */
const { t } = useI18n()

const list = useBoxOfficeList<BoxOfficeMethod, { payer_type: string, payer_id: string }>({
  filters: { payer_type: '', payer_id: '' },
  syncQuery: true,
  fetch: (client, filters, page, perPage) => client.GET('/methods', {
    params: {
      query: {
        per_page: perPage,
        payer_type: boxOfficeFilter(filters.payer_type),
        payer_id: boxOfficeFilter(filters.payer_id),
        ...(page > 1 ? { page } : {})
      }
    }
  })
})

const { filters } = list
const removal = useBoxOfficeWrite()
const notice = ref<string | null>(null)

const showing = computed(() => list.applied.value.payer_type !== '' && list.applied.value.payer_id !== ''
  ? t('box-office.methods.of_payer', { type: list.applied.value.payer_type, id: list.applied.value.payer_id })
  : t('box-office.methods.yours'))

const columns = computed<TableColumn<BoxOfficeMethod>[]>(() => [
  { id: 'brand', header: t('box-office.methods.brand') },
  { id: 'last_four', header: t('box-office.methods.last_four') },
  { id: 'expiry', header: t('box-office.methods.expiry') },
  { id: 'type', header: t('box-office.methods.type') },
  { id: 'status', header: t('box-office.methods.status') },
  { id: 'actions', header: t('box-office.methods.actions') }
])

function named(method: BoxOfficeMethod): string {
  return [method.brand ?? method.type, method.last_four ? `•••• ${method.last_four}` : null].filter(Boolean).join(' ')
}

function expiry(method: BoxOfficeMethod): string {
  return method.expiry_month !== null && method.expiry_year !== null ? `${String(method.expiry_month).padStart(2, '0')}/${method.expiry_year}` : ''
}

async function remove(method: BoxOfficeMethod): Promise<void> {
  notice.value = null

  const client = list.client

  if (!client || !window.confirm(t('box-office.methods.remove_confirm', { method: named(method) }))) {
    return
  }

  const removed = await removal.run((answer, key) => client.DELETE('/methods/{method}', {
    params: { path: { method: method.id }, header: { 'Idempotency-Key': key } },
    ...(Object.keys(answer).length > 0 ? { body: answer } : {})
  }))

  if (removed) {
    notice.value = t('box-office.methods.removed', { method: named(method) })
    await list.load()
  }
}

void list.load()
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="box-office-methods">
    <UForm :state="filters" role="search" :aria-label="t('box-office.methods.payer_label')" class="grid items-start gap-3 sm:grid-cols-3" data-testid="box-office-payer-form" @submit="list.applyFilters">
      <UFormField :label="t('box-office.methods.payer_type')" name="payer_type" :hint="t('box-office.methods.payer_hint')">
        <UInput v-model="filters.payer_type" class="w-full" data-testid="box-office-payer-type" />
      </UFormField>
      <UFormField :label="t('box-office.methods.payer_id')" name="payer_id">
        <UInput v-model="filters.payer_id" class="w-full" data-testid="box-office-payer-id" />
      </UFormField>
      <div class="mt-field-label flex gap-2">
        <UButton type="submit" variant="outline" icon="i-lucide-search" :label="t('box-office.methods.show_payer')" data-testid="box-office-payer-show" />
        <UButton color="neutral" variant="ghost" icon="i-lucide-x" :label="t('box-office.methods.show_yours')" data-testid="box-office-payer-reset" @click="list.resetFilters" />
      </div>
    </UForm>

    <p class="text-sm text-muted" role="status" data-testid="box-office-methods-showing">{{ showing }}</p>

    <BoxOfficeNotices :notice="notice" :message="removal.message.value" :forbidden="removal.forbidden.value" />

    <BoxOfficeListFrame
      :loaded="list.loaded.value"
      :failed="list.failed.value"
      :forbidden="list.forbidden.value"
      :total="list.total.value"
      :page="list.page.value"
      :per-page="list.perPage"
      :failed-title="t('box-office.methods.load_failed')"
      @retry="list.load"
      @page="list.goTo"
    >
      <UTable :data="list.rows.value" :columns="columns" :caption="t('box-office.methods.title')" class="rounded-md border border-default" data-testid="box-office-methods-table">
        <template #empty>
          <UEmpty icon="i-lucide-wallet" :title="t('box-office.methods.none')" variant="naked" data-testid="box-office-no-methods" />
        </template>
        <template #brand-cell="{ row }">
          {{ row.original.brand ?? row.original.bank_name ?? '' }}
        </template>
        <template #last_four-cell="{ row }">
          {{ row.original.last_four ?? '' }}
        </template>
        <template #expiry-cell="{ row }">
          {{ expiry(row.original) }}
        </template>
        <template #type-cell="{ row }">
          {{ row.original.type }}
        </template>
        <template #status-cell="{ row }">
          <BoxOfficeStatusBadge kind="method" :status="row.original.disabled ? 'disabled' : 'active'" />
        </template>
        <template #actions-cell="{ row }">
          <UButton
            size="xs"
            color="error"
            variant="ghost"
            icon="i-lucide-trash"
            :label="t('box-office.methods.remove')"
            :aria-label="t('box-office.methods.remove_named', { method: named(row.original) })"
            :loading="removal.busy.value"
            data-testid="box-office-method-remove"
            @click="remove(row.original)"
          />
        </template>
      </UTable>
    </BoxOfficeListFrame>

    <BoxOfficeApprovalDialog :write="removal" />
  </div>
</template>
