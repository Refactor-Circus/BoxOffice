<script setup lang="ts" generic="T">
import type { AtriumIntegrationQuery } from '@refactor-circus/atrium'
import type { BoxOfficePage } from './boxOffice'

/**
 * The frame of BoxOffice's widgets (AC 24, B-5): a title, then the no-access
 * card on a 403, the error card on any other failure, a skeleton while it
 * loads, else how many rows the list holds (`meta.total`) and the first
 * five, each a link (the `item` slot), or `empty` when there are none.
 */
defineProps<{
  title: string
  countLabel: string
  empty: string
  emptyIcon: string
  query: AtriumIntegrationQuery<BoxOfficePage<T>>
}>()

defineSlots<{ item(props: { item: T }): unknown }>()

const { t } = useI18n()
</script>

<template>
  <div class="flex flex-col gap-3">
    <p class="text-sm font-medium">{{ title }}</p>

    <AtriumNoAccess v-if="query.forbidden.value" compact />
    <AtriumErrorCard v-else-if="query.status.value === 'error'" :message="t('atrium.widget.failed')" />
    <USkeleton v-else-if="query.data.value === null" class="h-10" />

    <template v-else>
      <AtriumStat
        :label="countLabel"
        :value="query.data.value.meta.total"
        :tone="query.data.value.meta.total > 0 ? 'warning' : 'neutral'"
        data-testid="box-office-widget-total"
      />

      <UEmpty v-if="query.data.value.data.length === 0" :icon="emptyIcon" :title="empty" size="xs" variant="naked" data-testid="box-office-widget-empty" />

      <ul v-else class="flex flex-col gap-2">
        <li v-for="(item, index) in query.data.value.data.slice(0, 5)" :key="index" class="flex items-center justify-between gap-2 text-sm" data-testid="box-office-widget-item">
          <slot name="item" :item="item" />
        </li>
      </ul>
    </template>
  </div>
</template>
