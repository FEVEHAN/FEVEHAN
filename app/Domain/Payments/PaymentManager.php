<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Gateways\FakeGateway;
use App\Domain\Payments\Gateways\IyzicoGateway;
use App\Domain\Payments\Gateways\PaytrGateway;

/**
 * Picks the card gateway: config payments.driver when set; otherwise the
 * provider named in shop.payment.card_provider once its keys are in the
 * environment; otherwise the fake gateway (local, tests).
 */
class PaymentManager
{
    public const DRIVERS = [
        FakeGateway::NAME => FakeGateway::class,
        IyzicoGateway::NAME => IyzicoGateway::class,
        PaytrGateway::NAME => PaytrGateway::class,
    ];

    public function driver(): string
    {
        $driver = config('payments.driver');

        if (is_string($driver) && $driver !== '') {
            return $driver;
        }

        $provider = (string) config('shop.payment.card_provider', IyzicoGateway::NAME);

        return $this->configured($provider) ? $provider : FakeGateway::NAME;
    }

    public function gateway(?string $name = null): PaymentGateway
    {
        $name ??= $this->driver();

        if (! isset(self::DRIVERS[$name])) {
            throw new PaymentException("Unknown payment gateway [{$name}].");
        }

        return app(self::DRIVERS[$name]);
    }

    /** Whether a provider's keys are all set. */
    public function configured(string $provider): bool
    {
        $keys = match ($provider) {
            IyzicoGateway::NAME => ['api_key', 'secret_key'],
            PaytrGateway::NAME => ['merchant_id', 'merchant_key', 'merchant_salt'],
            default => null,
        };

        if ($keys === null) {
            return false;
        }

        foreach ($keys as $key) {
            if (blank(config("shop.payment.{$provider}.{$key}"))) {
                return false;
            }
        }

        return true;
    }
}
