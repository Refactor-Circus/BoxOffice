<script setup lang="ts">
import BoxOfficeWidget from './BoxOfficeWidget.vue'
import { BOX_OFFICE_WIDGET_SIZE, boxOfficeData, boxOfficeDate, type BoxOfficeGatewayEvent, type BoxOfficePage } from './boxOffice'

/**
 * The `box-office.webhook-failures` widget (AC 24, B-5): how many stored
 * gateway notifications failed (`gateway-events.index`
 * `status=failed&per_page=5`, `meta.total`), and the first five. An event
 * has no page of its own, so each links to the webhook inbox filtered to
 * its gateway's and category's failures, where it can be replayed.
 */
defineProps<{ data?: Record<string, unknown>, settings?: Record<string, unknown> }>()

const { t, locale } = useI18n()

const query = useIntegrationQuery('box-office', 'box-office.gateway-events.index:failed', async client =>
  boxOfficeData<BoxOfficePage<BoxOfficeGatewayEvent>>(await client.GET('/gateway-events', { params: { query: { status: 'failed', per_page: BOX_OFFICE_WIDGET_SIZE } } })))

function inboxPath(event: BoxOfficeGatewayEvent): string {
  return `/box-office/gateway-events?${new URLSearchParams({ status: 'failed', category: event.category, gateway: event.gateway }).toString()}`
}
</script>

<template>
  <BoxOfficeWidget
    :title="t('box-office.widgets.webhook_failures')"
    :count-label="t('box-office.widgets.webhook_failures_count')"
    :empty="t('box-office.widgets.webhook_failures_none')"
    empty-icon="i-lucide-inbox"
    :query="query"
    data-testid="box-office-webhook-failures"
  >
    <template #item="{ item }">
      <ULink :to="inboxPath(item)" class="truncate underline-offset-2 hover:underline">{{ item.type }} · {{ item.gateway }}</ULink>
      <span class="shrink-0 text-muted">{{ boxOfficeDate(item.created_at, locale) }}</span>
    </template>
  </BoxOfficeWidget>
</template>
