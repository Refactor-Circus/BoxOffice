<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeListFrame from './BoxOfficeListFrame.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import {
  BOX_OFFICE_PAYMENT_STATUSES,
  boxOfficeDate,
  boxOfficeMoney,
  boxOfficePaymentPath,
  type BoxOfficePayment,
  type BoxOfficePaymentsQuery
} from './boxOffice'
import { boxOfficeFilter, useBoxOfficeList } from './useBoxOfficeList'

/**
 * The body of `box-office.payments` (AC 17): `payments.index`, a page at a
 * time, each payment with its reference (linking to it), status in words,
 * amount, payable type and created date, filtered by status and payable
 * type. The filters live in the page's query.
 */
const { t, locale } = useI18n()

const list = useBoxOfficeList<BoxOfficePayment, { status: string, payable_type: string }>({
  filters: { status: '', payable_type: '' },
  syncQuery: true,
  fetch: (client, filters, page, perPage) => client.GET('/payments', {
    params: {
      query: {
        per_page: perPage,
        status: boxOfficeFilter<NonNullable<BoxOfficePaymentsQuery['status']>>(filters.status),
        payable_type: boxOfficeFilter(filters.payable_type),
        ...(page > 1 ? { page } : {})
      }
    }
  })
})

const { filters } = list

const statusItems = computed(() => BOX_OFFICE_PAYMENT_STATUSES.map(status => ({ value: status, label: t(`box-office.status.payment.${status}`) })))

const columns = computed<TableColumn<BoxOfficePayment>[]>(() => [
  { id: 'reference', header: t('box-office.payments.reference') },
  { id: 'status', header: t('box-office.payments.status') },
  { id: 'amount', header: t('box-office.payments.amount') },
  { id: 'payable_type', header: t('box-office.payments.payable_type') },
  { id: 'created_at', header: t('box-office.payments.created') }
])

void list.load()
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="box-office-payments">
    <UForm v-if="!list.forbidden.value" :state="filters" role="search" :aria-label="t('box-office.payments.filters')" class="grid items-start gap-3 sm:grid-cols-3" data-testid="box-office-filters" @submit="list.applyFilters">
      <UFormField :label="t('box-office.payments.status')" name="status">
        <AtriumSelect v-model="filters.status" :items="statusItems" :blank="t('box-office.any_status')" class="w-full" data-testid="box-office-filter-status" />
      </UFormField>
      <UFormField :label="t('box-office.payments.payable_type')" name="payable_type">
        <UInput v-model="filters.payable_type" class="w-full" data-testid="box-office-filter-payable-type" />
      </UFormField>
      <div class="mt-field-label flex gap-2">
        <UButton type="submit" variant="outline" icon="i-lucide-search" :label="t('box-office.filter')" data-testid="box-office-filter" />
        <UButton color="neutral" variant="ghost" icon="i-lucide-x" :label="t('box-office.reset')" data-testid="box-office-reset" @click="list.resetFilters" />
      </div>
    </UForm>

    <BoxOfficeListFrame
      :loaded="list.loaded.value"
      :failed="list.failed.value"
      :forbidden="list.forbidden.value"
      :total="list.total.value"
      :page="list.page.value"
      :per-page="list.perPage"
      :failed-title="t('box-office.payments.load_failed')"
      @retry="list.load"
      @page="list.goTo"
    >
      <UTable :data="list.rows.value" :columns="columns" :caption="t('box-office.payments.title')" class="rounded-md border border-default" data-testid="box-office-payments-table">
        <template #empty>
          <UEmpty icon="i-lucide-credit-card" :title="t('box-office.payments.none')" variant="naked" data-testid="box-office-no-payments" />
        </template>
        <template #reference-cell="{ row }">
          <ULink :to="boxOfficePaymentPath(row.original.id)" class="underline-offset-2 hover:underline" data-testid="box-office-payment-link">
            {{ row.original.merchant_reference || row.original.id }}
          </ULink>
        </template>
        <template #status-cell="{ row }">
          <BoxOfficeStatusBadge kind="payment" :status="row.original.status" />
        </template>
        <template #amount-cell="{ row }">
          {{ boxOfficeMoney(row.original.amount, locale) }}
        </template>
        <template #payable_type-cell="{ row }">
          {{ row.original.payable_type }}
        </template>
        <template #created_at-cell="{ row }">
          {{ boxOfficeDate(row.original.created_at, locale) }}
        </template>
      </UTable>
    </BoxOfficeListFrame>
  </div>
</template>
