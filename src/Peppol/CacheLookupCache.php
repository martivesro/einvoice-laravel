<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Peppol;

use Illuminate\Contracts\Cache\Repository;
use Martive\EInvoice\Peppol\Lookup\LookupCache;

/**
 * Keeps Peppol lookup answers (SMP URLs, SMP response bodies, "not
 * registered") in a Laravel cache store, so that web requests and queue
 * workers share them.
 *
 * The lookup checks the SMP signature again on every read, so the store
 * only has to be available, not trusted with integrity.
 */
final readonly class CacheLookupCache implements LookupCache
{
    public const DEFAULT_PREFIX = 'einvoice.peppol.';

    public function __construct(
        private Repository $cache,
        /** Prepended to every key, so entries cannot collide with others in the store. */
        private string $prefix = self::DEFAULT_PREFIX,
    ) {}

    public function get(string $key): ?string
    {
        $value = $this->cache->get($this->prefix . $key);

        // Anything but a string was written by something else: a miss.
        return \is_string($value) ? $value : null;
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        if ($ttlSeconds < 1) {
            return;
        }
        $this->cache->put($this->prefix . $key, $value, $ttlSeconds);
    }
}
