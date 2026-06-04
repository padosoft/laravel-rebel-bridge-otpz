<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz;

use BenBjurstrom\Otpz\Actions\CreateOtp;
use Illuminate\Contracts\Config\Repository;
use Padosoft\Rebel\Bridge\Otpz\Contracts\OtpzBroker;
use Padosoft\Rebel\Bridge\Otpz\Drivers\OtpzStepUpDriver;
use Padosoft\Rebel\StepUp\DriverRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/**
 * Registers the otpz email one-time-password step-up driver into the Rebel
 * step-up DriverRegistry.
 *
 * Registration is conditional on:
 *   1. `rebel-bridge-otpz.drivers.otpz` config key is true (default), AND
 *   2. benbjurstrom/otpz is actually installed (class_exists guard) so the
 *      bridge never hard-fails when the optional package is absent.
 *
 * The OtpzBroker contract is bound to the real OtpzBrokerImpl only when both
 * conditions above hold; applications can override the binding for testing.
 */
final class RebelOtpzBridgeServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-rebel-bridge-otpz')
            ->hasConfigFile('rebel-bridge-otpz');
    }

    public function packageBooted(): void
    {
        $this->registerStepUpDriver();
    }

    private function registerStepUpDriver(): void
    {
        $config = $this->app->make(Repository::class);

        if ($config->get('rebel-bridge-otpz.drivers.otpz', true) !== true) {
            return;
        }

        // Feature-detect benbjurstrom/otpz so the bridge never hard-fails when
        // the optional package is absent.
        if (! class_exists(CreateOtp::class)) {
            return;
        }

        // Bind the real broker only when otpz is installed.
        if (! $this->app->bound(OtpzBroker::class)) {
            $this->app->singleton(OtpzBroker::class, OtpzBrokerImpl::class);
        }

        $registry = $this->app->make(DriverRegistry::class);
        $registry->register($this->app->make(OtpzStepUpDriver::class));
    }
}
