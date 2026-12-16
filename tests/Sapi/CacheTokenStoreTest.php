<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Sapi;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Martive\EInvoice\Country\Sk\Sapi\AccessToken;
use Martive\EInvoiceLaravel\Sapi\CacheTokenStore;
use PHPUnit\Framework\TestCase;

final class CacheTokenStoreTest extends TestCase
{
    public function testSavesReadsAndDeletesATokenUnderAPrefixedKey(): void
    {
        $cache = new Repository(new ArrayStore());
        $store = new CacheTokenStore($cache);
        $expiresAt = new \DateTimeImmutable('+10 minutes');

        self::assertNull($store->get('sapi-sk.abc'));
        $store->save('sapi-sk.abc', new AccessToken('eyJ.invented.sig', $expiresAt));

        $token = $store->get('sapi-sk.abc');
        self::assertNotNull($token);
        self::assertSame('eyJ.invented.sig', $token->value);
        self::assertSame($expiresAt->getTimestamp(), $token->expiresAt->getTimestamp());
        self::assertTrue($cache->has('einvoice.sapi_token.sapi-sk.abc'));

        $store->delete('sapi-sk.abc');
        self::assertNull($store->get('sapi-sk.abc'));
        self::assertFalse($cache->has('einvoice.sapi_token.sapi-sk.abc'));
    }

    public function testTheEntryExpiresWithTheToken(): void
    {
        $store = new CacheTokenStore(new Repository(new ArrayStore()));

        $store->save('key', new AccessToken('eyJ.invented.sig', new \DateTimeImmutable('-1 second')));

        self::assertNull($store->get('key'));
    }

    public function testIgnoresEntriesItDidNotWrite(): void
    {
        $cache = new Repository(new ArrayStore());
        $cache->put('app.key', 'something else');

        self::assertNull((new CacheTokenStore($cache, 'app.'))->get('key'));
    }

    public function testStoresAPlainArrayNotAnObject(): void
    {
        $cache = new Repository(new ArrayStore(serializesValues: true));
        $store = new CacheTokenStore($cache, 'p.');

        $store->save('key', new AccessToken('eyJ.invented.sig', new \DateTimeImmutable('@2000000000')));

        self::assertSame(['value' => 'eyJ.invented.sig', 'expires_at' => 2000000000], $cache->get('p.key'));
    }
}
