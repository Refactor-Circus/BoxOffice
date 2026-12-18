<script setup lang="ts">
import BoxOfficeFollowUps from '../components/BoxOfficeFollowUps.vue'

/**
 * `box-office.follow-ups`: every follow-up, filtered by state, name and whether it needs an operator, inside the screen's extensions.
 */
const { t } = useI18n()

useHead({ title: () => t('box-office.follow_ups.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.follow_ups.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.follow-ups">
        <BoxOfficeFollowUps />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
