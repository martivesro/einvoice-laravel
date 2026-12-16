<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\SafeXml;
use Martive\EInvoiceLaravel\Console\InspectCommand;
use Martive\EInvoiceLaravel\Sapi\HttpServices;
use Martive\EInvoiceLaravel\Sapi\SapiClientFactory;
use Martive\EInvoiceLaravel\Sapi\SapiClients;
use Martive\EInvoiceLaravel\Sapi\TokenStores;
use Martive\EInvoiceLaravel\Support\ReaderLimits;
use Martive\EInvoiceLaravel\Support\Settings;
use Martive\EInvoiceLaravel\Validation\ValidatorFactory;

/**
 * Binds the library's services as singletons: InvoiceReader, Validator
 * (with CountryProfiles), InvoiceWriter, SapiClientFactory, SapiClients and
 * the default SapiClient, and the TokenStore they share; registers the
 * einvoice:inspect command, the configuration and the translations.
 *
 * Every binding is built when first used, so the SAPI-SK bindings need no
 * HTTP client until something asks for them.
 */
final class EInvoiceServiceProvider extends ServiceProvider
{
    /** Tag bindings with this to append them to the Validator. Each must implement RuleSet. */
    public const RULE_SET_TAG = 'einvoice.rule_set';

    /** Tag bindings with this to register them in CountryProfiles. Each must implement CountryProfile. */
    public const COUNTRY_PROFILE_TAG = 'einvoice.country_profile';

    private const CONFIG = __DIR__ . '/../config/einvoice.php';

    private const LANG = __DIR__ . '/../lang';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'einvoice');

        $this->app->singleton(ReaderLimits::class, static function (Container $app): ReaderLimits {
            $reader = self::settings($app)->section('reader');

            return new ReaderLimits(
                $reader->int('max_bytes', SafeXml::DEFAULT_MAX_BYTES, 1),
                $reader->int('max_container_bytes', EmbeddedXmlExtractor::DEFAULT_MAX_PDF_BYTES, 1),
            );
        });

        $this->app->singleton(InvoiceReader::class, static function (Container $app): InvoiceReader {
            $limits = self::make($app, ReaderLimits::class);

            return new InvoiceReader($limits->maxBytes, $limits->maxContainerBytes);
        });

        $this->app->singleton(InvoiceWriter::class, static fn(Container $app): InvoiceWriter => new InvoiceWriter(
            self::settings($app)->section('writer')->bool('pretty_print', false),
        ));

        $this->app->singleton(CountryProfiles::class, static fn(Container $app): CountryProfiles => ValidatorFactory::countryProfiles([
            ...self::makeAll($app, self::settings($app)->section('validation')->stringList('country_profiles')),
            ...self::tagged($app, self::COUNTRY_PROFILE_TAG),
        ]));

        $this->app->singleton(Validator::class, static function (Container $app): Validator {
            $validation = self::settings($app)->section('validation');

            return ValidatorFactory::validator(
                $validation->string('preset', ValidatorFactory::PRESET_PEPPOL),
                self::make($app, CountryProfiles::class),
                $validation->bool('sanity_rules', false)
                    ? new SanityRules($validation->int('sanity_max_days_ahead', 7, 0))
                    : null,
                [
                    ...self::makeAll($app, $validation->stringList('rule_sets')),
                    ...self::tagged($app, self::RULE_SET_TAG),
                ],
            );
        });

        $this->app->singleton(TokenStore::class, static function (Container $app): TokenStore {
            $sapi = self::settings($app)->section('sapi');

            return TokenStores::make($app, $sapi->string('token_store', TokenStores::MEMORY), $sapi, 'einvoice.sapi.token_store');
        });

        $this->app->singleton(SapiClientFactory::class, static function (Container $app): SapiClientFactory {
            $sapi = self::settings($app)->section('sapi');
            $bindings = [];
            foreach (['http_client', 'request_factory', 'stream_factory', 'clock'] as $key) {
                $bindings[$key] = $sapi->nullableString($key);
            }
            $http = HttpServices::resolve($app, $bindings, 'einvoice.sapi');

            return new SapiClientFactory(
                $http->httpClient,
                $http->requestFactory,
                $http->streamFactory,
                $http->clock,
                self::make($app, TokenStore::class),
            );
        });

        $this->app->singleton(SapiClients::class, static fn(Container $app): SapiClients => new SapiClients(
            $app,
            self::settings($app)->array('sapi'),
        ));

        $this->app->singleton(SapiClient::class, static fn(Container $app): SapiClient => self::make($app, SapiClients::class)->client());
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(self::LANG, 'einvoice');

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => $this->app->configPath('einvoice.php')], 'einvoice-config');
            $this->publishes([self::LANG => $this->app->langPath('vendor/einvoice')], 'einvoice-lang');
            $this->commands([InspectCommand::class]);
        }
    }

    private static function settings(Container $app): Settings
    {
        $config = self::make($app, Config::class)->get('einvoice', []);
        if (!\is_array($config)) {
            throw new ConfigurationException(\sprintf('The "einvoice" configuration must be an array, %s given.', \get_debug_type($config)));
        }

        return new Settings($config, 'einvoice');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function make(Container $app, string $class): object
    {
        $service = $app->make($class);
        if (!$service instanceof $class) {
            throw new ConfigurationException(\sprintf('The %s binding must resolve to an instance of it, %s given.', $class, \get_debug_type($service)));
        }

        return $service;
    }

    /**
     * @param list<string> $classes
     *
     * @return list<mixed>
     */
    private static function makeAll(Container $app, array $classes): array
    {
        return \array_map(static fn(string $class): mixed => $app->make($class), $classes);
    }

    /** @return list<mixed> */
    private static function tagged(Container $app, string $tag): array
    {
        $tagged = [];
        foreach ($app->tagged($tag) as $service) {
            $tagged[] = $service;
        }

        return $tagged;
    }
}
