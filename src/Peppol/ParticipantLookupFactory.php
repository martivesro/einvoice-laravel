<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Peppol;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Martive\EInvoice\Peppol\Lookup\Dns\DnsOverHttpsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\DnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\SystemDnsResolver;
use Martive\EInvoice\Peppol\Lookup\InMemoryLookupCache;
use Martive\EInvoice\Peppol\Lookup\LookupCache;
use Martive\EInvoice\Peppol\Lookup\LookupOptions;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Sapi\HttpServices;
use Martive\EInvoiceLaravel\Support\Settings;

/**
 * Builds the ParticipantLookup from the "einvoice.peppol" configuration.
 * Nothing here touches the network: DNS and HTTP happen when a lookup
 * method is called.
 *
 * @internal
 */
final class ParticipantLookupFactory
{
    public const DNS_NATIVE = 'native';
    public const DNS_DOH = 'doh';

    public const CACHE_NONE = 'none';
    public const CACHE_MEMORY = 'memory';
    public const CACHE_LARAVEL = 'cache';

    /**
     * A Guzzle client made here must not follow redirects: the lookup refuses
     * an SMP redirect (3xx), as the SMP specification says, and can only do
     * so when it sees it.
     */
    public const GUZZLE_OPTIONS = ['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false];

    public static function make(Container $container, Settings $peppol): ParticipantLookup
    {
        $path = $peppol->path();
        $networkName = $peppol->string('network', PeppolNetwork::Production->value);
        $network = PeppolNetwork::tryFrom($networkName) ?? throw new ConfigurationException(\sprintf(
            'The option "%s.network" must be "%s" or "%s", "%s" given.',
            $path,
            PeppolNetwork::Production->value,
            PeppolNetwork::Test->value,
            $networkName,
        ));

        $bindings = [];
        foreach (['http_client', 'request_factory', 'clock'] as $key) {
            $bindings[$key] = $peppol->nullableString($key);
        }
        $http = HttpServices::resolve(
            $container,
            $bindings,
            $path,
            guzzleOptions: self::GUZZLE_OPTIONS,
        );

        $anchors = $peppol->stringList('trust_anchors');

        return new ParticipantLookup(
            $http->httpClient,
            $http->requestFactory,
            $network,
            self::dns($peppol, $http),
            new LookupOptions(
                trustAnchors: $anchors === [] ? null : TrustAnchors::fromFiles(...$anchors),
                requireTrustedSignature: $peppol->bool('require_trusted_signature', false),
                cacheTtlSeconds: $peppol->int('cache_ttl', 3600, 0),
                maxResponseBytes: $peppol->int('max_response_bytes', 5 * 1024 * 1024, 1),
                smlZone: $peppol->nullableString('sml_zone'),
            ),
            self::cache($container, $peppol),
            $http->clock,
        );
    }

    private static function dns(Settings $peppol, HttpServices $http): DnsResolver
    {
        $resolver = $peppol->string('dns', self::DNS_NATIVE);

        return match ($resolver) {
            self::DNS_NATIVE => new SystemDnsResolver(),
            self::DNS_DOH => new DnsOverHttpsResolver(
                $http->httpClient,
                $http->requestFactory,
                $peppol->string('doh_endpoint', DnsOverHttpsResolver::CLOUDFLARE),
                $peppol->bool('require_dnssec', false),
            ),
            default => throw new ConfigurationException(\sprintf(
                'The option "%s.dns" must be "%s" or "%s", "%s" given.',
                $peppol->path(),
                self::DNS_NATIVE,
                self::DNS_DOH,
                $resolver,
            )),
        };
    }

    private static function cache(Container $container, Settings $peppol): ?LookupCache
    {
        $cache = $peppol->string('cache', self::CACHE_NONE);
        if ($cache === self::CACHE_NONE) {
            return null;
        }
        if ($cache === self::CACHE_MEMORY) {
            return new InMemoryLookupCache();
        }
        if ($cache === self::CACHE_LARAVEL) {
            $factory = $container->make(CacheFactory::class);

            return new CacheLookupCache(
                $factory->store($peppol->nullableString('cache_store')),
                $peppol->string('cache_prefix', CacheLookupCache::DEFAULT_PREFIX),
            );
        }
        $service = $container->make($cache);
        if (!$service instanceof LookupCache) {
            throw new ConfigurationException(\sprintf(
                'The option "%s.cache" must be "%s", "%s", "%s" or a binding that implements %s; "%s" gives %s.',
                $peppol->path(),
                self::CACHE_NONE,
                self::CACHE_MEMORY,
                self::CACHE_LARAVEL,
                LookupCache::class,
                $cache,
                \get_debug_type($service),
            ));
        }

        return $service;
    }
}
