<script setup lang="ts">
/**
 * The frame of a BoxOffice list: a skeleton while it loads, the no-access
 * notice on a 403, an error with retry on any other failure, else the list
 * (the default slot) and its pages.
 */
defineProps<{
  loaded: boolean
  failed: boolean
  forbidden: boolean
  total: number
  page: number
  perPage: number
  failedTitle: string
}>()

const emit = defineEmits<{ retry: [], page: [page: number] }>()

const { t } = useI18n()
</script>

<template>
  <AtriumNoAccess v-if="forbidden" />

  <USkeleton v-else-if="!loaded" class="h-32" />

  <AtriumState v-else-if="failed" kind="error" :title="failedTitle" data-testid="box-office-load-error">
    <UButton size="sm" variant="outline" icon="i-lucide-refresh-cw" :label="t('box-office.retry')" data-testid="box-office-retry" @click="emit('retry')" />
  </AtriumState>

  <div v-else class="flex flex-col gap-4">
    <slot />

    <UPagination
      v-if="total > perPage"
      :page="page"
      :total="total"
      :items-per-page="perPage"
      class="self-end"
      data-testid="box-office-pagination"
      @update:page="emit('page', $event)"
    />
  </div>
</template>
