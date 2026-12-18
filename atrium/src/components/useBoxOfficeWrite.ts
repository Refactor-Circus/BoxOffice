import { ref, shallowRef } from 'vue'
import {
  BOX_OFFICE_APPROVAL_FAILURES,
  boxOfficeFieldError,
  boxOfficeIdempotencyKey,
  boxOfficeProblem,
  type BoxOfficeApproval
} from './boxOffice'

/** The fields that answer Guardian's approval, merged into the write's own body. */
export interface BoxOfficeApprovalAnswer {
  approval_id?: string
  approval_code?: string
  resend?: boolean
}

/** An `openapi-fetch` answer. */
export interface BoxOfficeAnswerResult {
  data?: unknown
  error?: unknown
  response: Response
}

/**
 * Sends the write once: the same body every time with `answer` merged in,
 * and the same `Idempotency-Key`.
 */
export type BoxOfficeSend = (answer: BoxOfficeApprovalAnswer, idempotencyKey: string) => Promise<BoxOfficeAnswerResult>

interface PendingWrite {
  send: BoxOfficeSend
  key: string
  resolve: (succeeded: boolean) => void
}

/**
 * Runs a write against BoxOffice through Guardian's approval flow (AC 20,
 * B-6). `run(send)` makes one `Idempotency-Key` and sends; when the answer
 * is `403 urn:guardian:problem:approval_required`, `approval` holds what is
 * being approved and the write waits for `BoxOfficeApprovalDialog`:
 *
 * - `submit(code)` sends the same body and key again with `approval_id` and
 *   `approval_code`;
 * - `resend()` sends them with `approval_id` and `resend: true`, and the new
 *   `approval_required` answer replaces `approval` (`resent` is set);
 * - `approval_invalid`, `approval_expired`, `approval_rate_limited` and
 *   `approval_unavailable` keep the dialog open with their detail in
 *   `approvalAlert`;
 * - `cancel()` closes it, and the write did not happen.
 *
 * Any other answer ends the write: a 422 fills `errors` (by field), a 403
 * sets `forbidden`, anything else `message`. `run()` resolves whether the
 * write succeeded, so the screen reloads only then; `data` holds its answer.
 */
export function useBoxOfficeWrite() {
  const errors = ref<Record<string, string[]>>({})
  const message = ref<string | null>(null)
  const forbidden = ref(false)
  const busy = ref(false)
  const data = shallowRef<unknown>(null)
  const approval = shallowRef<BoxOfficeApproval | null>(null)
  const approvalAlert = ref<string | null>(null)
  const resent = ref(false)

  let pending: PendingWrite | null = null

  function reset(): void {
    errors.value = {}
    message.value = null
    forbidden.value = false
    data.value = null
    approval.value = null
    approvalAlert.value = null
    resent.value = false
  }

  function finish(succeeded: boolean): void {
    const write = pending

    pending = null
    approval.value = null
    write?.resolve(succeeded)
  }

  async function attempt(answer: BoxOfficeApprovalAnswer): Promise<void> {
    const write = pending

    if (!write) {
      return
    }

    busy.value = true
    approvalAlert.value = null

    let result: BoxOfficeAnswerResult

    try {
      result = await write.send(answer, write.key)
    } catch (error) {
      message.value = error instanceof Error ? error.message : String(error)
      finish(false)

      return
    } finally {
      busy.value = false
    }

    if (result.response.ok) {
      data.value = result.data ?? null
      finish(true)

      return
    }

    const status = result.response.status
    const problem = boxOfficeProblem(result.error)

    if (status === 403 && problem.code === 'approval_required' && problem.approval) {
      approval.value = problem.approval
      resent.value = answer.resend === true

      return
    }

    if (approval.value !== null) {
      const codeError = boxOfficeFieldError(problem.errors, 'approval_code') ?? boxOfficeFieldError(problem.errors, 'approval_id')

      if ((BOX_OFFICE_APPROVAL_FAILURES as readonly (string | null)[]).includes(problem.code) || codeError) {
        approvalAlert.value = codeError ?? problem.detail ?? problem.title ?? problem.code
        resent.value = false

        return
      }
    }

    if (status === 403) {
      forbidden.value = true
    } else if (status === 422 && Object.keys(problem.errors).length > 0) {
      errors.value = problem.errors
    } else {
      message.value = problem.detail ?? problem.title ?? `HTTP ${status}`
    }

    finish(false)
  }

  /** Sends the write, through the approval when one is asked for; resolves whether it succeeded. */
  function run(send: BoxOfficeSend): Promise<boolean> {
    finish(false)
    reset()

    return new Promise<boolean>((resolve) => {
      pending = { send, key: boxOfficeIdempotencyKey(), resolve }
      void attempt({})
    })
  }

  /** Answers the approval with the code its holder received. */
  async function submit(code: string): Promise<void> {
    if (approval.value) {
      await attempt({ approval_id: approval.value.id, approval_code: code.trim() })
    }
  }

  /** Asks Guardian to send the code again. */
  async function resend(): Promise<void> {
    if (approval.value) {
      await attempt({ approval_id: approval.value.id, resend: true })
    }
  }

  /** Gives up on the write. */
  function cancel(): void {
    finish(false)
  }

  /** The first error of `field`, or of any of its entries. */
  function error(field: string): string | undefined {
    return boxOfficeFieldError(errors.value, field)
  }

  return { errors, message, forbidden, busy, data, approval, approvalAlert, resent, run, submit, resend, cancel, error, reset }
}

export type BoxOfficeWrite = ReturnType<typeof useBoxOfficeWrite>
