<script setup lang="ts">
import BoxOfficeMethods from '../components/BoxOfficeMethods.vue'

/**
 * `box-office.methods`: the caller's saved payment methods, or another payer's, with removal through Guardian's approval, inside the screen's extensions.
 */
const { t } = useI18n()

useHead({ title: () => t('box-office.methods.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.methods.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.methods">
        <BoxOfficeMethods />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
