<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests;

use Illuminate\Contracts\Foundation\Application;
use Martive\EInvoiceLaravel\EInvoiceServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

/**
 * A Laravel application with the package's provider, registered as package
 * discovery would. Bindings are built when first used, so a test can change
 * the configuration with config()->set() before it resolves anything.
 */
abstract class TestCase extends Testbench
{
    /**
     * @param Application $app
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [EInvoiceServiceProvider::class];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        $service = $this->app?->make($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /** @param array<string, mixed> $values keys below "einvoice", e.g. "validation.preset" */
    protected function configure(array $values): void
    {
        foreach ($values as $key => $value) {
            \config()->set('einvoice.' . $key, $value);
        }
    }

    protected static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::fixturePath($name));
    }

    protected static function fixturePath(string $name): string
    {
        return __DIR__ . '/Fixtures/' . $name;
    }
}
