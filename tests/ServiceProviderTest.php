<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests;

use Illuminate\Support\ServiceProvider;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Writer\Pdf\FacturXWriter;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\EInvoiceServiceProvider;
use Martive\EInvoiceLaravel\Render\HtmlRendererFactory;
use Martive\EInvoiceLaravel\Sapi\SapiClientFactory;
use Martive\EInvoiceLaravel\Sapi\SapiClients;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServiceProviderTest extends TestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function singletons(): iterable
    {
        yield 'reader' => [InvoiceReader::class];
        yield 'validator' => [Validator::class];
        yield 'country profiles' => [CountryProfiles::class];
        yield 'writer' => [InvoiceWriter::class];
        yield 'token store' => [TokenStore::class];
        yield 'SAPI-SK client factory' => [SapiClientFactory::class];
        yield 'SAPI-SK clients' => [SapiClients::class];
        yield 'message translator' => [MessageTranslator::class];
        yield 'Factur-X writer' => [FacturXWriter::class];
        yield 'HTML renderer factory' => [HtmlRendererFactory::class];
        yield 'Peppol participant lookup' => [ParticipantLookup::class];
    }

    /** @param class-string $class */
    #[DataProvider('singletons')]
    public function testEveryServiceIsASingleton(string $class): void
    {
        self::assertSame($this->service($class), $this->service($class));
    }

    public function testThePackageIsDiscoverable(): void
    {
        $composer = \json_decode((string) \file_get_contents(__DIR__ . '/../composer.json'), true, 16, \JSON_THROW_ON_ERROR);

        self::assertIsArray($composer);
        self::assertIsArray($composer['extra'] ?? null);
        self::assertIsArray($composer['extra']['laravel'] ?? null);
        self::assertSame([EInvoiceServiceProvider::class], $composer['extra']['laravel']['providers'] ?? null);
    }

    public function testTheConfigurationHasItsDefaults(): void
    {
        self::assertSame('peppol', \config('einvoice.validation.preset'));
        self::assertSame(20 * 1024 * 1024, \config('einvoice.reader.max_bytes'));
        self::assertSame('memory', \config('einvoice.sapi.token_store'));
        self::assertInstanceOf(InMemoryTokenStore::class, $this->service(TokenStore::class));
    }

    public function testTheReaderTakesItsLimitsFromTheConfiguration(): void
    {
        $this->configure(['reader' => ['max_bytes' => 1024, 'max_container_bytes' => 2048]]);
        $reader = $this->service(InvoiceReader::class);

        $this->expectException(UnsafeXmlException::class);
        $reader->read(\str_repeat(' ', 2048) . self::fixture('invoice.xml'));
    }

    public function testNestedKeysMissingFromAPublishedFileTakeTheirDefaults(): void
    {
        // Laravel merges a published file with the package's at the top level only.
        $this->configure(['reader' => [], 'validation' => ['preset' => 'peppol'], 'writer' => []]);

        $invoice = $this->service(InvoiceReader::class)->read(self::fixture('invoice.xml'))->invoice;

        self::assertTrue($this->service(Validator::class)->validate($invoice)->isValid());
        self::assertStringNotContainsString("\n  <cbc:", $this->service(InvoiceWriter::class)->write($invoice));
    }

    public function testAValueOfTheWrongTypeNamesItsKey(): void
    {
        $this->configure(['reader.max_bytes' => 'a lot']);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The option "einvoice.reader.max_bytes" must be an integer, string given.');
        $this->service(InvoiceReader::class);
    }

    public function testIntegersFromTheEnvironmentAreAccepted(): void
    {
        $this->configure(['reader.max_bytes' => '1024', 'reader.max_container_bytes' => '1024']);

        $this->expectException(UnsafeXmlException::class);
        $this->service(InvoiceReader::class)->read(\str_repeat(' ', 2048) . self::fixture('invoice.xml'));
    }

    public function testConfigurationAndTranslationsArePublishable(): void
    {
        $config = ServiceProvider::pathsToPublish(EInvoiceServiceProvider::class, 'einvoice-config');
        $lang = ServiceProvider::pathsToPublish(EInvoiceServiceProvider::class, 'einvoice-lang');

        self::assertSame([\realpath(__DIR__ . '/../config/einvoice.php')], \array_map('realpath', \array_keys($config)));
        self::assertSame([\config_path('einvoice.php')], \array_values($config));
        self::assertSame([\realpath(__DIR__ . '/../lang')], \array_map('realpath', \array_keys($lang)));
        self::assertSame([\lang_path('vendor/einvoice')], \array_values($lang));
    }

    public function testTheInspectCommandIsRegistered(): void
    {
        self::assertArrayHasKey('einvoice:inspect', \Illuminate\Support\Facades\Artisan::all());
    }
}
