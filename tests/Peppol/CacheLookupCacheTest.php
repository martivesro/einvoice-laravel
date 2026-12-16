<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Peppol;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Martive\EInvoiceLaravel\Peppol\CacheLookupCache;
use PHPUnit\Framework\TestCase;

final class CacheLookupCacheTest extends TestCase
{
    public function testKeepsStringsUnderItsPrefix(): void
    {
        $store = new Repository(new ArrayStore());
        $cache = new CacheLookupCache($store, 'p.');

        self::assertNull($cache->get('smp-url'));
        $cache->set('smp-url', 'https://smp.example/', 60);

        self::assertSame('https://smp.example/', $cache->get('smp-url'));
        self::assertSame('https://smp.example/', $store->get('p.smp-url'));
    }

    public function testAValueOfAnotherTypeIsAMiss(): void
    {
        $store = new Repository(new ArrayStore());
        $store->put('einvoice.peppol.k', ['not' => 'a string'], 60);

        self::assertNull((new CacheLookupCache($store))->get('k'));
    }

    public function testAZeroLifetimeIsNotStored(): void
    {
        $store = new Repository(new ArrayStore());
        (new CacheLookupCache($store))->set('k', 'v', 0);

        self::assertFalse($store->has('einvoice.peppol.k'));
    }
}
