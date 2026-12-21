<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import BoxOfficeListFrame from './BoxOfficeListFrame.vue'
import BoxOfficeNotices from './BoxOfficeNotices.vue'
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import {
  BOX_OFFICE_EVENT_CATEGORIES,
  BOX_OFFICE_EVENT_STATUSES,
  BOX_OFFICE_REPLAYABLE,
  boxOfficeDate,
  type BoxOfficeGatewayEvent,
  type BoxOfficeGatewayEventsQuery
} from './boxOffice'
import { boxOfficeFilter, useBoxOfficeList } from './useBoxOfficeList'
import { useBoxOfficeWrite } from './useBoxOfficeWrite'

/**
 * The body of `box-office.gateway-events`, the webhook inbox (AC 22):
 * `gateway-events.index`, a page at a time, each stored notification with
 * its status in words, category, gateway, event name and when it was
 * received, filtered by status, category and gateway (kept in the page's
 * query, so a widget can link to the failures). Replay processes a failed,
 * unmatched or mismatched event again (`gateway-events.replay`, with an
 * `Idempotency-Key`; not gated by an approval, v0.1 D-14) and announces the
 * status it reached.
 */
const { t, locale } = useI18n()

const list = useBoxOfficeList<BoxOfficeGatewayEvent, { status: string, category: string, gateway: string }>({
  filters: { status: '', category: '', gateway: '' },
  syncQuery: true,
  fetch: (client, filters, page, perPage) => client.GET('/gateway-events', {
    params: {
      query: {
        per_page: perPage,
        status: boxOfficeFilter<NonNullable<BoxOfficeGatewayEventsQuery['status']>>(filters.status),
        category: boxOfficeFilter<NonNullable<BoxOfficeGatewayEventsQuery['category']>>(filters.category),
        gateway: boxOfficeFilter(filters.gateway),
        ...(page > 1 ? { page } : {})
      }
    }
  })
})

const { filters } = list
const replay = useBoxOfficeWrite()
const notice = ref<string | null>(null)
const replaying = ref<string | null>(null)

const statusItems = computed(() => BOX_OFFICE_EVENT_STATUSES.map(status => ({ value: status, label: t(`box-office.status.event.${status}`) })))
const categoryItems = computed(() => BOX_OFFICE_EVENT_CATEGORIES.map(category => ({ value: category, label: t(`box-office.category.${category}`) })))

const columns = computed<TableColumn<BoxOfficeGatewayEvent>[]>(() => [
  { id: 'status', header: t('box-office.events.status') },
  { id: 'category', header: t('box-office.events.category') },
  { id: 'gateway', header: t('box-office.events.gateway') },
  { id: 'type', header: t('box-office.events.event') },
  { id: 'received', header: t('box-office.events.received') },
  { id: 'actions', header: t('box-office.events.actions') }
])

function replayable(event: BoxOfficeGatewayEvent): boolean {
  return (BOX_OFFICE_REPLAYABLE as readonly string[]).includes(event.status)
}

async function replayEvent(event: BoxOfficeGatewayEvent): Promise<void> {
  notice.value = null

  const client = list.client

  if (!client) {
    return
  }

  replaying.value = event.id

  const replayed = await replay.run((answer, key) => client.POST('/gateway-events/{event}/replay', {
    params: { path: { event: event.id }, header: { 'Idempotency-Key': key } },
    body: { ...answer }
  }))

  replaying.value = null

  if (replayed) {
    const status = (replay.data.value as { data?: BoxOfficeGatewayEvent } | null)?.data?.status ?? null

    notice.value = t('box-office.events.replayed', { event: event.type, status: status === null ? '' : t(`box-office.status.event.${status}`, status) })
    await list.load()
  }
}

void list.load()
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="box-office-gateway-events">
    <UForm v-if="!list.forbidden.value" :state="filters" role="search" :aria-label="t('box-office.events.filters')" class="grid items-start gap-3 sm:grid-cols-4" data-testid="box-office-filters" @submit="list.applyFilters">
      <UFormField :label="t('box-office.events.status')" name="status">
        <AtriumSelect v-model="filters.status" :items="statusItems" :blank="t('box-office.any_status')" class="w-full" data-testid="box-office-filter-status" />
      </UFormField>
      <UFormField :label="t('box-office.events.category')" name="category">
        <AtriumSelect v-model="filters.category" :items="categoryItems" :blank="t('box-office.any_category')" class="w-full" data-testid="box-office-filter-category" />
      </UFormField>
      <UFormField :label="t('box-office.events.gateway')" name="gateway">
        <UInput v-model="filters.gateway" class="w-full" data-testid="box-office-filter-gateway" />
      </UFormField>
      <div class="mt-field-label flex gap-2">
        <UButton type="submit" variant="outline" icon="i-lucide-search" :label="t('box-office.filter')" data-testid="box-office-filter" />
        <UButton color="neutral" variant="ghost" icon="i-lucide-x" :label="t('box-office.reset')" data-testid="box-office-reset" @click="list.resetFilters" />
      </div>
    </UForm>

    <BoxOfficeNotices :notice="notice" :message="replay.message.value" :forbidden="replay.forbidden.value" />

    <BoxOfficeListFrame
      :loaded="list.loaded.value"
      :failed="list.failed.value"
      :forbidden="list.forbidden.value"
      :total="list.total.value"
      :page="list.page.value"
      :per-page="list.perPage"
      :failed-title="t('box-office.events.load_failed')"
      @retry="list.load"
      @page="list.goTo"
    >
      <UTable :data="list.rows.value" :columns="columns" :caption="t('box-office.events.title')" class="rounded-md border border-default" data-testid="box-office-events-table">
        <template #empty>
          <UEmpty icon="i-lucide-inbox" :title="t('box-office.events.none')" variant="naked" data-testid="box-office-no-events" />
        </template>
        <template #status-cell="{ row }">
          <span class="flex flex-col gap-1">
            <BoxOfficeStatusBadge kind="event" :status="row.original.status" />
            <span v-if="row.original.error_code" class="text-xs text-muted">{{ row.original.error_code }}</span>
          </span>
        </template>
        <template #category-cell="{ row }">
          {{ t(`box-office.category.${row.original.category}`, row.original.category) }}
        </template>
        <template #gateway-cell="{ row }">
          {{ row.original.gateway }}
        </template>
        <template #type-cell="{ row }">
          <span class="flex flex-col">
            <span>{{ row.original.type }}</span>
            <span v-if="row.original.merchant_reference" class="text-xs text-muted">{{ row.original.merchant_reference }}</span>
          </span>
        </template>
        <template #received-cell="{ row }">
          {{ boxOfficeDate(row.original.created_at, locale) }}
        </template>
        <template #actions-cell="{ row }">
          <UButton
            v-if="replayable(row.original)"
            size="xs"
            variant="outline"
            icon="i-lucide-rotate-cw"
            :label="t('box-office.events.replay')"
            :aria-label="t('box-office.events.replay_named', { event: row.original.type, id: row.original.id })"
            :loading="replaying === row.original.id"
            data-testid="box-office-event-replay"
            @click="replayEvent(row.original)"
          />
        </template>
      </UTable>
    </BoxOfficeListFrame>
  </div>
</template>
