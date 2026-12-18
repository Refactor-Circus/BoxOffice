<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeListFrame from './BoxOfficeListFrame.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import {
  BOX_OFFICE_RECOVERY_OUTCOMES,
  boxOfficeDate,
  boxOfficePaymentPath,
  type BoxOfficeRecoveriesQuery,
  type BoxOfficeRecovery
} from './boxOffice'
import { boxOfficeFilter, useBoxOfficeList } from './useBoxOfficeList'

/**
 * Recovery runs (`recoveries.index`, AC 23): read-only, as recovery runs
 * only from the CLI (B-8). The body of `box-office.recoveries` with its
 * outcome filter in the page's query, each row linking to its payment; or,
 * given `payment`, that payment's runs on its page, hidden on a 403.
 */
const props = defineProps<{ payment?: string }>()

const { t, locale } = useI18n()

const list = useBoxOfficeList<BoxOfficeRecovery, { outcome: string }>({
  filters: { outcome: '' },
  syncQuery: props.payment === undefined,
  fetch: (client, filters, page, perPage) => client.GET('/recoveries', {
    params: {
      query: {
        per_page: perPage,
        payment: props.payment,
        outcome: boxOfficeFilter<NonNullable<BoxOfficeRecoveriesQuery['outcome']>>(filters.outcome),
        ...(page > 1 ? { page } : {})
      }
    }
  })
})

const { filters } = list

const outcomeItems = computed(() => BOX_OFFICE_RECOVERY_OUTCOMES.map(outcome => ({ value: outcome, label: t(`box-office.status.recovery.${outcome}`) })))

const columns = computed<TableColumn<BoxOfficeRecovery>[]>(() => [
  ...(props.payment === undefined ? [{ id: 'payment', header: t('box-office.recoveries.payment') }] : []),
  { id: 'subject', header: t('box-office.recoveries.subject') },
  { id: 'operation', header: t('box-office.recoveries.operation') },
  { id: 'outcome', header: t('box-office.recoveries.outcome') },
  { id: 'actor', header: t('box-office.recoveries.actor') },
  { id: 'created_at', header: t('box-office.recoveries.run_at') }
])

void list.load()
</script>

<template>
  <div v-if="payment === undefined || !list.forbidden.value" class="flex flex-col gap-4" data-testid="box-office-recoveries">
    <h2 v-if="payment !== undefined" class="font-medium">{{ t('box-office.recoveries.title') }}</h2>

    <UForm v-if="payment === undefined && !list.forbidden.value" :state="filters" role="search" :aria-label="t('box-office.recoveries.filters')" class="grid items-start gap-3 sm:grid-cols-3" data-testid="box-office-filters" @submit="list.applyFilters">
      <UFormField :label="t('box-office.recoveries.outcome')" name="outcome">
        <AtriumSelect v-model="filters.outcome" :items="outcomeItems" :blank="t('box-office.any_outcome')" class="w-full" data-testid="box-office-filter-outcome" />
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
      :failed-title="t('box-office.recoveries.load_failed')"
      @retry="list.load"
      @page="list.goTo"
    >
      <UTable :data="list.rows.value" :columns="columns" :caption="t('box-office.recoveries.title')" class="rounded-md border border-default" data-testid="box-office-recoveries-table">
        <template #empty>
          <UEmpty icon="i-lucide-life-buoy" :title="t('box-office.recoveries.none')" variant="naked" data-testid="box-office-no-recoveries" />
        </template>
        <template #payment-cell="{ row }">
          <ULink :to="boxOfficePaymentPath(row.original.payment)" class="underline-offset-2 hover:underline" data-testid="box-office-payment-link">{{ row.original.payment }}</ULink>
        </template>
        <template #subject-cell="{ row }">
          <span class="flex flex-col">
            <span>{{ t(`box-office.recoveries.subject_type.${row.original.subject_type}`, row.original.subject_type) }}</span>
            <span class="text-xs text-muted">{{ row.original.subject_id }}</span>
          </span>
        </template>
        <template #operation-cell="{ row }">
          <span class="flex flex-col">
            <span>{{ row.original.operation }}</span>
            <span v-if="row.original.evidence" class="text-xs text-muted">{{ row.original.evidence }}</span>
          </span>
        </template>
        <template #outcome-cell="{ row }">
          <BoxOfficeStatusBadge kind="recovery" :status="row.original.outcome" />
        </template>
        <template #actor-cell="{ row }">
          {{ row.original.actor }}
        </template>
        <template #created_at-cell="{ row }">
          {{ boxOfficeDate(row.original.created_at, locale) }}
        </template>
      </UTable>
    </BoxOfficeListFrame>
  </div>
</template>
