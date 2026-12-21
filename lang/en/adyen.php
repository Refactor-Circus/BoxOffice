<?php

declare(strict_types=1);

/*
 * Shopper-safe messages for Adyen refusals, by kind (see
 * AdyenRefusalMessages::CODES for which refusal reason codes map to
 * which). Fraud and risk refusals use the generic message on purpose.
 */

return [
    'refusals' => [
        'generic' => 'The payment was declined. Please try another payment method or contact your card issuer.',
        'issuer_unavailable' => 'Your card issuer could not be reached. Please try again in a few minutes.',
        'expired_card' => 'This card has expired. Please use another card.',
        'invalid_amount' => 'This card cannot be used for this amount. Please use another payment method.',
        'invalid_card' => 'The card details are not valid. Please check them and try again.',
        'not_supported' => 'This card cannot be used for this payment. Please use another payment method.',
        'authentication_failed' => 'The payment could not be verified with your card issuer. Please try again.',
        'insufficient_funds' => 'The card has insufficient funds. Please use another payment method.',
        'cancelled' => 'The payment was cancelled.',
        'invalid_pin' => 'The PIN is not correct. Please try again.',
        'pin_tries_exceeded' => 'Too many incorrect PIN attempts. Please contact your card issuer.',
        'cvc_declined' => 'The security code is not correct. Please check it and try again.',
        'limit_exceeded' => 'This payment is over the card\'s limit. Please use another payment method.',
        'address_mismatch' => 'The billing address does not match the card. Please check it and try again.',
    ],
];
