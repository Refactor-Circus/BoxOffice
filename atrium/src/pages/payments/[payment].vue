<script setup lang="ts">
import BoxOfficePayment from '../../components/BoxOfficePayment.vue'

/**
 * `box-office.payment`: one payment, its writes, timeline, follow-ups and
 * recovery runs, inside the screen's extensions (with the payment's public
 * id as its record).
 */
const { t } = useI18n()
const route = useRoute()

const paymentId = computed(() => String(route.params.payment ?? ''))

useHead({ title: () => t('box-office.payment.heading') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('box-office.payment.heading')">
        <template #leading>
          <UButton to="/box-office/payments" color="neutral" variant="ghost" icon="i-lucide-arrow-left" :aria-label="t('box-office.payments.all')" />
        </template>
      </UDashboardNavbar>
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="box-office.payment" :record="paymentId">
        <BoxOfficePayment :key="paymentId" :payment-id="paymentId" />
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
