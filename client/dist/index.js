import createClient from 'openapi-fetch';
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
export function createBoxOfficeClient(options) {
    return createClient(options);
}
