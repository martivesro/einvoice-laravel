<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Sapi;

use Illuminate\Contracts\Container\Container;
use Martive\EInvoice\Country\Sk\Sapi\ClientCredentials;
use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoice\Country\Sk\Sapi\SapiOptions;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Support\Settings;

/**
 * The SAPI-SK clients of the configuration ("einvoice.sapi.clients"), by
 * name, each built when first asked for and then reused.
 *
 *     $clients->client();        // the default client ("einvoice.sapi.default")
 *     $clients->client('acme');  // a named one
 *
 * Inject a single client with Martive\EInvoice\Country\Sk\Sapi\SapiClient
 * (the default one) or #[Sapi('acme')] SapiClient $client. For credentials
 * kept per customer, use SapiClientFactory instead.
 */
final class SapiClients
{
    public const SERVICE_KEYS = ['http_client', 'request_factory', 'stream_factory', 'clock', 'token_store'];

    private const DEFAULT_ENV = [
        'base_url' => 'EINVOICE_SAPI_BASE_URL',
        'client_id' => 'EINVOICE_SAPI_CLIENT_ID',
        'client_secret' => 'EINVOICE_SAPI_CLIENT_SECRET',
        'participant_id' => 'EINVOICE_SAPI_PARTICIPANT_ID',
    ];

    private readonly Settings $sapi;

    /** @var array<string, SapiClient> */
    private array $clients = [];

    /** @param array<array-key, mixed> $config the "einvoice.sapi" configuration */
    public function __construct(
        private readonly Container $container,
        array $config,
    ) {
        $this->sapi = new Settings($config, 'einvoice.sapi');
    }

    /**
     * @param string|null $name a key of "einvoice.sapi.clients"; the default client when null
     *
     * @throws ConfigurationException   the client is not configured, or not completely
     * @throws InvalidArgumentException the participant id or an option is invalid
     */
    public function client(?string $name = null): SapiClient
    {
        $name ??= $this->defaultName();

        return $this->clients[$name] ??= $this->build($name);
    }

    public function defaultName(): string
    {
        return $this->sapi->string('default', 'default');
    }

    /**
     * The names under "einvoice.sapi.clients", configured or not.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return \array_map(static fn(int|string $name): string => (string) $name, \array_keys($this->sapi->array('clients')));
    }

    private function build(string $name): SapiClient
    {
        if (!\array_key_exists($name, $this->sapi->array('clients'))) {
            throw new ConfigurationException(\sprintf(
                'There is no SAPI-SK client "%s" under "einvoice.sapi.clients"%s.',
                $name,
                $this->names() === [] ? '' : ' (there are: ' . \implode(', ', $this->names()) . ')',
            ));
        }
        $client = $this->sapi->section('clients')->section($name);

        $baseUrl = $client->nullableString('base_url');
        $clientId = $client->nullableString('client_id');
        $clientSecret = $client->nullableString('client_secret');
        $participantId = $client->nullableString('participant_id');
        if ($baseUrl === null || $clientId === null || $clientSecret === null || $participantId === null) {
            throw $this->incomplete($name, $client, [
                'base_url' => $baseUrl,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'participant_id' => $participantId,
            ]);
        }

        $options = new SapiOptions(
            $client->string('token_endpoint', SapiOptions::DEFAULT_TOKEN_ENDPOINT),
            $client->nullableString('scope'),
            $client->stringMap('extra_headers'),
            $client->int('token_refresh_margin_seconds', 60, 0),
            $client->int('max_document_bytes', SapiOptions::DEFAULT_MAX_DOCUMENT_BYTES, 1),
            $client->int('max_response_bytes', SapiOptions::DEFAULT_MAX_RESPONSE_BYTES, 1),
            $client->bool('allow_insecure_http', false),
        );

        return $this->factoryFor($client)->create(
            $baseUrl,
            new ClientCredentials($clientId, $clientSecret),
            $participantId,
            $options,
        );
    }

    /** @param array<string, string|null> $values the four required keys */
    private function incomplete(string $name, Settings $client, array $values): ConfigurationException
    {
        $missing = \array_keys(\array_filter($values, static fn(?string $value): bool => $value === null));
        $hint = $name === 'default' && $name === $this->defaultName()
            ? \sprintf(' With the published configuration, set %s in the environment.', \implode(', ', \array_map(static fn(string $key): string => self::DEFAULT_ENV[$key] ?? $key, $missing)))
            : '';

        return new ConfigurationException(\sprintf(
            \count($missing) === \count($values)
                ? 'The SAPI-SK client "%s" is not configured: "%s" needs %s.%s'
                : 'The SAPI-SK client "%s" is not configured completely: "%s" lacks %s.%s',
            $name,
            $client->path(),
            \implode(', ', $missing),
            $hint,
        ));
    }

    /** The shared factory, or one with the services the client names itself. */
    private function factoryFor(Settings $client): SapiClientFactory
    {
        $own = [];
        foreach (self::SERVICE_KEYS as $key) {
            $value = $client->nullableString($key);
            if ($value !== null) {
                $own[$key] = $value;
            }
        }
        if ($own === []) {
            return $this->container->make(SapiClientFactory::class);
        }

        $bindings = [];
        foreach (self::SERVICE_KEYS as $key) {
            $bindings[$key] = $own[$key] ?? $this->sapi->nullableString($key);
        }
        $http = HttpServices::resolve($this->container, $bindings, $client->path());
        $tokenStore = isset($own['token_store'])
            ? TokenStores::make($this->container, $own['token_store'], $this->sapi, $client->path() . '.token_store')
            : $this->container->make(TokenStore::class);

        return new SapiClientFactory(
            $http->httpClient,
            $http->requestFactory,
            $http->streamFactory,
            $http->clock,
            $tokenStore,
        );
    }
}
