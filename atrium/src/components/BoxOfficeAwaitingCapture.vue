<script setup lang="ts">
import BoxOfficeWidget from './BoxOfficeWidget.vue'
import { BOX_OFFICE_WIDGET_SIZE, boxOfficeData, boxOfficeMoney, boxOfficePaymentPath, type BoxOfficePage, type BoxOfficePayment } from './boxOffice'

/**
 * The `box-office.awaiting-capture` widget (AC 24, B-5): how many payments
 * hold authorised funds waiting to be captured (`payments.index`
 * `status=requires_capture&per_page=5`, `meta.total`), and the first five,
 * each linking to its payment with its amount. PHP sends it `data: {}`.
 */
defineProps<{ data?: Record<string, unknown>, settings?: Record<string, unknown> }>()

const { t, locale } = useI18n()

const query = useIntegrationQuery('box-office', 'box-office.payments.index:requires_capture', async client =>
  boxOfficeData<BoxOfficePage<BoxOfficePayment>>(await client.GET('/payments', { params: { query: { status: 'requires_capture', per_page: BOX_OFFICE_WIDGET_SIZE } } })))
</script>

<template>
  <BoxOfficeWidget
    :title="t('box-office.widgets.awaiting_capture')"
    :count-label="t('box-office.widgets.awaiting_capture_count')"
    :empty="t('box-office.widgets.awaiting_capture_none')"
    empty-icon="i-lucide-hand-coins"
    :query="query"
    data-testid="box-office-awaiting-capture"
  >
    <template #item="{ item }">
      <ULink :to="boxOfficePaymentPath(item.id)" class="truncate underline-offset-2 hover:underline">{{ item.merchant_reference || item.id }}</ULink>
      <span class="shrink-0 text-muted">{{ boxOfficeMoney(item.amount_capturable, locale) }}</span>
    </template>
  </BoxOfficeWidget>
</template>
