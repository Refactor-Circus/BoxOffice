<script setup lang="ts">
import BoxOfficeStatusBadge from './BoxOfficeStatusBadge.vue'
import { boxOfficeData, boxOfficeDate, boxOfficeMoney, useBoxOffice, type BoxOfficePage, type BoxOfficePaymentEvent } from './boxOffice'

/**
 * A payment's timeline (AC 18): the gateway events recorded for it
 * (`payments.events.index`), in the order the API answers them, each with
 * when it happened, its category and name, its amount and the status its
 * processing reached. `reload()` asks again after a write.
 */
const props = defineProps<{ paymentId: string }>()

const { t, locale } = useI18n()
const client = useBoxOffice()

const events = shallowRef<BoxOfficePaymentEvent[]>([])
const loaded = ref(false)
const failed = ref(false)
const forbidden = ref(false)

async function reload(): Promise<void> {
  if (!client) {
    loaded.value = true
    return
  }

  try {
    events.value = boxOfficeData<BoxOfficePage<BoxOfficePaymentEvent>>(await client.GET('/payments/{payment}/events', { params: { path: { payment: props.paymentId }, query: { per_page: 100 } } })).data
    failed.value = false
    forbidden.value = false
  } catch (error) {
    forbidden.value = atriumStatus(error) === 403
    failed.value = !forbidden.value
  } finally {
    loaded.value = true
  }
}

defineExpose({ reload })

void reload()
</script>

<template>
  <UCard data-testid="box-office-timeline">
    <template #header>
      <h2 class="font-medium">{{ t('box-office.timeline.title') }}</h2>
    </template>

    <AtriumNoAccess v-if="forbidden" compact />
    <USkeleton v-else-if="!loaded" class="h-16" />
    <AtriumState v-else-if="failed" kind="error" compact :title="t('box-office.timeline.load_failed')">
      <UButton size="sm" variant="outline" icon="i-lucide-refresh-cw" :label="t('box-office.retry')" @click="reload()" />
    </AtriumState>
    <UEmpty v-else-if="events.length === 0" icon="i-lucide-history" :title="t('box-office.timeline.none')" size="xs" variant="naked" data-testid="box-office-no-events" />

    <ol v-else class="flex flex-col divide-y divide-default text-sm">
      <li v-for="event in events" :key="event.id" class="flex flex-wrap items-center justify-between gap-2 py-2" data-testid="box-office-timeline-event">
        <span class="flex min-w-0 flex-col">
          <span class="font-medium">{{ t(`box-office.category.${event.category}`, event.category) }} · {{ event.type }}</span>
          <span class="text-muted">
            {{ boxOfficeDate(event.occurred_at, locale) }}<template v-if="event.amount"> · {{ boxOfficeMoney(event.amount, locale) }}</template><template v-if="event.error_code"> · {{ event.error_code }}</template>
          </span>
        </span>
        <BoxOfficeStatusBadge kind="event" :status="event.status" />
      </li>
    </ol>
  </UCard>
</template>
