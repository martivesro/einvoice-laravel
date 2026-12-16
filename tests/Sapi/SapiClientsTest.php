<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Sapi;

use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Country\Sk\Sapi\ReceivedDocumentStatus;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Sapi\CacheTokenStore;
use Martive\EInvoiceLaravel\Sapi\SapiClients;
use Martive\EInvoiceLaravel\Tests\App\FakeHttpClient;
use Martive\EInvoiceLaravel\Tests\App\FixedClock;
use Martive\EInvoiceLaravel\Tests\App\SapiClientsHolder;
use Psr\Clock\ClockInterface;

final class SapiClientsTest extends SapiTestCase
{
    public function testTheDefaultClientIsNotConfiguredWithoutEnvironment(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The SAPI-SK client "default" is not configured: "einvoice.sapi.clients.default" needs base_url, client_id, client_secret, participant_id. With the published configuration, set EINVOICE_SAPI_BASE_URL, EINVOICE_SAPI_CLIENT_ID, EINVOICE_SAPI_CLIENT_SECRET, EINVOICE_SAPI_PARTICIPANT_ID in the environment.');

        $this->service(SapiClient::class);
    }

    public function testThePublishedConfigurationReadsTheDefaultClientFromTheEnvironment(): void
    {
        $env = [
            'EINVOICE_SAPI_BASE_URL' => 'https://ap.example/sapi',
            'EINVOICE_SAPI_CLIENT_ID' => 'erp-default',
            'EINVOICE_SAPI_CLIENT_SECRET' => 'invented-env-secret-91aa',
            'EINVOICE_SAPI_PARTICIPANT_ID' => '2021234567',
        ];
        foreach ($env as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
        }

        try {
            // The configuration file is read when the application boots.
            $this->refreshApplication();
            $http = $this->fakeHttp();
            $http->queue(self::token(), self::emptyList());
            $this->service(SapiClient::class)->listReceivedPage();
        } finally {
            foreach (\array_keys($env) as $name) {
                unset($_SERVER[$name], $_ENV[$name]);
            }
        }

        self::assertTokenRequest($http->request(0), 'https://ap.example/sapi/auth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => 'erp-default',
            'client_secret' => 'invented-env-secret-91aa',
        ]);
        self::assertListRequest($http->request(1), 'https://ap.example/sapi/document/receive', '0245:2021234567');
    }

    public function testTheDefaultAndANamedClientSendTheExpectedRequests(): void
    {
        $http = $this->fakeHttp();
        $this->configure(['sapi.clients' => [
            'default' => self::defaultClient(),
            'acme' => [
                'base_url' => 'https://other.example/sapi',
                'client_id' => 'acme-client',
                'client_secret' => 'invented-acme-secret',
                'participant_id' => '2029876541',
                'token_endpoint' => 'https://auth.other.example/oauth/token',
                'scope' => 'document:receive',
                'extra_headers' => ['X-Tenant' => 'acme'],
            ],
        ]]);
        $clients = $this->service(SapiClientsHolder::class);

        $http->queue(self::token(), self::emptyList());
        $clients->sapiClient->listReceivedPage(ReceivedDocumentStatus::Received, 50);

        self::assertSame(2, $http->requestCount());
        self::assertTokenRequest($http->request(0), 'https://ap.example/sapi/auth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => 'erp-default',
            'client_secret' => 'invented-default-secret-5d1c',
        ]);
        self::assertListRequest($http->request(1), 'https://ap.example/sapi/document/receive?limit=50&status=RECEIVED', '0245:2021234567');
        self::assertSame($clients->sapiClient, $clients->defaultByAttribute);

        $http->queue(self::token(), self::emptyList());
        $clients->acmeSapiClient->listReceivedPage(ReceivedDocumentStatus::Acknowledged);

        self::assertSame(4, $http->requestCount());
        self::assertTokenRequest($http->request(2), 'https://auth.other.example/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => 'acme-client',
            'client_secret' => 'invented-acme-secret',
            'scope' => 'document:receive',
        ], ['X-Tenant' => 'acme']);
        self::assertListRequest($http->request(3), 'https://other.example/sapi/document/receive?status=ACKNOWLEDGED', '0245:2029876541', ['X-Tenant' => 'acme']);
        self::assertSame($clients->acmeSapiClient, $this->service(SapiClients::class)->client('acme'));
    }

    public function testTheDefaultClientIsChosenByName(): void
    {
        $this->fakeHttp();
        $this->configure(['sapi.default' => 'acme', 'sapi.clients' => ['acme' => self::defaultClient()]]);

        self::assertSame($this->service(SapiClients::class)->client('acme'), $this->service(SapiClient::class));
        self::assertSame(['acme'], $this->service(SapiClients::class)->names());
    }

    public function testTheClockBindingIsUsedForTokenExpiry(): void
    {
        $http = $this->fakeHttp();
        $clock = new FixedClock();
        $this->app?->instance(ClockInterface::class, $clock);
        $this->configure(['sapi.clients.default' => self::defaultClient()]);
        $client = $this->service(SapiClient::class);

        $http->queue(self::token(expiresIn: 900), self::emptyList(), self::emptyList());
        $client->listReceivedPage();
        $client->listReceivedPage();
        self::assertSame(3, $http->requestCount(), 'The token is reused while the clock says it is valid.');

        // Past the expiry (minus the refresh margin) on the bound clock.
        $clock->sleep(900);
        $http->queue(self::token(), self::emptyList());
        $client->listReceivedPage();
        self::assertSame(5, $http->requestCount());
        self::assertSame('POST', $http->request(3)->getMethod());
    }

    public function testACacheTokenStoreSharesTheTokenBetweenApplications(): void
    {
        $directory = \sys_get_temp_dir() . '/einvoice-laravel-tokens-' . \bin2hex(\random_bytes(4));
        $configure = function () use ($directory): FakeHttpClient {
            \config()->set('cache.stores.sapi_tokens', ['driver' => 'file', 'path' => $directory]);
            $this->configure([
                'sapi.token_store' => 'cache',
                'sapi.token_cache.store' => 'sapi_tokens',
                'sapi.clients.default' => self::defaultClient(),
            ]);

            return $this->fakeHttp();
        };

        try {
            // A first process fetches the token...
            $http = $configure();
            $http->queue(self::token(), self::emptyList());
            $this->service(SapiClient::class)->listReceivedPage();
            self::assertSame(2, $http->requestCount());
            self::assertInstanceOf(CacheTokenStore::class, $this->service(TokenStore::class));

            // ...a second one, with an application of its own, reuses it.
            $this->refreshApplication();
            $http = $configure();
            $http->queue(self::emptyList());
            $this->service(SapiClient::class)->listReceivedPage();
            self::assertSame(1, $http->requestCount());
            self::assertListRequest($http->request(0), 'https://ap.example/sapi/document/receive', '0245:2021234567');
        } finally {
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($directory);
        }
    }

    public function testATokenStoreBindingCanBeConfigured(): void
    {
        $this->app?->singleton('test.token_store', static fn(): TokenStore => new \Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore());
        $this->configure(['sapi.token_store' => 'test.token_store']);

        self::assertSame($this->app?->make('test.token_store'), $this->service(TokenStore::class));
    }

    public function testATokenStoreBindingOfTheWrongTypeIsRejected(): void
    {
        $this->configure(['sapi.token_store' => FixedClock::class]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The option "einvoice.sapi.token_store" must be "memory", "cache" or a binding that implements Martive\EInvoice\Country\Sk\Sapi\TokenStore; "' . FixedClock::class . '" gives ' . FixedClock::class . '.');
        $this->service(TokenStore::class);
    }

    public function testANamedClientCanUseServicesOfItsOwn(): void
    {
        $shared = $this->fakeHttp();
        $other = $this->fakeHttp('test.other_http');
        $this->configure(['sapi.clients.acme' => [...self::defaultClient(), 'http_client' => 'test.other_http', 'token_store' => 'memory']]);
        $client = $this->service(SapiClients::class)->client('acme');

        $other->queue(self::token(), self::emptyList());
        $client->listReceivedPage();

        self::assertSame(2, $other->requestCount());
        self::assertSame(0, $shared->requestCount());
    }

    public function testAnIncompleteClientIsRejected(): void
    {
        $this->configure(['sapi.clients.acme' => ['base_url' => 'https://ap.example/sapi', 'client_id' => 'erp-default']]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The SAPI-SK client "acme" is not configured completely: "einvoice.sapi.clients.acme" lacks client_secret, participant_id.');
        $this->service(SapiClients::class)->client('acme');
    }

    public function testAnUnknownClientIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('There is no SAPI-SK client "acme" under "einvoice.sapi.clients" (there are: default).');
        $this->service(SapiClients::class)->client('acme');
    }

    public function testAnInvalidParticipantFailsWhenTheClientIsBuilt(): void
    {
        $this->fakeHttp();
        $this->configure(['sapi.clients.default' => [...self::defaultClient(), 'participant_id' => '0088:123']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"0088:123" is not a Slovak Peppol participant');
        $this->service(SapiClient::class);
    }

    public function testAnOptionOfTheWrongTypeNamesItsKey(): void
    {
        $this->fakeHttp();
        $this->configure(['sapi.clients.default' => [...self::defaultClient(), 'extra_headers' => ['X-Tenant' => 42]]]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The option "einvoice.sapi.clients.default.extra_headers" must be an array of strings keyed by strings, int given.');
        $this->service(SapiClient::class);
    }

    public function testTheSecretIsNotInADumpOfTheClient(): void
    {
        $this->fakeHttp();
        $this->configure(['sapi.clients.default' => self::defaultClient()]);

        self::assertStringNotContainsString('invented-default-secret-5d1c', \print_r($this->service(SapiClient::class), true));
    }
}
