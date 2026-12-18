<script setup lang="ts">
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import BoxOfficeWidget from './BoxOfficeWidget.vue'
import { BOX_OFFICE_WIDGET_SIZE, boxOfficeData, boxOfficeLoosely, boxOfficePaymentPath, type BoxOfficeFollowUp, type BoxOfficePage } from './boxOffice'

/**
 * The `box-office.follow-ups-attention` widget (AC 24, B-5): how many
 * follow-ups need an operator, their outcome unknown or failed
 * (`follow-ups.index` `needs_attention=1&per_page=5`, `meta.total`), and
 * the first five, each linking to its payment with its state in words.
 */
defineProps<{ data?: Record<string, unknown>, settings?: Record<string, unknown> }>()

const { t } = useI18n()

const query = useIntegrationQuery('box-office', 'box-office.follow-ups.index:needs_attention', async client =>
  boxOfficeData<BoxOfficePage<BoxOfficeFollowUp>>(await client.GET('/follow-ups', { params: { query: { needs_attention: boxOfficeLoosely<boolean>(1), per_page: BOX_OFFICE_WIDGET_SIZE } } })))
</script>

<template>
  <BoxOfficeWidget
    :title="t('box-office.widgets.follow_ups_attention')"
    :count-label="t('box-office.widgets.follow_ups_attention_count')"
    :empty="t('box-office.widgets.follow_ups_attention_none')"
    empty-icon="i-lucide-list-checks"
    :query="query"
    data-testid="box-office-follow-ups-attention"
  >
    <template #item="{ item }">
      <ULink :to="boxOfficePaymentPath(item.payment)" class="truncate underline-offset-2 hover:underline">{{ item.name }} · {{ item.payment }}</ULink>
      <BoxOfficeStatusBadge kind="follow_up" :status="item.state" />
    </template>
  </BoxOfficeWidget>
</template>
