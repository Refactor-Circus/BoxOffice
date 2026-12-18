<?php

declare(strict_types=1);

/*
 * The titles of BoxOffice's RFC 9457 problem types, by type. A problem's
 * `detail` says what happened this time; its title names the kind.
 */

return [
    'validation_error' => 'The request is not valid.',
    'currency_mismatch' => 'The currency does not match.',
    'idempotency_key_missing' => 'An Idempotency-Key header is required.',
    'idempotency_key_invalid' => 'The Idempotency-Key header is not valid.',
    'idempotency_key_reused' => 'The Idempotency-Key was used for a different request.',
    'idempotency_in_progress' => 'A request with this Idempotency-Key is still in progress.',
    'payment_declined' => 'The payment was declined.',
    'operation_not_supported' => 'The gateway does not support this operation.',
    'gateway_unavailable' => 'The payment gateway is unavailable.',
    'approval_required' => 'This operation needs an approval.',
    'rate_limited' => 'Too many requests.',
    'method_declined' => 'The payment method could not be saved.',
];
