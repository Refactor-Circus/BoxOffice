<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Support\Rules\ProhibitsCardData;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\BoxOffice\Tests\Fixtures\Methods\Methods;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

beforeEach(function (): void {
    $this->gateway = Payments::setUp();
    $this->payer = user();
});

/**
 * A raw-entry bank account as the client sends it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rawBankAccount(array $overrides = []): array
{
    return ['bank_account' => [
        'account_number' => '9876 5432-1012',
        'routing_number' => '0110-0013.8',
        'holder_name' => 'A. Payer',
        'account_type' => 'checking',
        ...$overrides,
    ]];
}

it('refuses card data at any depth of a setup', function (array $body, string $field): void {
    Methods::setUp($this->payer, $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    $this->gateway->assertNothingSent();
    expect(MethodSetupModel::query()->count())->toBe(0);
})->with([
    'top-level card number' => [['card_number' => '4111111111111111', 'gateway_payload' => ['type' => 'scheme']], 'card_number'],
    'nested number' => [['gateway_payload' => ['type' => 'scheme', 'card' => ['number' => '4111111111111111']]], 'gateway_payload'],
    'deep cvc' => [['gateway_payload' => ['paymentMethod' => ['details' => ['CVC' => '123']]]], 'gateway_payload'],
    'expiry month' => [['gateway_payload' => ['type' => 'scheme', 'expiryMonth' => '03']], 'gateway_payload'],
    'card data in browser info' => [['gateway_payload' => ['type' => 'scheme'], 'browser_info' => ['user_agent' => 'x', 'accept_header' => 'y', 'cardNumber' => '4111']], 'browser_info'],
]);

it('refuses server-side encrypted card fields unless they are switched on (SAQ A by default)', function (string $field): void {
    $body = Methods::body(['gateway_payload' => ['type' => 'scheme', $field => 'adyenjs_0_1_25$...']]);

    Methods::setUp($this->payer, $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gateway_payload']);

    $this->gateway->assertNothingSent();

    config()->set('box-office.methods.card.server_side_encrypted_fields', true);

    Methods::setUp($this->payer, $body)->assertCreated();
})->with(['encryptedCardNumber', 'encryptedExpiryMonth', 'encryptedExpiryYear', 'encryptedSecurityCode']);

it('accepts server-side encrypted card fields only for a strict true', function (): void {
    config()->set('box-office.methods.card.server_side_encrypted_fields', 'true');

    Methods::setUp($this->payer, Methods::body(['gateway_payload' => ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_x']]))
        ->assertUnprocessable();
});

it('applies the same encrypted-field switch to payments', function (): void {
    $body = Payments::body(extra: ['payment_method' => ['gateway_payload' => ['type' => 'scheme', 'encryptedCardNumber' => 'adyenjs_x', 'encryptedSecurityCode' => 'adyenjs_y']]]);

    $this->actingAs($this->payer)->postJson(route('box-office.payments.store'), $body, ['Idempotency-Key' => 'pay-off'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payment_method']);

    expect(PaymentModel::query()->count())->toBe(0);

    config()->set('box-office.methods.card.server_side_encrypted_fields', true);

    $this->actingAs($this->payer)->postJson(route('box-office.payments.store'), $body, ['Idempotency-Key' => 'pay-on'])
        ->assertCreated();
});

it('accepts a bank component\'s encrypted fields with raw entry off', function (): void {
    Methods::setUp($this->payer, Methods::body(['type' => 'bank_account', 'gateway_payload' => ['type' => 'ach', 'encryptedBankAccountNumber' => 'adyenjs_a', 'encryptedBankLocationId' => 'adyenjs_b', 'ownerName' => 'A. Payer']]))
        ->assertCreated();
});

it('refuses raw bank numbers while raw entry is off', function (): void {
    Methods::setUp($this->payer, Methods::body(rawBankAccount()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['bank_account']);

    $this->gateway->assertNothingSent();
});

it('refuses raw bank numbers inside the gateway payload, raw entry or not', function (bool $rawEntry, string $key): void {
    config()->set('box-office.methods.bank_account.raw_entry', $rawEntry);

    Methods::setUp($this->payer, ['gateway_payload' => ['type' => 'ach', $key => '011000138']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gateway_payload']);

    $this->gateway->assertNothingSent();
})->with([true, false])->with(['account_number', 'routingNumber', 'bankAccountNumber', 'bankLocationId']);

it('refuses raw entry unless it is strictly on, and while bank accounts are off', function (mixed $rawEntry, bool $banks): void {
    config()->set('box-office.methods.bank_account.raw_entry', $rawEntry);
    config()->set('box-office.methods.bank_account.enabled', $banks);

    Methods::setUp($this->payer, rawBankAccount())->assertUnprocessable()->assertJsonValidationErrors(['bank_account']);
})->with([
    'the string true' => ['true', true],
    'one' => [1, true],
    'banks off' => [true, false],
]);

describe('with raw entry on', function (): void {
    beforeEach(function (): void {
        config()->set('box-office.methods.bank_account.raw_entry', true);
    });

    it('sends normalised raw numbers to the gateway only, and saves a bank account', function (): void {
        Methods::setUp($this->payer, rawBankAccount())
            ->assertCreated()
            ->assertJsonPath('data.type', 'bank_account');

        $this->gateway->assertSetUp(fn (SetupRequest $request): bool => $request->methodPayload === [
            'type' => 'bank_account',
            'account_number' => '987654321012',
            'routing_number' => '011000138',
            'account_type' => 'checking',
            'holder_name' => 'A. Payer',
            'country' => 'US',
        ]);

        expect(MethodModel::query()->sole()->type)->toBe('bank_account')
            ->and(MethodSetupModel::query()->sole()->type)->toBe('bank_account');
    });

    it('checks a US routing number against the ABA checksum', function (): void {
        Methods::setUp($this->payer, rawBankAccount(['routing_number' => '011000139']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bank_account.routing_number']);

        Methods::setUp($this->payer, rawBankAccount(['routing_number' => '01100013X']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bank_account.routing_number']);

        $this->gateway->assertNothingSent();
    });

    it('does not apply the ABA checksum outside the US', function (): void {
        Methods::setUp($this->payer, rawBankAccount(['routing_number' => '400515', 'country' => 'gb']))->assertCreated();

        $this->gateway->assertSetUp(fn (SetupRequest $request): bool => $request->methodPayload['country'] === 'GB'
            && $request->methodPayload['routing_number'] === '400515');
    });

    it('refuses an account number that is not 4 to 17 digits', function (string $number): void {
        Methods::setUp($this->payer, rawBankAccount(['account_number' => $number]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bank_account.account_number']);
    })->with(['123', '123456789012345678', '12345abc']);

    it('keeps raw bank numbers out of the tables, the logs and the events, through setup and payment', function (): void {
        $logged = [];
        Log::listen(function (MessageLogged $message) use (&$logged): void {
            $logged[] = $message->message.json_encode($message->context);
        });
        // Fake BoxOffice's own events; models still fire theirs.
        Event::fake([static fn (string $name): bool => str_starts_with($name, 'RefactorCircus\\BoxOffice\\')]);

        $methodId = Methods::setUp($this->payer, rawBankAccount())->assertCreated()->json('data.id');

        $this->actingAs($this->payer)->postJson(route('box-office.payments.store'), [
            ...Payments::body(),
            'payment_method' => ['stored' => $methodId],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        $secrets = ['987654321012', '9876 5432-1012', '011000138', '0110-0013.8'];
        $rows = '';

        foreach (array_keys(Tables::DEFAULTS) as $key) {
            $rows .= json_encode(Tables::db()->table(Tables::name($key))->get()->all());
        }

        $events = '';

        foreach (Event::dispatchedEvents() as $class => $dispatches) {
            foreach ($dispatches as $dispatch) {
                $events .= $class.serialize($dispatch[0] ?? null);
            }
        }

        foreach ($secrets as $secret) {
            expect($rows)->not->toContain($secret)
                ->and(implode("\n", $logged))->not->toContain($secret)
                ->and($events)->not->toContain($secret);
        }

        expect(Event::dispatchedEvents())->not->toBeEmpty()
            ->and(PaymentModel::query()->sole()->method_type)->toBe('bank_account');
    });
});

it('refuses raw bank numbers in a payment payload', function (): void {
    config()->set('box-office.methods.bank_account.raw_entry', true);

    $rule = new ProhibitsCardData(bankAccounts: true);
    $errors = [];
    $rule->validate('payment_method', ['gateway_payload' => ['account_number' => '123456789']], function (string $message) use (&$errors): void {
        $errors[] = $message;
    });

    expect(CreatePaymentData::rules()['payment_method'])
        ->toContainEqual(new ProhibitsCardData(bankAccounts: true))
        ->and($errors)->not->toBeEmpty();
});
