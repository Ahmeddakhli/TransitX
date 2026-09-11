<?php

declare(strict_types=1);

use Modules\Finance\Providers\FinanceServiceProvider;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;

/**
 * The fake gateway settles instantly without contacting anyone, and
 * PaymentGatewayController credits the wallet as soon as a payment comes back
 * successful. Registering it in production therefore lets any authenticated
 * passenger mint balance, so it must not be registered there — and the top-up
 * validation derives its allowed values from the registered set.
 */

/**
 * Build a manager the way FinanceServiceProvider does, for a given environment.
 */
function managerForEnv(string $env): PaymentGatewayManager
{
    app()->detectEnvironment(fn (): string => $env);

    // Re-resolve the singleton under the new environment.
    app()->forgetInstance(PaymentGatewayManager::class);
    (new FinanceServiceProvider(app()))->register();

    return app(PaymentGatewayManager::class);
}

afterEach(function (): void {
    app()->detectEnvironment(fn (): string => 'testing');
    app()->forgetInstance(PaymentGatewayManager::class);
});

it('does not register the fake gateway in production', function (): void {
    $manager = managerForEnv('production');

    expect(array_keys($manager->all()))->not->toContain('fake');
});

it('still registers the real gateways in production', function (): void {
    $manager = managerForEnv('production');

    expect(array_keys($manager->all()))
        ->toContain('paymob')
        ->toContain('fawry')
        ->toContain('stripe');
});

it('registers the fake gateway outside production', function (): void {
    $manager = managerForEnv('local');

    expect(array_keys($manager->all()))->toContain('fake');
});

it('refuses to resolve the fake gateway in production', function (): void {
    $manager = managerForEnv('production');

    expect(fn () => $manager->driver('fake'))
        ->toThrow(RuntimeException::class);
});
