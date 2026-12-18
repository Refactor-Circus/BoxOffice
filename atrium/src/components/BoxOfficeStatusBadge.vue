<script setup lang="ts">
import { boxOfficeStatusColor, boxOfficeStatusKey, type BoxOfficeStatusKind } from './boxOffice'

/**
 * A status as a badge: the status in words ("Awaiting capture", "Failed"),
 * coloured by meaning, so colour is never the only signal (WCAG 1.4.1).
 */
const props = defineProps<{ kind: BoxOfficeStatusKind, status: string | null }>()

const { t } = useI18n()
</script>

<template>
  <UBadge
    :color="boxOfficeStatusColor(props.kind, props.status)"
    variant="subtle"
    :label="t(boxOfficeStatusKey(props.kind, props.status), props.status ?? '')"
    :data-status="props.status ?? 'none'"
    data-testid="box-office-status"
  />
</template>
