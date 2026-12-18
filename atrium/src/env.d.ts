/// <reference types="vite/client" />
import type { paths } from '../../client/src/schema'

// Types `useAtriumIntegration('box-office')`, `useIntegrationQuery('box-office', …)` and
// `mockPackageApi('box-office', …)` by BoxOffice's API.
declare module '@refactor-circus/atrium' {
  interface AtriumIntegrationPaths {
    'box-office': paths
  }
}
