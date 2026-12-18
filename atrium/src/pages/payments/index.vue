<script setup lang="ts">
import BoxOfficePayments from '../../components/BoxOfficePayments.vue'

/**
 * `box-office.payments`: every payment the user may view, filtered by status and payable type, inside the screen's extensions.
 */
const { t } = useI18n()

useHead({ title: () => t('box-office.payments.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.payments.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.payments">
        <BoxOfficePayments />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
