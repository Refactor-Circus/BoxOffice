<script setup lang="ts">
import BoxOfficeRecoveries from '../components/BoxOfficeRecoveries.vue'

/**
 * `box-office.recoveries`: every recovery run, read-only, filtered by outcome, inside the screen's extensions.
 */
const { t } = useI18n()

useHead({ title: () => t('box-office.recoveries.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.recoveries.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.recoveries">
        <BoxOfficeRecoveries />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
