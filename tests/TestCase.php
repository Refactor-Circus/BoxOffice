<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\BoxOffice\BoxOfficeServiceProvider;
use RefactorCircus\Keen\KeenServiceProvider;
use RuntimeException;
use Workbench\App\Models\User;

abstract class TestCase extends Orchestra
{
    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Nothing reaches a real gateway or any other host: every outgoing HTTP
     * call must be faked.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // The workbench's models keep their factories in the workbench.
        Factory::guessFactoryNamesUsing(fn (string $model): string => 'Workbench\\Database\\Factories\\'.class_basename($model).'Factory');
    }

    /**
     * BoxOffice with laravel/mcp, laravel/passport and refactor-circus/keen,
     * which a host gets through package discovery.
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            PassportServiceProvider::class,
            McpServiceProvider::class,
            KeenServiceProvider::class,
            BoxOfficeServiceProvider::class,
        ];
    }

    /**
     * Sign the user in to the session and to the JSON API's `api` guard
     * (`auth:api`). A named guard signs in to that guard alone.
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        // Passport's install: the API's `auth:api` guard on the `passport`
        // driver, and the keys `passport:keys` would write.
        $keys = self::passportKeys();

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
        $app['config']->set('passport.private_key', $keys['private']);
        $app['config']->set('passport.public_key', $keys['public']);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        // Surface tests cover behaviour; authorization tests turn it on.
        $app['config']->set('box-office.authorization', ['enabled' => false]);
        // The Fake gateway is the default in tests; Adyen is only ever
        // called through Http::fake().
        $app['config']->set('box-office.default_gateway', 'fake');
        // Guardian is not booted here; tests/Approvals boots it and turns
        // the approval gate back on.
        $app['config']->set('box-office.guardian.enabled', false);
    }

    protected function defineDatabaseMigrations(): void
    {
        // Laravel's own migrations give the payer tests a real user.
        $this->loadLaravelMigrations();

        $this->loadMigrationsFrom(dirname(__DIR__).'/vendor/refactor-circus/keen/database/migrations');
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
