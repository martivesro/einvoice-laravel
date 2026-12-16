<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Sapi;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Support\Settings;

/**
 * Builds the token store an "einvoice.sapi.token_store" value names.
 *
 * @internal
 */
final class TokenStores
{
    public const MEMORY = 'memory';
    public const CACHE = 'cache';

    /**
     * @param string   $store "memory", "cache" or a container binding
     * @param Settings $sapi  the "einvoice.sapi" section, for "token_cache"
     */
    public static function make(Container $container, string $store, Settings $sapi, string $key): TokenStore
    {
        if ($store === self::MEMORY) {
            return new InMemoryTokenStore();
        }
        if ($store === self::CACHE) {
            $cache = $sapi->section('token_cache');
            $factory = $container->make(CacheFactory::class);

            return new CacheTokenStore(
                $factory->store($cache->nullableString('store')),
                $cache->string('prefix', CacheTokenStore::DEFAULT_PREFIX),
            );
        }
        $tokenStore = $container->make($store);
        if (!$tokenStore instanceof TokenStore) {
            throw new ConfigurationException(\sprintf(
                'The option "%s" must be "%s", "%s" or a binding that implements %s; "%s" gives %s.',
                $key,
                self::MEMORY,
                self::CACHE,
                TokenStore::class,
                $store,
                \get_debug_type($tokenStore),
            ));
        }

        return $tokenStore;
    }
}
