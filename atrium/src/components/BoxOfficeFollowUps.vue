<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeListFrame from './BoxOfficeListFrame.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import {
  BOX_OFFICE_FOLLOW_UP_STATES,
  boxOfficeDate,
  boxOfficeLoosely,
  boxOfficePaymentPath,
  type BoxOfficeFollowUp,
  type BoxOfficeFollowUpsQuery
} from './boxOffice'
import { boxOfficeFilter, useBoxOfficeList } from './useBoxOfficeList'

/**
 * Follow-ups (`follow-ups.index`, AC 23): the body of `box-office.follow-ups`
 * with its filters (state, name, needs attention) in the page's query, each
 * row linking to its payment; or, given `payment`, that payment's
 * follow-ups on its page, hidden when the user may not see them (a 403).
 */
const props = defineProps<{ payment?: string }>()

const { t, locale } = useI18n()

const list = useBoxOfficeList<BoxOfficeFollowUp, { state: string, name: string, needs_attention: boolean }>({
  filters: { state: '', name: '', needs_attention: false },
  syncQuery: props.payment === undefined,
  fetch: (client, filters, page, perPage) => client.GET('/follow-ups', {
    params: {
      query: {
        per_page: perPage,
        payment: props.payment,
        state: boxOfficeFilter<NonNullable<BoxOfficeFollowUpsQuery['state']>>(filters.state),
        name: boxOfficeFilter(filters.name),
        // The API validates `boolean` (true, false, 1, 0): sent as `1`, as a query string cannot carry `true`.
        ...(filters.needs_attention ? { needs_attention: boxOfficeLoosely<boolean>(1) } : {}),
        ...(page > 1 ? { page } : {})
      }
    }
  })
})

const { filters } = list

const stateItems = computed(() => BOX_OFFICE_FOLLOW_UP_STATES.map(state => ({ value: state, label: t(`box-office.status.follow_up.${state}`) })))

const columns = computed<TableColumn<BoxOfficeFollowUp>[]>(() => [
  ...(props.payment === undefined ? [{ id: 'payment', header: t('box-office.follow_ups.payment') }] : []),
  { id: 'name', header: t('box-office.follow_ups.name') },
  { id: 'state', header: t('box-office.follow_ups.state') },
  { id: 'attempts', header: t('box-office.follow_ups.attempts') },
  { id: 'reconciliation', header: t('box-office.follow_ups.reconciliation') },
  { id: 'updated_at', header: t('box-office.follow_ups.updated') }
])

void list.load()
</script>

<template>
  <div v-if="payment === undefined || !list.forbidden.value" class="flex flex-col gap-4" data-testid="box-office-follow-ups">
    <h2 v-if="payment !== undefined" class="font-medium">{{ t('box-office.follow_ups.title') }}</h2>

    <UForm v-if="payment === undefined && !list.forbidden.value" :state="filters" role="search" :aria-label="t('box-office.follow_ups.filters')" class="grid items-start gap-3 sm:grid-cols-4" data-testid="box-office-filters" @submit="list.applyFilters">
      <UFormField :label="t('box-office.follow_ups.state')" name="state">
        <AtriumSelect v-model="filters.state" :items="stateItems" :blank="t('box-office.any_state')" class="w-full" data-testid="box-office-filter-state" />
      </UFormField>
      <UFormField :label="t('box-office.follow_ups.name')" name="name">
        <UInput v-model="filters.name" class="w-full" data-testid="box-office-filter-name" />
      </UFormField>
      <UCheckbox v-model="filters.needs_attention" :label="t('box-office.follow_ups.needs_attention')" :description="t('box-office.follow_ups.needs_attention_hint')" class="mt-field-label" data-testid="box-office-filter-needs-attention" />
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
      :failed-title="t('box-office.follow_ups.load_failed')"
      @retry="list.load"
      @page="list.goTo"
    >
      <UTable :data="list.rows.value" :columns="columns" :caption="t('box-office.follow_ups.title')" class="rounded-md border border-default" data-testid="box-office-follow-ups-table">
        <template #empty>
          <UEmpty icon="i-lucide-list-checks" :title="t('box-office.follow_ups.none')" variant="naked" data-testid="box-office-no-follow-ups" />
        </template>
        <template #payment-cell="{ row }">
          <ULink :to="boxOfficePaymentPath(row.original.payment)" class="underline-offset-2 hover:underline" data-testid="box-office-payment-link">{{ row.original.payment }}</ULink>
        </template>
        <template #name-cell="{ row }">
          {{ row.original.name }}
        </template>
        <template #state-cell="{ row }">
          <span class="flex flex-col gap-1">
            <BoxOfficeStatusBadge kind="follow_up" :status="row.original.state" />
            <span v-if="row.original.error_code" class="text-xs text-muted">{{ row.original.error_code }}</span>
          </span>
        </template>
        <template #attempts-cell="{ row }">
          {{ row.original.attempts }}
        </template>
        <template #reconciliation-cell="{ row }">
          {{ row.original.reconciliation ? t(`box-office.reconciliation.${row.original.reconciliation}`, row.original.reconciliation) : '' }}
        </template>
        <template #updated_at-cell="{ row }">
          {{ boxOfficeDate(row.original.updated_at, locale) }}
        </template>
      </UTable>
    </BoxOfficeListFrame>
  </div>
</template>
