import createClient, { type Client, type ClientOptions } from 'openapi-fetch';

// `tsc` emits no output for the generated `schema.d.ts`, so the import goes
// through `../src/` and resolves the same way from `src/` and from `dist/`.
import type { components, paths } from '../src/schema.js';

export type { components, operations, paths } from '../src/schema.js';

/**
 * Options for `createBoxOfficeClient`: openapi-fetch's own (`fetch`,
 * `headers`, `credentials`, ...), with `baseUrl` required.
 */
export type BoxOfficeClientOptions = ClientOptions & {
  baseUrl: string;
};

/** A typed fetch client for BoxOffice's JSON API. */
export type BoxOfficeClient = Client<paths>;

/** Every schema of the API (resources, request bodies and problems), by name. */
export type BoxOfficeSchemas = components['schemas'];

/**
 * Create a client for BoxOffice's JSON API.
 *
 * `baseUrl` is the host's `box-office.routes.prefix` URL, for example
 * `https://app.test/box-office`: the document's paths are relative to it.
 * Writes take an `Idempotency-Key` header; a gated write may answer
 * `403 approval_required` (Guardian), to be sent again with `approval_id`
 * and `approval_code`.
 *
 * ```ts
 * const boxOffice = createBoxOfficeClient({ baseUrl: '/box-office', credentials: 'include' });
 * const { data } = await boxOffice.GET('/payments', { params: { query: { status: 'requires_capture' } } });
 * ```
 */
export function createBoxOfficeClient(options: BoxOfficeClientOptions): BoxOfficeClient {
  return createClient<paths>(options);
}
