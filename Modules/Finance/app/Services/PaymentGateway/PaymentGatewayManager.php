<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use RuntimeException;

/**
 * Manages registered payment gateway drivers.
 */
class PaymentGatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $gateways = [];

    /**
     * Register a gateway driver.
     */
    public function register(PaymentGateway $gateway): void
    {
        $this->gateways[$gateway->key()] = $gateway;
    }

    /**
     * Get a gateway by key.
     *
     * @throws RuntimeException When the gateway is not registered.
     */
    public function driver(string $key): PaymentGateway
    {
        if (! isset($this->gateways[$key])) {
            throw new RuntimeException("Payment gateway [{$key}] is not registered.");
        }

        return $this->gateways[$key];
    }

    /**
     * Get all registered gateways.
     *
     * @return array<string, PaymentGateway>
     */
    public function all(): array
    {
        return $this->gateways;
    }

    /**
     * Get available payment methods from all registered gateways.
     *
     * @return array<int, array{gateway: string, key: string, label: string, description: string}>
     */
    public function availableMethods(): array
    {
        $methods = [];

        foreach ($this->gateways as $gateway) {
            foreach ($gateway->methods() as $method) {
                $methods[] = array_merge(['gateway' => $gateway->key()], $method);
            }
        }

        return $methods;
    }
}
