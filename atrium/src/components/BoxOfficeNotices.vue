<script setup lang="ts">
/**
 * A write's outcome, announced to assistive technology (WCAG 4.1.3): the
 * success notice in a polite `status` region, a failure in an `alert`
 * region, and the no-access notice on a 403. The regions are always in the
 * page, so a message that appears in them is read out.
 */
defineProps<{ notice?: string | null, message?: string | null, forbidden?: boolean }>()

const { t } = useI18n()
</script>

<template>
  <div class="flex flex-col gap-2 empty:hidden">
    <div role="status" aria-live="polite" data-testid="box-office-status-region">
      <UAlert v-if="notice" color="success" variant="subtle" icon="i-lucide-check" :title="notice" data-testid="box-office-notice" />
    </div>
    <div role="alert" data-testid="box-office-alert-region">
      <AtriumNoAccess v-if="forbidden" compact :description="t('box-office.forbidden')" />
      <UAlert v-if="message" color="error" variant="subtle" icon="i-lucide-circle-alert" :title="message" data-testid="box-office-error" />
    </div>
  </div>
</template>
