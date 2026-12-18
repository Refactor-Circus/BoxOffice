<script setup lang="ts">
import BoxOfficeGatewayEvents from '../components/BoxOfficeGatewayEvents.vue'

/**
 * `box-office.gateway-events`: the webhook inbox, filtered by status, category and gateway, with replay, inside the screen's extensions.
 */
const { t } = useI18n()

useHead({ title: () => t('box-office.events.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.events.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.gateway-events">
        <BoxOfficeGatewayEvents />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
