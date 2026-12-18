import { rawHtmlIn } from '@refactor-circus/atrium/testing'
import { expect, it } from 'vitest'

/*
 * BoxOffice's module composes Nuxt UI, as Atrium's own components do (AC
 * 25): no page or component renders a raw `<button>`, `<input>`,
 * `<select>`, `<textarea>`, `<table>`, `<details>` or `<a href>`.
 */
it('composes Nuxt UI, with no raw HTML controls', () => {
  expect(rawHtmlIn('src')).toEqual([])
})
