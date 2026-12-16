<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Sapi;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Sapi\HttpServices;
use Martive\EInvoiceLaravel\Sapi\SapiClientFactory;
use Martive\EInvoiceLaravel\Tests\App\FactoryClient;
use Martive\EInvoiceLaravel\Tests\App\FakeHttpClient;
use Martive\EInvoiceLaravel\Tests\App\FixedClock;
use Martive\EInvoiceLaravel\Tests\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** Where the PSR-18 client, PSR-17 factories and PSR-20 clock come from. No request is sent. */
final class HttpServicesTest extends TestCase
{
    public function testFallsBackToGuzzle(): void
    {
        $http = $this->resolve();

        self::assertInstanceOf(GuzzleClient::class, $http->httpClient);
        self::assertInstanceOf(HttpFactory::class, $http->requestFactory);
        self::assertInstanceOf(HttpFactory::class, $http->streamFactory);
        self::assertNull($http->clock, 'The library uses its system clock.');
        self::assertSame(30, $http->httpClient->getConfig('timeout'));
    }

    public function testTheFactoryCanBeBuiltWithoutAnythingBound(): void
    {
        self::assertInstanceOf(SapiClientFactory::class, $this->app?->make(SapiClientFactory::class));
    }

    public function testUsesTheBindingsOfTheInterfaces(): void
    {
        $app = $this->app ?? throw new \LogicException('No application.');
        $client = new FakeHttpClient();
        $factory = new HttpFactory();
        $clock = new FixedClock();
        $app->instance(\Psr\Http\Client\ClientInterface::class, $client);
        $app->instance(RequestFactoryInterface::class, $factory);
        $app->instance(StreamFactoryInterface::class, $factory);
        $app->instance(ClockInterface::class, $clock);

        $http = $this->resolve();

        self::assertSame($client, $http->httpClient);
        self::assertSame($factory, $http->requestFactory);
        self::assertSame($factory, $http->streamFactory);
        self::assertSame($clock, $http->clock);
    }

    public function testConfiguredBindingsComeFirst(): void
    {
        $app = $this->app ?? throw new \LogicException('No application.');
        $app->instance(\Psr\Http\Client\ClientInterface::class, new FakeHttpClient());
        $mine = new FakeHttpClient();
        $app->instance('test.http', $mine);

        self::assertSame($mine, $this->resolve(['http_client' => 'test.http'])->httpClient);
    }

    public function testAClientThatIsAlsoAFactoryServesAsOne(): void
    {
        $client = new FactoryClient();
        $this->app?->instance(\Psr\Http\Client\ClientInterface::class, $client);

        $http = $this->resolve();

        self::assertSame($client, $http->requestFactory);
        self::assertSame($client, $http->streamFactory);
    }

    public function testWithoutGuzzleAndBindingsItSaysWhatToDo(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No PSR-18 HTTP client is available. Install Guzzle ("composer require guzzlehttp/guzzle", laravel/framework already requires it), bind Psr\Http\Client\ClientInterface in the container, or set "einvoice.sapi.http_client" to the name of a binding that implements it.');

        $this->resolve(guzzle: false);
    }

    public function testWithoutAFactoryItSaysWhatToDo(): void
    {
        $this->app?->instance(\Psr\Http\Client\ClientInterface::class, new FakeHttpClient());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No PSR-17 request factory is available.');

        $this->resolve(guzzle: false);
    }

    public function testABindingOfTheWrongTypeIsRejected(): void
    {
        $this->app?->instance('test.clock', new FakeHttpClient());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The binding "test.clock" (option "einvoice.sapi.clock") must implement Psr\Clock\ClockInterface, ' . FakeHttpClient::class . ' given.');

        $this->resolve(['clock' => 'test.clock']);
    }

    /** @param array<string, string|null> $bindings */
    private function resolve(array $bindings = [], bool $guzzle = true): HttpServices
    {
        $app = $this->app ?? throw new \LogicException('No application.');

        return $guzzle
            ? HttpServices::resolve($app, $bindings, 'einvoice.sapi')
            : HttpServices::resolve($app, $bindings, 'einvoice.sapi', 'Missing\\Guzzle\\Client', 'Missing\\Guzzle\\HttpFactory');
    }
}
