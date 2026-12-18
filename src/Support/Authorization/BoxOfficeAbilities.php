<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Authorization;

use RefactorCircus\Keystone\Authorization\Abilities;

/**
 * The abilities BoxOffice checks, declared in Keystone's `Abilities`
 * registry from `BoxOfficeServiceProvider::boot()`, so a role store
 * (Guardian) can list, grant and sync them. The bundled policies ask them by
 * the names in `box-office.abilities`.
 *
 * A payer needs none of the staff abilities to see and act on their own
 * payments and methods. `grantTo` names the default roles a role store may
 * seed: `member` gets what a payer uses (paying, seeing their payments,
 * managing their methods); `admin` gets every ability.
 */
final class BoxOfficeAbilities
{
    public const string CREATE_PAYMENT = 'box-office.payments.create';

    public const string VIEW_PAYMENT = 'box-office.payments.view';

    public const string VIEW_ANY_PAYMENT = 'box-office.payments.view-any';

    public const string CAPTURE_PAYMENT = 'box-office.payments.capture';

    public const string CANCEL_PAYMENT = 'box-office.payments.cancel';

    public const string REFUND_PAYMENT = 'box-office.payments.refund';

    public const string VIEW_DISPUTES = 'box-office.disputes.view';

    public const string MANAGE_METHODS = 'box-office.methods.manage';

    public const string MANAGE_ANY_METHOD = 'box-office.methods.manage-any';

    public const string VIEW_EVENTS = 'box-office.events.view';

    public const string REPLAY_EVENTS = 'box-office.events.replay';

    public const string VIEW_AUDIT = 'box-office.audit.view';

    public const string VIEW_OPERATIONS = 'box-office.operations.view';

    /**
     * Every ability BoxOffice declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        self::CREATE_PAYMENT => 'Pay for payables, and list what can be paid for.',
        self::VIEW_PAYMENT => 'See your own payments.',
        self::VIEW_ANY_PAYMENT => "See everyone's payments.",
        self::CAPTURE_PAYMENT => 'Capture authorised payments.',
        self::CANCEL_PAYMENT => "Void other people's payments (a payer may void their own uncaptured payment without it).",
        self::REFUND_PAYMENT => 'Refund payments.',
        self::VIEW_DISPUTES => 'See disputes (chargebacks).',
        self::MANAGE_METHODS => 'List, save and delete your own payment methods.',
        self::MANAGE_ANY_METHOD => "Manage other payers' payment methods.",
        self::VIEW_EVENTS => 'Read the gateway webhook inbox.',
        self::REPLAY_EVENTS => 'Replay a stored gateway webhook event.',
        self::VIEW_AUDIT => "Read BoxOffice's whole history in the audit log.",
        self::VIEW_OPERATIONS => 'See follow-ups and recovery runs across payments.',
    ];

    /**
     * The abilities the default `member` role gets; `admin` gets all.
     *
     * @var list<string>
     */
    public const array MEMBER = [self::CREATE_PAYMENT, self::VIEW_PAYMENT, self::MANAGE_METHODS];

    /**
     * The config key (under `box-office.abilities`) of each ability.
     *
     * @var array<string, string>
     */
    public const array KEYS = [
        'create_payment' => self::CREATE_PAYMENT,
        'view_payment' => self::VIEW_PAYMENT,
        'view_any_payment' => self::VIEW_ANY_PAYMENT,
        'capture_payment' => self::CAPTURE_PAYMENT,
        'cancel_payment' => self::CANCEL_PAYMENT,
        'refund_payment' => self::REFUND_PAYMENT,
        'view_disputes' => self::VIEW_DISPUTES,
        'manage_methods' => self::MANAGE_METHODS,
        'manage_any_method' => self::MANAGE_ANY_METHOD,
        'view_events' => self::VIEW_EVENTS,
        'replay_events' => self::REPLAY_EVENTS,
        'view_audit' => self::VIEW_AUDIT,
        'view_operations' => self::VIEW_OPERATIONS,
    ];

    /**
     * Define every BoxOffice ability in the registry.
     */
    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            $abilities->define($ability, $description, self::grantTo($ability));
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return list<string>
     */
    public static function grantTo(string $ability): array
    {
        if (! array_key_exists($ability, self::ABILITIES)) {
            return [];
        }

        return in_array($ability, self::MEMBER, true) ? ['admin', 'member'] : ['admin'];
    }

    /**
     * The ability name configured under `box-office.abilities.{key}`, or
     * BoxOffice's own.
     */
    public static function name(string $key): string
    {
        $ability = config('box-office.abilities.'.$key);

        return is_string($ability) && $ability !== '' ? $ability : self::KEYS[$key];
    }
}
