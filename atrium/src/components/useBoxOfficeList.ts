import { reactive, ref, shallowRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { atriumStatus } from '@refactor-circus/atrium'
import { BOX_OFFICE_PAGE_SIZE, boxOfficeData, useBoxOffice, type BoxOfficeClient, type BoxOfficePage } from './boxOffice'
import type { BoxOfficeAnswerResult } from './useBoxOfficeWrite'

/** A list's filters: text and choices as strings ('' for any), switches as booleans. */
export type BoxOfficeFilters = Record<string, string | boolean>

export interface BoxOfficeListOptions<F extends BoxOfficeFilters> {
  /** Every filter, at its "any" value */
  filters: F
  /** Keep the applied filters in the page's query, so a link can open the list filtered */
  syncQuery?: boolean
  /** Rows per page */
  perPage?: number
  /** Reads one page with the applied filters */
  fetch: (client: BoxOfficeClient, filters: F, page: number, perPage: number) => Promise<BoxOfficeAnswerResult>
}

function fromQuery(value: unknown, fallback: string | boolean): string | boolean {
  if (typeof value !== 'string') {
    return fallback
  }

  return typeof fallback === 'boolean' ? value === '1' || value === 'true' : value
}

/**
 * One of BoxOffice's lists: a page of rows read with the applied filters,
 * its total, and whether it loaded, failed or was refused (403 shows the
 * no-access notice, anything else an error with retry). Applying or
 * resetting the filters goes back to the first page.
 */
export function useBoxOfficeList<T, F extends BoxOfficeFilters>(options: BoxOfficeListOptions<F>) {
  const route = options.syncQuery ? useRoute() : null
  const router = options.syncQuery ? useRouter() : null
  const client = useBoxOffice()
  const perPage = options.perPage ?? BOX_OFFICE_PAGE_SIZE
  const keys = Object.keys(options.filters)

  const filters = reactive(Object.fromEntries(keys.map(key => [key, fromQuery(route?.query[key], options.filters[key]!)]))) as F
  const applied = ref({ ...filters }) as { value: F }
  const page = ref(1)

  const rows = shallowRef<T[]>([])
  const total = ref(0)
  const loaded = ref(false)
  const failed = ref(false)
  const forbidden = ref(false)

  async function load(): Promise<void> {
    if (!client) {
      loaded.value = true
      return
    }

    try {
      const answer = boxOfficeData<BoxOfficePage<T>>(await options.fetch(client, applied.value, page.value, perPage))

      rows.value = answer.data
      total.value = answer.meta.total
      failed.value = false
      forbidden.value = false
    } catch (error) {
      const status = atriumStatus(error)

      forbidden.value = status === 403
      failed.value = status !== 403
      rows.value = []
      total.value = 0
    } finally {
      loaded.value = true
    }
  }

  async function applyFilters(): Promise<void> {
    applied.value = { ...filters }
    page.value = 1

    if (route && router) {
      const kept = Object.fromEntries(Object.entries(route.query).filter(([key]) => !keys.includes(key)))
      const set = Object.fromEntries(keys
        .filter(key => applied.value[key] !== '' && applied.value[key] !== false)
        .map(key => [key, applied.value[key] === true ? '1' : String(applied.value[key])]))

      await router.replace({ query: { ...kept, ...set } })
    }

    await load()
  }

  async function resetFilters(): Promise<void> {
    Object.assign(filters, options.filters)
    await applyFilters()
  }

  async function goTo(target: number): Promise<void> {
    page.value = target
    await load()
  }

  return { client, filters, applied, page, perPage, rows, total, loaded, failed, forbidden, load, applyFilters, resetFilters, goTo }
}

/** A filter's value as the API takes it: left out when it is "any". */
export function boxOfficeFilter<V extends string>(value: string): V | undefined {
  const trimmed = value.trim()

  return trimmed === '' ? undefined : trimmed as V
}
