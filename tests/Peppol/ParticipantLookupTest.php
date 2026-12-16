<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Peppol;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Peppol\Lookup\InMemoryLookupCache;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\Peppol\ParticipantLookupFactory;
use Martive\EInvoiceLaravel\Sapi\HttpServices;
use Martive\EInvoiceLaravel\Tests\App\FakeHttpClient;
use Martive\EInvoiceLaravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The lookup is configured to resolve DNS over HTTPS through a fake HTTP
 * client, so both the SML and the SMP step run without any network.
 */
final class ParticipantLookupTest extends TestCase
{
    private const PARTICIPANT = '0245:2020798351';

    /** The SMP the fake SML answer points to. */
    private const SMP = 'https://smp.vzorovy-poskytovatel.example';

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new FakeHttpClient();
        $app = $this->app ?? throw new \LogicException('No application.');
        $app->instance('test.peppol_http', $this->http);
        $this->configure([
            'peppol.dns' => 'doh',
            'peppol.http_client' => 'test.peppol_http',
        ]);
    }

    public function testResolvingTheBindingMakesNoRequest(): void
    {
        $this->configure(['peppol.dns' => 'native', 'peppol.http_client' => null]);

        self::assertSame($this->service(ParticipantLookup::class), $this->service(ParticipantLookup::class));
        self::assertSame(0, $this->http->requestCount());
    }

    public function testTheProductionNetworkIsTheDefault(): void
    {
        $this->http->queue(self::naptr());

        self::assertSame(self::SMP, $this->lookup()->smpUrl(self::PARTICIPANT));
        $uri = $this->http->request(0)->getUri();
        self::assertSame('cloudflare-dns.com', $uri->getHost());
        self::assertStringContainsString('.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org', \rawurldecode($uri->getQuery()));
    }

    public function testTheTestNetworkAndAnotherResolverCanBeChosen(): void
    {
        $this->configure(['peppol.network' => 'test', 'peppol.doh_endpoint' => 'https://dns.google/resolve']);
        $this->http->queue(self::naptr());

        self::assertTrue($this->lookup()->isRegistered(self::PARTICIPANT));
        $uri = $this->http->request(0)->getUri();
        self::assertSame('dns.google', $uri->getHost());
        self::assertStringContainsString('.participant.sml.test.tech.peppol.org', \rawurldecode($uri->getQuery()));
    }

    public function testAZoneOfYourOwn(): void
    {
        $this->configure(['peppol.sml_zone' => 'sml.vzorova-firma.example']);
        $this->http->queue(self::naptr());

        $this->lookup()->smpUrl(self::PARTICIPANT);

        self::assertStringContainsString('.iso6523-actorid-upis.sml.vzorova-firma.example', \rawurldecode($this->http->request(0)->getUri()->getQuery()));
    }

    public function testAnUnregisteredParticipant(): void
    {
        $this->http->queue(new Response(200, [], '{"Status":3}'));

        self::assertFalse($this->lookup()->isRegistered(self::PARTICIPANT));
    }

    public function testRequireDnssecRefusesAnUnauthenticatedAnswer(): void
    {
        $this->configure(['peppol.require_dnssec' => true]);
        $this->http->queue(self::naptr(authenticated: false));

        $this->expectException(DnsLookupException::class);
        $this->lookup()->smpUrl(self::PARTICIPANT);
    }

    public function testTheSmpIsAskedThroughTheSameClient(): void
    {
        $this->http->queue(self::naptr(), new Response(200, [], self::serviceGroup()));

        $group = $this->lookup()->capabilities(self::PARTICIPANT);

        self::assertNotNull($group);
        self::assertSame(self::SMP . '/iso6523-actorid-upis%3A%3A0245%3A2020798351', (string) $this->http->request(1)->getUri());
    }

    public function testALaravelCacheStoreKeepsTheAnswers(): void
    {
        $this->configure(['peppol.cache' => 'cache', 'peppol.cache_store' => 'array', 'peppol.cache_prefix' => 'test.peppol.']);
        $this->http->queue(self::naptr());

        self::assertSame(self::SMP, $this->lookup()->smpUrl(self::PARTICIPANT));
        self::assertSame(self::SMP, $this->lookup()->smpUrl(self::PARTICIPANT));

        self::assertSame(1, $this->http->requestCount(), 'The second answer comes from the cache.');
    }

    public function testWithoutACacheEveryLookupAsksAgain(): void
    {
        $this->http->queue(self::naptr(), self::naptr());

        $this->lookup()->smpUrl(self::PARTICIPANT);
        $this->lookup()->smpUrl(self::PARTICIPANT);

        self::assertSame(2, $this->http->requestCount());
    }

    public function testAMemoryCacheAndABindingOfYourOwn(): void
    {
        $this->configure(['peppol.cache' => 'memory']);
        $this->http->queue(self::naptr());
        $this->lookup()->smpUrl(self::PARTICIPANT);
        $this->lookup()->smpUrl(self::PARTICIPANT);
        self::assertSame(1, $this->http->requestCount());

        $this->refreshLookup();
        $mine = new InMemoryLookupCache();
        $mine->set('unrelated', 'x', 60);
        $this->app?->instance('test.lookup_cache', $mine);
        $this->configure(['peppol.cache' => 'test.lookup_cache']);
        $this->http->queue(self::naptr());
        $this->lookup()->smpUrl(self::PARTICIPANT);
        $this->lookup()->smpUrl(self::PARTICIPANT);
        self::assertSame(2, $this->http->requestCount());
    }

    public function testTheAnswersAreInTheConfiguredStore(): void
    {
        $this->configure(['peppol.cache' => 'cache', 'peppol.cache_store' => 'array']);
        $this->http->queue(self::naptr(), self::naptr());
        $this->lookup()->smpUrl(self::PARTICIPANT);

        $this->service(CacheFactory::class)->store('array')->clear();
        $this->lookup()->smpUrl(self::PARTICIPANT);

        self::assertSame(2, $this->http->requestCount(), 'Clearing that store made the lookup ask again.');
    }

    public function testTrustAnchorsAreReadWhenTheLookupIsFirstUsed(): void
    {
        $this->configure(['peppol.trust_anchors' => [__DIR__ . '/does-not-exist.pem']]);

        $this->expectException(InvalidValueException::class);
        $this->lookup();
    }

    public function testTrustAnchorsFromFiles(): void
    {
        $this->configure(['peppol.trust_anchors' => [self::certificateFile()], 'peppol.require_trusted_signature' => true]);
        $this->http->queue(self::naptr());

        self::assertTrue($this->lookup()->isRegistered(self::PARTICIPANT));
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'network' => ['peppol.network', 'acceptance', 'The option "einvoice.peppol.network" must be "production" or "test", "acceptance" given.'];
        yield 'dns' => ['peppol.dns', 'udp', 'The option "einvoice.peppol.dns" must be "native" or "doh", "udp" given.'];
        yield 'cache' => ['peppol.cache', 'test.peppol_http', 'The option "einvoice.peppol.cache" must be "none", "memory", "cache" or a binding that implements Martive\EInvoice\Peppol\Lookup\LookupCache; "test.peppol_http" gives ' . FakeHttpClient::class . '.'];
        yield 'ttl' => ['peppol.cache_ttl', -1, 'The option "einvoice.peppol.cache_ttl" must be at least 0, -1 given.'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsNameTheirKey(string $key, mixed $value, string $message): void
    {
        $this->configure([$key => $value]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->lookup();
    }

    public function testGuzzleMadeForTheLookupDoesNotFollowRedirects(): void
    {
        $app = $this->app ?? throw new \LogicException('No application.');
        $http = HttpServices::resolve($app, [], 'einvoice.peppol', guzzleOptions: ParticipantLookupFactory::GUZZLE_OPTIONS);

        self::assertInstanceOf(GuzzleClient::class, $http->httpClient);
        self::assertFalse($http->httpClient->getConfig('allow_redirects'));
    }

    private function lookup(): ParticipantLookup
    {
        return $this->service(ParticipantLookup::class);
    }

    private function refreshLookup(): void
    {
        $this->app?->forgetInstance(ParticipantLookup::class);
    }

    private static function naptr(bool $authenticated = true): Response
    {
        return new Response(200, ['Content-Type' => 'application/dns-json'], \json_encode([
            'Status' => 0,
            'AD' => $authenticated,
            'Answer' => [[
                'name' => 'example',
                'type' => 35,
                'TTL' => 60,
                'data' => '100 10 "U" "Meta:SMP" "!.*!' . self::SMP . '/!" .',
            ]],
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    private static function serviceGroup(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<smp:ServiceGroup xmlns:smp="http://busdox.org/serviceMetadata/publishing/1.0/" xmlns:id="http://busdox.org/transport/identifiers/1.0/">'
            . '<id:ParticipantIdentifier scheme="iso6523-actorid-upis">' . self::PARTICIPANT . '</id:ParticipantIdentifier>'
            . '<smp:ServiceMetadataReferenceCollection/>'
            . '</smp:ServiceGroup>';
    }

    /** A throwaway self-signed certificate, made here so no certificate file is committed. */
    private static function certificateFile(): string
    {
        $key = \openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $signingKey = $key; // openssl_csr_new() takes the key by reference
        $csr = \openssl_csr_new(['commonName' => 'Vzorova test CA'], $key);
        self::assertNotFalse($csr);
        self::assertNotTrue($csr);
        $certificate = \openssl_csr_sign($csr, null, $signingKey, 1);
        self::assertNotFalse($certificate);
        self::assertTrue(\openssl_x509_export($certificate, $pem));
        $file = \tempnam(\sys_get_temp_dir(), 'einvoice-anchor');
        self::assertIsString($file);
        \file_put_contents($file, $pem);
        \register_shutdown_function(static fn(): bool => @\unlink($file));

        return $file;
    }
}
