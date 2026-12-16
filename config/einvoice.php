<?php

declare(strict_types=1);

/*
 * Configuration of martive/einvoice-laravel. Every key is optional: a
 * missing key takes the default shown here.
 */
return [

    /*
     * The InvoiceReader. Larger input is refused before it is parsed.
     */
    'reader' => [
        // Largest XML document, in bytes (20 MiB).
        'max_bytes' => 20 * 1024 * 1024,
        // Largest PDF or ISDOCX file, in bytes (50 MiB). The XML inside is held to max_bytes.
        'max_container_bytes' => 50 * 1024 * 1024,
    ],

    /*
     * The InvoiceWriter.
     */
    'writer' => [
        // Indent the XML it produces.
        'pretty_print' => false,
    ],

    /*
     * The Validator.
     */
    'validation' => [
        // "peppol": Validator::default() (EN 16931, Peppol BIS Billing 3.0 and
        // the seller country's rules). "en16931": Validator::en16931()
        // (EN 16931 only, no Peppol and no country rules).
        'preset' => 'peppol',

        // Add the library's own plausibility checks (Extra\SanityRules, rule
        // ids MRT-…, all warnings).
        'sanity_rules' => false,
        // With sanity_rules: how many days in the future an issue date may
        // lie before MRT-001 warns.
        'sanity_max_days_ahead' => 7,

        // Your own rule sets (classes implementing Martive\EInvoice\Validation\RuleSet),
        // run for every invoice. Resolved from the container. A country's
        // rule set (Martive\EInvoice\Country\CountryRuleSet) is skipped here:
        // its profile runs it.
        'rule_sets' => [
            // App\EInvoice\OurRules::class,
        ],

        // Your own country profiles (classes implementing
        // Martive\EInvoice\Country\CountryProfile), registered after the
        // library's: one for a country that already has a profile replaces it.
        // Resolved from the container.
        'country_profiles' => [
            // App\EInvoice\CzechProfile::class,
        ],
    ],

    /*
     * SAPI-SK, the API of Slovak Peppol providers.
     */
    'sapi' => [
        // The client injected as Martive\EInvoice\Country\Sk\Sapi\SapiClient:
        // one of the names under "clients".
        'default' => env('EINVOICE_SAPI_CLIENT', 'default'),

        // Container bindings for the HTTP services, used by SapiClientFactory
        // and by every client below unless a client sets its own. null: the
        // interface's binding if there is one, else Guzzle (a PSR-18 client
        // and, for the factories, GuzzleHttp\Psr7\HttpFactory). The clock
        // falls back to the system clock.
        'http_client' => null,      // Psr\Http\Client\ClientInterface
        'request_factory' => null,  // Psr\Http\Message\RequestFactoryInterface
        'stream_factory' => null,   // Psr\Http\Message\StreamFactoryInterface
        'clock' => null,            // Psr\Clock\ClockInterface

        // Where access tokens are kept: "memory" (per PHP process), "cache"
        // (a Laravel cache store, shared between processes) or the name of a
        // container binding implementing Martive\EInvoice\Country\Sk\Sapi\TokenStore.
        // Access tokens are credentials: use a store only this application reads.
        'token_store' => env('EINVOICE_SAPI_TOKEN_STORE', 'memory'),
        'token_cache' => [
            // A store from config/cache.php; null for the default store.
            'store' => env('EINVOICE_SAPI_TOKEN_CACHE_STORE'),
            'prefix' => 'einvoice.sapi_token.',
        ],

        // The clients. Each needs base_url, client_id, client_secret and
        // participant_id; a client whose four keys are all empty is not
        // configured, and resolving it throws. Every other key is optional.
        // Credentials come from the environment, never from this file.
        'clients' => [
            'default' => [
                // The provider's SAPI root including the "/sapi" prefix, e.g. "https://provider.example/sapi".
                'base_url' => env('EINVOICE_SAPI_BASE_URL'),
                'client_id' => env('EINVOICE_SAPI_CLIENT_ID'),
                'client_secret' => env('EINVOICE_SAPI_CLIENT_SECRET'),
                // The company the client acts for: "0245:<DIČ>" or a bare 10-digit DIČ.
                'participant_id' => env('EINVOICE_SAPI_PARTICIPANT_ID'),

                // SapiOptions, all optional:
                // 'token_endpoint' => '/auth/token',      // a path below base_url, or an absolute https URL
                // 'scope' => null,                         // e.g. "document:send document:receive"
                // 'extra_headers' => [],                   // e.g. ['X-Tenant' => 'acme']
                // 'token_refresh_margin_seconds' => 60,
                // 'max_document_bytes' => 20 * 1024 * 1024,
                // 'max_response_bytes' => 64 * 1024 * 1024,
                // 'allow_insecure_http' => false,          // only for a local mock server

                // Services of its own, overriding the ones above:
                // 'http_client' => null, 'request_factory' => null,
                // 'stream_factory' => null, 'clock' => null, 'token_store' => null,
            ],
        ],
    ],
];
