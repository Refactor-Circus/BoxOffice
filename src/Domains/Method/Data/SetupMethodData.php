<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Data;

use Closure;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use RefactorCircus\BoxOffice\Domains\Method\Enums\MethodType;
use RefactorCircus\BoxOffice\Domains\Method\Support\RoutingNumber;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Support\PaymentInputRules;
use RefactorCircus\BoxOffice\Support\Currency;
use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Input for SetupMethodAction (`POST methods`): save a payment method
 * without charging it.
 *
 * The method is the gateway client SDK's payload (`gateway_payload`); card
 * data and raw bank numbers are refused at any depth in it (D-10). Only
 * when `box-office.methods.bank_account.raw_entry` is strictly `true` may a
 * bank account be entered raw under `bank_account` (`account_number`,
 * `routing_number`, `holder_name`, optional `account_type` and `country`,
 * default `US`): its digits are normalised, a US routing number must pass
 * the ABA checksum, and the numbers go only into the gateway request, never
 * stored, logged or put in events.
 *
 * Also: the method type (`card` by default, `bank_account` for raw entry,
 * or a driver's type), the stored-credential agreement (`card_on_file` by
 * default), the currency of the zero-amount check, a label, the return URL
 * and browser data for 3-D Secure, a billing address and the consent notice
 * shown. `ip_address` and `user_agent` are the caller's, set by the request
 * after validation; they are recorded with the consent.
 */
final readonly class SetupMethodData extends Data
{
    /**
     * @param  array<array-key, mixed>|null  $gatewayPayload
     * @param  array<array-key, mixed>|null  $bankAccount
     * @param  array<array-key, mixed>|null  $browserInfo
     * @param  array<array-key, mixed>|null  $billingAddress
     * @param  array<array-key, mixed>|null  $consent
     */
    public function __construct(
        public ?array $gatewayPayload = null,
        public ?array $bankAccount = null,
        public ?string $type = null,
        public ?Agreement $agreement = null,
        public ?string $currency = null,
        public ?string $label = null,
        public ?string $returnUrl = null,
        public ?array $browserInfo = null,
        public ?array $billingAddress = null,
        public ?array $consent = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $rules = [
            'type' => ['sometimes', 'nullable', 'string', 'max:64'],
            'gateway_payload' => ['required_without:bank_account', 'prohibits:bank_account', 'array', new ProhibitsCardData(bankAccounts: true)],
            'agreement' => ['sometimes', 'nullable', Rule::enum(Agreement::class)],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', self::knownCurrency()],
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'account_number' => ['prohibited'],
            'routing_number' => ['prohibited'],
        ] + self::bankAccountRules()
            + PaymentInputRules::returnUrl()
            + PaymentInputRules::browserInfo()
            + PaymentInputRules::billingAddress()
            + PaymentInputRules::consent()
            + ProhibitsCardData::topLevel();

        $countries = self::countries();

        if ($countries !== []) {
            $rules['billing_address.country'][] = Rule::in($countries);
        }

        return $rules;
    }

    /**
     * Whether raw bank account entry is on: bank accounts are enabled and
     * `box-office.methods.bank_account.raw_entry` is strictly `true`.
     */
    public static function acceptsRawBankAccounts(): bool
    {
        return config('box-office.methods.bank_account.raw_entry') === true
            && app(PackageRegistry::class)->get('box-office')->active('bank-accounts');
    }

    /**
     * The input with a raw bank account's numbers stripped of spaces, dots
     * and dashes, before validation.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    public static function normalise(array $input): array
    {
        if (! is_array($input['bank_account'] ?? null)) {
            return $input;
        }

        foreach (['account_number', 'routing_number'] as $key) {
            $value = $input['bank_account'][$key] ?? null;

            if (is_string($value) || is_int($value)) {
                $input['bank_account'][$key] = RoutingNumber::normalise((string) $value);
            }
        }

        if (is_string($input['bank_account']['country'] ?? null)) {
            $input['bank_account']['country'] = strtoupper($input['bank_account']['country']);
        }

        return $input;
    }

    /**
     * The method type being saved.
     */
    public function methodType(): string
    {
        if ($this->bankAccount !== null) {
            return MethodType::BankAccount->value;
        }

        return $this->type ?? MethodType::Card->value;
    }

    /**
     * What the gateway receives as the method: the client SDK's payload, or
     * a raw bank account in BoxOffice's neutral shape (`type`
     * `bank_account`, `account_number`, `routing_number`, `account_type`,
     * `holder_name`, `country`), which the driver maps to its own fields.
     *
     * @return array<string, mixed>
     */
    public function methodPayload(): array
    {
        if ($this->bankAccount !== null) {
            $account = $this->bankAccount;

            return array_filter([
                'type' => MethodType::BankAccount->value,
                'account_number' => $account['account_number'] ?? null,
                'routing_number' => $account['routing_number'] ?? null,
                'account_type' => $account['account_type'] ?? 'checking',
                'holder_name' => $account['holder_name'] ?? null,
                'country' => $account['country'] ?? 'US',
            ], static fn (mixed $value): bool => $value !== null);
        }

        /** @var array<string, mixed> $payload */
        $payload = $this->gatewayPayload ?? [];

        return $payload;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function bankAccountRules(): array
    {
        if (! self::acceptsRawBankAccounts()) {
            return ['bank_account' => ['prohibited']];
        }

        $countries = self::countries();
        $isUnitedStates = static fn (Fluent $input): bool => strtoupper((string) ($input->get('bank_account.country') ?? 'US')) === 'US';

        return [
            'bank_account' => ['sometimes', 'array:account_number,routing_number,account_type,holder_name,country'],
            'bank_account.account_number' => ['required_with:bank_account', 'string', 'regex:/^\d{4,17}$/'],
            'bank_account.routing_number' => ['required_with:bank_account', 'string', 'regex:/^\d{6,11}$/', Rule::when($isUnitedStates, [new RoutingNumber])],
            'bank_account.account_type' => ['sometimes', 'nullable', Rule::in(['checking', 'savings'])],
            'bank_account.holder_name' => ['required_with:bank_account', 'string', 'max:255'],
            'bank_account.country' => ['sometimes', 'nullable', 'string', 'size:2', ...($countries === [] ? [] : [Rule::in($countries)])],
        ];
    }

    /**
     * The countries a method may be saved for (`box-office.methods.countries`),
     * upper-cased; empty allows every country.
     *
     * @return list<string>
     */
    private static function countries(): array
    {
        $countries = config('box-office.methods.countries', []);

        if (! is_array($countries)) {
            return [];
        }

        return array_values(array_map(strtoupper(...), array_filter($countries, is_string(...))));
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private static function knownCurrency(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Currency::isKnown($value)) {
                $fail('The :attribute is not a currency BoxOffice knows.');
            }
        };
    }
}
